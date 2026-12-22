"""Bộ Roboflow "Water Meter Dataset" (box từng chữ số) -> dữ liệu tầng 1 (ô phần nguyên) và tầng 2 (chữ số phần nguyên).

Mỗi ảnh được xoay cho hàng số nằm ngang (số đỏ về bên phải), bỏ nhãn số đỏ, rồi dựng lại box ô số từ box chữ số nguyên.
Số chữ số nguyên lấy theo dòng đồng hồ, kiểm chéo bằng màu đỏ. Ảnh không khớp thì bỏ. Ảnh soát bằng mắt thấy hỏng ghi vào
water_review.csv (cột stem,action: `drop`, hoặc `flip` để xoay thêm 180 độ).

  python -m training.prepare_water --src data/raw/rf-water-meter --out-counter data/counter-water --out-digits data/digits-water
  (thêm --sheets <thư mục> để chỉ xuất tấm ảnh soát, không dựng bộ dữ liệu)
"""

from __future__ import annotations

import argparse
import csv
import hashlib
import io
import math
import random
import re
from collections import Counter, defaultdict
from pathlib import Path

import numpy as np
from PIL import Image, ImageDraw

from .common import IMAGE_EXTENSIONS, place, write_dataset_files, yolo_line
from .prepare_digits_real import compose
from .prepare_roboflow import label_boxes, save_photo, zoom_crop

REVIEW = Path(__file__).with_name("water_review.csv")
BORDER_CLASS = 10
BRAZIL = re.compile(r"^(US|S\d+|UJ|MNF|TUIV|M\d+|FLODIS)")  # 4 bánh đen + 2-3 bánh đỏ, riêng TUIVICV 5 đen + 3 đỏ
SYNTHETIC = re.compile(r"^\d+_png$")  # một ảnh đồng hồ được ghép số khác vào
CAPPED_FAMILIES = ("US15", "TUIVICV")
FAMILY_CAP = 600
RED_SHARE = 0.04  # tỉ lệ điểm ảnh đỏ trong lõi box để coi là bánh xe đỏ
MAX_OFF_LINE = 0.6  # tâm chữ số lệch khỏi đường thẳng quá chừng này (theo cỡ chữ số): nhãn hỏng hoặc nhiều đồng hồ
MAX_GAP = 1.8  # khoảng cách hai chữ số liền nhau so với bước bánh xe: lớn hơn là thiếu nhãn
MAX_SIDE = 1280
ROTATE_GAIN = 1.25  # xoay nhãn chỉ khi điểm hơn hẳn nhãn gốc
Box = tuple[float, float, float, float]


