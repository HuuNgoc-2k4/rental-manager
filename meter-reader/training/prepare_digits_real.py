"""Ô số THẬT của bộ Roboflow + nhãn chữ số trong digit_labels.csv -> dữ liệu tầng 2.

Nhãn: số đọc chép bằng mắt, box từng chữ số khớp tự động theo bước bánh xe rồi soát lại bằng mắt. Ảnh cắt có viền ngẫu nhiên
quanh hàng số, vì box của tầng 1 trên công tơ Việt Nam thường rộng, lấn sang khoảng trống bên trái và chữ `kWh`.

Công tơ EMIC/Gelex có thêm bánh xe 1/10 trong khung trắng, bộ Roboflow hầu như không có. Một phần ảnh TRAIN và VAL được vẽ thêm
bánh xe này (chữ số lấy từ chính ảnh thật) và chữ `kWh`, KHÔNG gán nhãn: bánh 1/10 không tính tiền và luôn quay dở giữa hai số,
nên model phải coi nó là nền. Tập test giữ nguyên ảnh thật.

  python -m training.prepare_digits_real --src data/counter-rf-automatic --out data/digits-real
"""

from __future__ import annotations

import argparse
import csv
import io
import random
from pathlib import Path

import numpy as np
from PIL import Image, ImageDraw, ImageFilter, ImageFont

from .common import place, write_dataset_files, yolo_line

LABELS = Path(__file__).with_name("digit_labels.csv")
COPIES = {"train": 8, "val": 3, "test": 1}
TENTHS_RATE = 0.65  # tỉ lệ ảnh train/val được vẽ thêm bánh xe 1/10
DIGIT_HEIGHT = 56  # chiều cao chữ số sau khi phóng, đủ nét để vẽ thêm bánh xe
MAX_UPSCALE = 3.0
JPEG_QUALITY = 90
Box = tuple[float, float, float, float]


def load_labels(path: Path) -> list[dict]:
    with path.open(newline="") as f:
        return [{**row, "boxes": [tuple(map(float, b.split())) for b in row["boxes"].split(";")]} for row in csv.DictReader(f)]


def drop_repeated_meters(rows: list[dict]) -> list[dict]:
    """Bộ gốc có nhiều ảnh của cùng một đồng hồ nằm ở các tập khác nhau. Bốn chữ số đầu trùng thì coi là một đồng hồ,
    giữ ở tập được ưu tiên trước (test, val, train) để điểm test không bị ảo."""
    owner: dict[str, str] = {}
    for split in ("test", "val", "train"):
        for row in rows:
            if row["split"] == split:
                owner.setdefault(row["reading"][:4], split)
    return [row for row in rows if owner[row["reading"][:4]] == row["split"]]


