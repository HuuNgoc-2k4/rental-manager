"""Bộ Roboflow Universe xuất định dạng YOLOv8 -> dữ liệu tầng 1 (vùng ô số `counter`).

Chỉ giữ ảnh có ĐÚNG MỘT box thuộc lớp ô số (pipeline.py từ chối ảnh có nhiều ô số), bỏ các lớp khác (ví dụ số seri).
Nhãn dạng đa giác (một số ảnh) được đổi thành hộp bao. Ảnh thu nhỏ về --max-side để đỡ tốn đĩa, nhãn đã chuẩn hoá
nên không đổi. Giữ nguyên chia tập train/valid/test của bản xuất (valid -> val).

  python -m training.prepare_roboflow --src data/raw/rf-automatic-meter-reading --counter-class kwh-rating \
      --out-counter data/counter-rf-automatic
"""

from __future__ import annotations

import argparse
import ast
import io
import re
from pathlib import Path

from PIL import Image

from .common import IMAGE_EXTENSIONS, place, write_dataset_files, yolo_line

SPLIT_DIRS = {"train": "train", "valid": "val", "test": "test"}
MAX_SIDE = 1280
JPEG_QUALITY = 90


def class_names(src: Path) -> list[str]:
    """Danh sách tên lớp từ data.yaml (dòng `names: [...]`)."""
    match = re.search(r"^names:\s*(\[.*\])\s*$", (src / "data.yaml").read_text(), re.M)
    if not match:
        raise ValueError("data.yaml không có dòng names: [...]")
    return ast.literal_eval(match.group(1))


def label_boxes(path: Path) -> list[tuple[int, tuple[float, float, float, float]]]:
    """(lớp, hộp x1,y1,x2,y2 chuẩn hoá 0-1) của từng dòng nhãn; đa giác -> hộp bao."""
    result = []
    for line in path.read_text().splitlines():
        parts = line.split()
        if not parts:
            continue
        values = [float(v) for v in parts[1:]]
        if len(values) == 4:
            x, y, w, h = values
            box = (x - w / 2, y - h / 2, x + w / 2, y + h / 2)
        elif len(values) >= 6 and len(values) % 2 == 0:
            box = (min(values[0::2]), min(values[1::2]), max(values[0::2]), max(values[1::2]))
        else:
            raise ValueError(f"{path}: dòng nhãn không hợp lệ: {line[:80]}")
        result.append((int(parts[0]), box))
    return result


def build(src: Path, out: Path, counter_class: str, prefix: str, max_side: int) -> None:
    names = class_names(src)
    if counter_class not in names:
        raise ValueError(f"không có lớp '{counter_class}', các lớp hiện có: {names}")
    counter_id = names.index(counter_class)
    stats = {"source": str(src.name), "counter_class": counter_class, "classes_in_source": names, "kept": {}, "dropped_no_counter": 0, "dropped_many_counters": 0}

    for source_split, split in SPLIT_DIRS.items():
        kept = 0
        for image_path in sorted((src / source_split / "images").iterdir()):
            if image_path.suffix.lower() not in IMAGE_EXTENSIONS:
                continue
            counters = [b for c, b in label_boxes(src / source_split / "labels" / f"{image_path.stem}.txt") if c == counter_id]
            if not counters:
                stats["dropped_no_counter"] += 1
                continue
            if len(counters) > 1:
                stats["dropped_many_counters"] += 1
                continue
            image = Image.open(image_path).convert("RGB")
            image.thumbnail((max_side, max_side))
            buffer = io.BytesIO()
            image.save(buffer, "JPEG", quality=JPEG_QUALITY)
            x1, y1, x2, y2 = counters[0]
            width, height = image.size
            place(out, split, f"{prefix}_{split}_{kept:05d}.jpg", buffer.getvalue(), [yolo_line(0, (x1 * width, y1 * height, x2 * width, y2 * height), width, height)])
            kept += 1
        stats["kept"][split] = kept
    write_dataset_files(out, ["counter"], stats)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--src", type=Path, required=True)
    parser.add_argument("--out-counter", type=Path, required=True)
    parser.add_argument("--counter-class", required=True)
    parser.add_argument("--prefix", default="rf")
    parser.add_argument("--max-side", type=int, default=MAX_SIDE)
    a = parser.parse_args()
    build(a.src, a.out_counter, a.counter_class, a.prefix, a.max_side)
