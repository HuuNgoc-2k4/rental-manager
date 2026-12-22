"""Bộ Roboflow "Utility meter reading" (box từng chữ số, đồng hồ nước và gas) -> dữ liệu tầng 1 và tầng 2, cùng cách làm với prepare_water.

Riêng bộ này: khoảng 15% nhãn bị xoay 90/180/270 độ so với ảnh, và một nửa số ảnh có số đọc trong tên file (`value_563_911`).
utility_review.csv thêm action `gas` (chỉ dùng để train) , `raw` (giữ nhãn gốc), `q1`-`q3` (ép xoay nhãn); ghép bằng `_`.

  python -m training.prepare_utility --src data/raw/rf-utility-meter --out-counter data/counter-utility --out-digits data/digits-utility
"""

from __future__ import annotations

import argparse
import re
from collections import Counter
from pathlib import Path

import numpy as np
from PIL import Image

from .common import IMAGE_EXTENSIONS
from .prepare_roboflow import label_boxes
from .prepare_water import MAX_GAP, MAX_OFF_LINE, RED_SHARE, Box, apply_review, build, label_quarter, line_of, load_review, redness, sheets, turn

REVIEW = Path(__file__).with_name("utility_review.csv")
VALUE = re.compile(r"_value_(\d+)_(\d+)_")
DECIMALS = 3


def integer_length(digits: str, value: str | None, red: list[bool]) -> int | None:
    """Số chữ số nguyên: theo số đọc trong tên file, không có thì theo bánh xe đỏ."""
    total = len(digits)
    if value is not None:
        matches = [k for k in range(1, total + 1) if int(digits[:k]) == int(value)]
        return min(matches, key=lambda k: abs(total - k - DECIMALS)) if matches else None
    first_red = next((i for i, is_red in enumerate(red) if is_red), total)
    if 4 <= first_red < total:
        return first_red
    if total == 8:
        return total - DECIMALS
    return total if total in (4, 5) and not any(red) else None


def scan(src: Path, review: dict[str, str]) -> tuple[list[dict], Counter]:
    dropped: Counter = Counter()
    samples = []
    for path in sorted(p for p in src.glob("*/images/*") if p.suffix.lower() in IMAGE_EXTENSIONS):
        stem = path.name.split(".rf.")[0]
        rows = [r for r in label_boxes(path.parent.parent / "labels" / f"{path.stem}.txt") if r[0] < 10]
        if len(rows) < 4:
            dropped["digit_count"] += 1
            continue
        image = Image.open(path).convert("RGB")
        # soát bằng mắt: `raw` giữ nhãn gốc, `q1`-`q3` ép xoay nhãn từng ấy lần 90 độ
        forced = [{"raw": 0, "q1": 1, "q2": 2, "q3": 3}[a] for a in review.get(stem, "").split("_") if a in ("raw", "q1", "q2", "q3")]
        quarter = forced[0] if forced else label_quarter(image, [b for _, b in rows])
        boxes = [(b[0] * image.width, b[1] * image.height, b[2] * image.width, b[3] * image.height) for b in (turn(b, quarter) for _, b in rows)]
        order, angle, off_line, gap = line_of(boxes)
        if off_line > MAX_OFF_LINE or gap > MAX_GAP * 1.5:
            dropped["labels_not_one_row"] += 1
            continue
        red = [redness(image, boxes[i]) > RED_SHARE for i in order]
        if sum(red[:len(red) // 2]) > sum(red[-(len(red) // 2):]):
            order, angle, red = order[::-1], angle + 180, red[::-1]
        digits = "".join(str(rows[i][0]) for i in order)
        value = VALUE.search(stem)
        length = integer_length(digits, value and value.group(1), red)
        if length is None and value and integer_length(digits[::-1], value.group(1), red[::-1]) is not None:
            order, angle, digits = order[::-1], angle + 180, digits[::-1]
            length = integer_length(digits, value.group(1), red[::-1])
        if length is None or length < 3:
            dropped["reading_mismatch" if value else "integer_part_unclear"] += 1
            continue
        samples.append({"path": path, "stem": stem, "reading": digits[:length], "boxes": [boxes[i] for i in order[:length]], "angle": angle,
                        "meter": digits, "label_quarter": quarter})

    upright = [(b[3] - b[1]) / max(1.0, b[2] - b[0]) for s in samples if abs(np.sin(np.radians(s["angle"]))) < 0.09 for b in s["boxes"]]
    for s in samples:
        s["aspect"] = float(np.median(upright or [1.5]))
    kept = apply_review(samples, review, dropped)
    dropped["labels_rotated_back"] = sum(s["label_quarter"] > 0 for s in kept)
    return kept, dropped


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--src", type=Path, required=True)
    parser.add_argument("--out-counter", type=Path)
    parser.add_argument("--out-digits", type=Path)
    parser.add_argument("--sheets", type=Path)
    parser.add_argument("--review", type=Path, default=REVIEW)
    parser.add_argument("--seed", type=int, default=0)
    a = parser.parse_args()
    if a.sheets:
        kept, dropped = scan(a.src, load_review(a.review))
        sheets(kept, a.sheets)
        print(len(kept), dict(dropped))
    else:
        build(*scan(a.src, load_review(a.review)), a.src.name, "utility", a.out_counter, a.out_digits, a.seed)