def draw_tenths_wheel(image: Image.Image, boxes: list[Box], rng: random.Random) -> None:
    """Vẽ khung trắng có bánh xe 1/10 ngay sau chữ số cuối, rồi dải tối và chữ kWh tới mép phải."""
    pitch = (boxes[-1][0] - boxes[0][0]) / (len(boxes) - 1)
    _, top, last_right, bottom = boxes[-1]
    height = bottom - top
    row = np.asarray(image.crop([int(v) for v in (boxes[0][0], min(b[1] for b in boxes), last_right, max(b[3] for b in boxes))]))
    dark = tuple(int(v) for v in np.percentile(row.reshape(-1, 3), 30, axis=0))
    brightness = rng.uniform(0.8, 1.1)
    light = tuple(min(245, int(v * brightness)) for v in np.maximum(np.percentile(row.reshape(-1, 3), 97, axis=0), 120))

    # Chữ số thật lấy từ hàng số: độ sáng của nét là mặt nạ, tô lại bằng màu mực
    x1, y1, x2, y2 = (int(v) for v in rng.choice(boxes))
    glyph = image.crop((x1, y1, x2, y2)).convert("L")
    low, high = np.percentile(np.asarray(glyph), [35, 96])
    mask = glyph.point(lambda v: int(min(1.0, max(0.0, (v - low) / max(1.0, high - low))) * 255))

    draw = ImageDraw.Draw(image)
    left = last_right + pitch * rng.uniform(0.02, 0.2)
    right = left + pitch * rng.uniform(1.0, 1.35)
    draw.rectangle((left, top - height * 0.6, image.width, bottom + height * 0.35), fill=dark)
    draw.rectangle((left, top - height * rng.uniform(0.2, 0.4), right, bottom + height * rng.uniform(0.2, 0.4)), fill=light)
    inset = pitch * rng.uniform(0.12, 0.25)
    window = Image.new("RGB", (max(4, int(right - left - 2 * inset)), max(4, int(height * rng.uniform(1.0, 1.25)))))
    if rng.random() < 0.7:
        window.paste(tuple(rng.randint(205, 245) for _ in range(3)), (0, 0, *window.size))
        ink = (rng.randint(170, 220), rng.randint(25, 70), rng.randint(35, 80)) if rng.random() < 0.75 else (rng.randint(20, 70),) * 3
    else:  # đời EMIC cũ: bánh 1/10 cũng nền đen chữ trắng, chỉ khác ở khung trắng bao quanh
        window.paste(dark, (0, 0, *window.size))
        ink = light
    offset = rng.uniform(-0.6, 0.6) * height
    for shift in (-1.2, 0, 1.2):
        window.paste(ink, ((window.width - mask.width) // 2, int(offset + shift * height)), mask)
    image.paste(window, (int(left + inset), int(top)))

    if rng.random() < 0.8:
        font = ImageFont.load_default(size=height * rng.uniform(0.9, 1.2))
        draw.text((right + pitch * rng.uniform(0.1, 0.5), top - height * 0.1), "kWh", fill=light, font=font)


def compose(photo: Image.Image, boxes: list[Box], rng: random.Random, tenths: bool) -> tuple[Image.Image, list[Box]]:
    """Cắt hàng số với viền ngẫu nhiên, phóng cho chữ số cao cỡ DIGIT_HEIGHT, tuỳ chọn vẽ thêm bánh xe 1/10."""
    pitch = (boxes[-1][0] - boxes[0][0]) / (len(boxes) - 1)
    height = boxes[0][3] - boxes[0][1]
    margin_y = height * rng.uniform(0.1, 0.6)
    left = max(0, int(boxes[0][0] - pitch * rng.uniform(0.15, 1.6)))
    top = max(0, int(min(b[1] for b in boxes) - margin_y))
    right = min(photo.width, int(boxes[-1][2] + pitch * (rng.uniform(1.3, 3.2) if tenths else rng.uniform(0.15, 1.6))) + 1)
    bottom = min(photo.height, int(max(b[3] for b in boxes) + margin_y) + 1)
    scale = min(MAX_UPSCALE, DIGIT_HEIGHT / height)
    crop = photo.crop((left, top, right, bottom))
    crop = crop.resize((round(crop.width * scale), round(crop.height * scale)), Image.BICUBIC)
    placed = [((x1 - left) * scale, (y1 - top) * scale, (x2 - left) * scale, (y2 - top) * scale) for x1, y1, x2, y2 in boxes]
    if tenths:
        draw_tenths_wheel(crop, placed, rng)
        crop = crop.filter(ImageFilter.GaussianBlur(rng.uniform(0.4, 1.4)))
    clipped = [(max(0.0, a), max(0.0, b), min(crop.width, c), min(crop.height, d)) for a, b, c, d in placed]
    return crop, clipped


def build(src: Path, labels: Path, out: Path, copies: dict[str, int], seed: int) -> None:
    all_rows = load_labels(labels)
    rows = drop_repeated_meters(all_rows)
    rng = random.Random(seed)
    stats: dict = {"source": src.name, "labelled": len(all_rows), "dropped_repeated_meters": len(all_rows) - len(rows), "seed": seed,
                   "copies": copies, "tenths_wheel_rate_train_val": TENTHS_RATE, "photos": {s: 0 for s in copies}, "images": {s: 0 for s in copies}}
    for row in rows:
        split = row["split"]
        photo = Image.open(src / "images" / split / row["file"]).convert("RGB")
        stats["photos"][split] += 1
        for copy in range(copies[split]):
            crop, boxes = compose(photo, row["boxes"], rng, split != "test" and rng.random() < TENTHS_RATE)
            buffer = io.BytesIO()
            crop.save(buffer, "JPEG", quality=JPEG_QUALITY)
            place(out, split, f"{Path(row['file']).stem}_{copy}.jpg", buffer.getvalue(),
                  [yolo_line(int(d), b, *crop.size) for d, b in zip(row["reading"], boxes)])
            stats["images"][split] += 1
    write_dataset_files(out, [str(d) for d in range(10)], stats)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--src", type=Path, required=True)
    parser.add_argument("--labels", type=Path, default=LABELS)
    parser.add_argument("--out", type=Path, required=True)
    parser.add_argument("--train-copies", type=int, default=COPIES["train"])
    parser.add_argument("--seed", type=int, default=0)
    a = parser.parse_args()
    build(a.src, a.labels, a.out, {**COPIES, "train": a.train_copies}, a.seed)