def integer_count(family: str, red: list[bool]) -> tuple[int, bool] | None:
    """(số chữ số nguyên, có đảo chiều không) từ dòng đồng hồ và cờ đỏ của từng chữ số; None khi không chắc."""
    total = len(red)
    if BRAZIL.match(family):
        expected = 5 if family.startswith("TUIVICV") else 4
        # màu đỏ hay mất vì loá, mờ: chỉ dùng để biết chiều và bắt trường hợp thiếu nhãn
        flipped = sum(red[:total // 2]) > sum(red[-(total // 2):]) if total > 1 else False
        row = red[::-1] if flipped else red
        if family.startswith("TUIVICV"):
            return (expected, flipped) if total == 8 else None
        if total == expected:
            return None if any(red) else (expected, False)
        if total == expected + 1:
            return (expected, flipped) if row[-1] else None
        if total < expected or (total - expected < 3 and row[expected - 1] and all(row[-3:])):
            return None  # ba bánh đỏ mà tổng chỉ 6: thiếu nhãn một bánh đen
        return expected, flipped
    for flipped in (False, True):
        row = red[::-1] if flipped else red
        k = next((i for i, is_red in enumerate(row) if is_red), total)
        if 4 <= k <= 6 and k < total and all(row[k:]):
            return k, flipped
    return (total, False) if not any(red) and total in (4, 5) else None


def turn(box: Box, quarter: int) -> Box:
    """Box chuẩn hoá 0-1 sau khi xoay nhãn quarter x 90 độ theo chiều kim đồng hồ."""
    x1, y1, x2, y2 = box
    for _ in range(quarter):
        x1, y1, x2, y2 = 1 - y2, x1, 1 - y1, x2
    return x1, y1, x2, y2


def texture(gray: np.ndarray, boxes: list[Box]) -> float:
    """Độ tương phản trung bình trong các box: box nằm đúng chữ số thì cao hơn box rơi ra nền."""
    height, width = gray.shape
    values = []
    for x1, y1, x2, y2 in boxes:
        patch = gray[max(0, int(y1 * height)):int(y2 * height) + 1, max(0, int(x1 * width)):int(x2 * width) + 1]
        values.append(float(patch.std()) if patch.size else 0.0)
    return float(np.median(values))


def label_quarter(image: Image.Image, boxes: list[Box]) -> int:
    """Nhãn đang lệch mấy lần 90 độ so với ảnh (0 nếu đúng)."""
    gray = np.asarray(image.convert("L"), dtype=float)
    scores = [texture(gray, [turn(b, q) for b in boxes]) for q in range(4)]
    best = int(np.argmax(scores))
    return best if scores[best] >= scores[0] * ROTATE_GAIN else 0


def redness(image: Image.Image, box: Box) -> float:
    x1, y1, x2, y2 = box
    dx, dy = (x2 - x1) * 0.15, (y2 - y1) * 0.15
    core = np.asarray(image.crop((int(x1 + dx), int(y1 + dy), max(int(x2 - dx), int(x1 + dx) + 1), max(int(y2 - dy), int(y1 + dy) + 1))), dtype=float)
    r, g, b = core[..., 0], core[..., 1], core[..., 2]
    return float(((r > 50) & (r > g * 1.25) & (r > b * 1.15) & (r - g > 20)).mean())


def line_of(boxes: list[Box]) -> tuple[list[int], float, float, float]:
    """(thứ tự chữ số dọc hàng, góc hàng số theo độ, độ lệch khỏi đường thẳng, khoảng hở lớn nhất)."""
    centres = np.array([[(b[0] + b[2]) / 2, (b[1] + b[3]) / 2] for b in boxes])
    centred = centres - centres.mean(0)
    _, _, axes = np.linalg.svd(centred)
    along = axes[0] if axes[0][0] >= 0 else -axes[0]
    position = centred @ along
    order = [int(i) for i in np.argsort(position)]
    size = max(1.0, float(np.median([min(b[2] - b[0], b[3] - b[1]) for b in boxes])))
    off_line = float(np.abs(centred @ np.array([-along[1], along[0]])).max()) / size
    gaps = np.diff(position[order])
    gap = float(gaps.max() / max(np.median(gaps), 1e-6))
    return order, math.degrees(math.atan2(along[1], along[0])), off_line, gap


def rotate(image: Image.Image, boxes: list[Box], angle: float, aspect: float) -> tuple[Image.Image, list[Box]]:
    """Xoay ảnh cho hàng số nằm ngang. Box gốc là hộp đứng bao chữ số nghiêng nên phải thu lại theo `aspect` (cao/rộng của chữ số thẳng)."""
    turned = image.rotate(angle, Image.BICUBIC, expand=True, fillcolor=(114, 114, 114))
    cos, sin = math.cos(math.radians(angle)), math.sin(math.radians(angle))
    result = []
    for x1, y1, x2, y2 in boxes:
        x, y = (x1 + x2) / 2 - image.width / 2, (y1 + y2) / 2 - image.height / 2
        cx, cy = x * cos + y * sin + turned.width / 2, -x * sin + y * cos + turned.height / 2
        if abs(sin) < 0.09:  # gần thẳng: giữ nguyên cỡ box
            w, h = x2 - x1, y2 - y1
        else:
            w = (x2 - x1 + y2 - y1) / ((1 + aspect) * (abs(cos) + abs(sin)))
            h = w * aspect
        result.append((max(0.0, cx - w / 2), max(0.0, cy - h / 2), min(turned.width, cx + w / 2), min(turned.height, cy + h / 2)))
    return turned, result


def family_of(stem: str) -> str:
    return stem.split("_")[0]


def meter_of(stem: str, reading: str) -> str:
    """Khoá gom ảnh cùng một đồng hồ để chúng nằm chung một tập."""
    match = re.match(r"^(.+_\d{4}_\d+)_\d+_jpg$", stem)
    if match:
        return match.group(1)
    return f"{family_of(stem)}_{reading}"


def split_of(key: str) -> str:
    bucket = int(hashlib.md5(key.encode()).hexdigest(), 16) % 10
    return {0: "test", 1: "val"}.get(bucket, "train")


def load_review(path: Path) -> dict[str, str]:
    if not path.exists():
        return {}
    with path.open(newline="") as f:
        return {row["stem"]: row["action"] for row in csv.DictReader(f)}


def spread(samples: list[dict], cap: int) -> list[dict]:
    """Lấy tối đa cap ảnh, xoay vòng giữa các đồng hồ để đa dạng số đọc và góc chụp."""
    groups: dict[str, list[dict]] = defaultdict(list)
    for sample in sorted(samples, key=lambda s: hashlib.md5(s["stem"].encode()).hexdigest()):
        groups[sample["meter"]].append(sample)
    rounds = [(i, hashlib.md5(k.encode()).hexdigest(), sample) for k, group in groups.items() for i, sample in enumerate(group)]
    return [sample for _, _, sample in sorted(rounds, key=lambda r: r[:2])][:cap]


def scan(src: Path, review: dict[str, str]) -> tuple[list[dict], Counter]:
    """Đọc nhãn, áp luật lọc và chọn ảnh. Chưa xoay ảnh."""
    dropped: Counter = Counter()
    samples = []
    paths = sorted(p for p in src.glob("*/images/*") if p.suffix.lower() in IMAGE_EXTENSIONS)
    for path in paths:
        stem = path.name.split(".rf.")[0]
        if SYNTHETIC.match(stem):
            dropped["synthetic"] += 1
            continue
        image = Image.open(path).convert("RGB")
        rows = [r for r in label_boxes(path.parent.parent / "labels" / f"{path.stem}.txt") if r[0] != BORDER_CLASS]
        if len(rows) < 4 or len(rows) > 9:
            dropped["digit_count"] += 1
            continue
        boxes = [(b[0] * image.width, b[1] * image.height, b[2] * image.width, b[3] * image.height) for _, b in rows]
        order, angle, off_line, gap = line_of(boxes)
        if off_line > MAX_OFF_LINE or gap > MAX_GAP:
            dropped["labels_not_one_row"] += 1
            continue
        count = integer_count(family_of(stem), [redness(image, boxes[i]) > RED_SHARE for i in order])
        if count is None:
            dropped["integer_part_unclear"] += 1
            continue
        integers, flipped = count
        if flipped:
            order, angle = order[::-1], angle + 180
        reading = "".join(str(rows[i][0]) for i in order[:integers])
        samples.append({"path": path, "stem": stem, "reading": reading, "boxes": [boxes[i] for i in order[:integers]], "angle": angle,
                        "meter": meter_of(stem, reading)})

    upright: dict[str, list[float]] = defaultdict(list)
    for s in samples:
        if abs(math.sin(math.radians(s["angle"]))) < 0.09:
            upright[family_of(s["stem"])] += [(b[3] - b[1]) / max(1.0, b[2] - b[0]) for b in s["boxes"]]
    overall = float(np.median([v for values in upright.values() for v in values] or [1.5]))
    for s in samples:
        s["aspect"] = float(np.median(upright.get(family_of(s["stem"])) or [overall]))

    selected = []
    for family in CAPPED_FAMILIES:
        members = [s for s in samples if family_of(s["stem"]) == family]
        selected += spread(members, FAMILY_CAP)
        dropped["over_family_cap"] += max(0, len(members) - FAMILY_CAP)
    selected += [s for s in samples if family_of(s["stem"]) not in CAPPED_FAMILIES]
    return apply_review(selected, review, dropped), dropped


def apply_review(samples: list[dict], review: dict[str, str], dropped: Counter) -> list[dict]:
    """Loại theo mắt sau khi chọn, để thêm dòng vào file soát không kéo ảnh chưa soát vào thay."""
    kept = []
    for s in sorted(samples, key=lambda s: s["stem"]):
        actions = review.get(s["stem"], "").split("_")  # ghép được, ví dụ `q1_gas`
        if "drop" in actions:
            dropped["rejected_by_eye"] += 1
            continue
        if "flip" in actions:
            s["angle"] += 180
            s["boxes"] = s["boxes"][::-1]
            s["reading"] = s["reading"][::-1]
        if "gas" in actions:
            s["split"] = "train"
        kept.append(s)
    return kept


def upright_photo(sample: dict) -> tuple[Image.Image, list[Box]]:
    return rotate(Image.open(sample["path"]).convert("RGB"), sample["boxes"], sample["angle"], sample["aspect"])


def union(boxes: list[Box]) -> Box:
    return min(b[0] for b in boxes), min(b[1] for b in boxes), max(b[2] for b in boxes), max(b[3] for b in boxes)


def sheets(samples: list[dict], out: Path, columns: int = 5, rows: int = 12) -> None:
    """Tấm ảnh soát: mỗi ô là hàng số đã xoay, box xanh quanh chữ số nguyên, ghi số thứ tự; index.csv đổi số thứ tự ra stem."""
    out.mkdir(parents=True, exist_ok=True)
    width, height = 320, 90
    with (out / "index.csv").open("w", newline="") as f:
        writer = csv.writer(f)
        writer.writerow(["index", "stem", "reading"])
        for page in range(0, len(samples), columns * rows):
            sheet = Image.new("RGB", (width * columns, height * rows), (30, 30, 30))
            for slot, sample in enumerate(samples[page:page + columns * rows]):
                photo, boxes = upright_photo(sample)
                draw = ImageDraw.Draw(photo)
                for box in boxes:
                    draw.rectangle(box, outline=(0, 255, 0), width=max(1, int((box[2] - box[0]) / 18)))
                x1, y1, x2, y2 = union(boxes)
                pitch = (x2 - x1) / len(boxes)
                tile = photo.crop((int(x1 - pitch), int(y1 - (y2 - y1) * 0.4), int(x2 + pitch * 3.5), int(y2 + (y2 - y1) * 0.4)))
                scale = min((width - 4) / tile.width, (height - 16) / tile.height)
                tile = tile.resize((max(1, int(tile.width * scale)), max(1, int(tile.height * scale))), Image.BICUBIC)
                x, y = (slot % columns) * width, (slot // columns) * height
                sheet.paste(tile, (x + 2, y + 14))
                ImageDraw.Draw(sheet).text((x + 2, y + 2), f"#{page + slot}  {sample['reading']}", fill=(255, 255, 0))
                writer.writerow([page + slot, sample["stem"], sample["reading"]])
            sheet.save(out / f"sheet_{page // (columns * rows):03d}.jpg", quality=85)


def build(samples: list[dict], dropped: Counter, source: str, prefix: str, out_counter: Path, out_digits: Path, seed: int) -> None:
    rng = random.Random(seed)
    photos: Counter = Counter()
    for number, sample in enumerate(samples):
        split = sample.get("split") or split_of(sample["meter"])
        photos[split] += 1
        photo, boxes = upright_photo(sample)
        name = f"{prefix}_{number:05d}"
        counter = union(boxes)

        crop, placed = compose(photo, boxes, rng, False)
        buffer = io.BytesIO()
        crop.save(buffer, "JPEG", quality=90)
        place(out_digits, split, f"{name}.jpg", buffer.getvalue(), [yolo_line(int(d), b, *crop.size) for d, b in zip(sample["reading"], placed)])

        if split != "test":
            left, top, right, bottom = zoom_crop(photo.width, photo.height, counter, rng)
            save_photo(out_counter, split, f"{name}_zoom0.jpg", photo.crop((left, top, right, bottom)),
                       (counter[0] - left, counter[1] - top, counter[2] - left, counter[3] - top), MAX_SIDE)
        save_photo(out_counter, split, f"{name}.jpg", photo, counter, MAX_SIDE)

    stats = {"source": source, "seed": seed, "dropped": dict(dropped), "photos": dict(photos), "total": len(samples)}
    write_dataset_files(out_counter, ["counter"], stats)
    write_dataset_files(out_digits, [str(d) for d in range(10)], stats)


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
        print(len(kept), dict(dropped), Counter(family_of(s["stem"]) for s in kept).most_common(15))
    else:
        build(*scan(a.src, load_review(a.review)), a.src.name, "water", a.out_counter, a.out_digits, a.seed)
