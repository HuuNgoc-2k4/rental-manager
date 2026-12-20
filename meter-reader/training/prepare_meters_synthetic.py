"""Ảnh NGUYÊN ĐỒNG HỒ giả lập, có nhãn vùng dãy số (tầng 1) và từng chữ số (tầng 2).

Nguồn chữ số: Meter Digit Image Dataset (Zenodo 24287729, CC BY 4.0), ảnh thật của từng bánh số. Script ghép một dãy
số vào ô số, đặt ô số lên mặt đồng hồ có chữ in và vạch gây nhiễu, rồi đặt cảnh lệch góc (xoay, phối cảnh, mờ, nhiễu,
JPEG). Nhãn được tính bằng cách biến đổi chính toạ độ các ô qua cùng phép phối cảnh nên khớp với ảnh.

Hai bộ dữ liệu ra cùng lúc, đúng như đường ống thật:
  out-counter: ảnh nguyên đồng hồ, 1 lớp `counter`   -> huấn luyện tầng 1
  out-digits:  ảnh cắt theo box ô số (+5% viền, như pipeline.py), 10 lớp 0-9 -> huấn luyện tầng 2
Chia train/val/test theo ảnh chữ số GỐC trước khi ghép. Mặt đồng hồ vẽ bằng code nên ảnh vẫn là giả lập: dùng để khởi
động và để kiểm tra đường ống, số đo trên tập này không thay cho số đo trên ảnh thật.

  python -m training.prepare_meters_synthetic --src data/raw/digits-zenodo/digitsDataset \
      --out-counter data/counter-synthetic --out-digits data/digits-from-meters
"""

from __future__ import annotations

import argparse
import csv
import io
import math
import random
from pathlib import Path

import numpy as np
from PIL import Image, ImageDraw, ImageFilter, ImageFont, ImageOps

from .common import place, random_split, write_dataset_files, yolo_line
from .prepare_digits_zenodo import load_crops

IMAGES_PER_SPLIT = {"train": 2000, "val": 250, "test": 250}
CANVAS = 640
COUNTER_CROP_PADDING = 0.05  # khớp COUNTER_CROP_PADDING trong app/pipeline.py
MAX_ATTEMPTS = 20  # số lần dựng lại khi ô số bị đẩy ra ngoài khung
WINDOW_BORDER = (4, 9)  # bề dày viền ô số, pixel
CELL_GAP = (0, 3)
INVERT_PROBABILITY = 0.3  # bánh số chữ tối trên nền sáng
RED_LAST_CELL_PROBABILITY = 0.3  # bánh cuối màu đỏ như đồng hồ điện
JPEG_QUALITY = (60, 95)
PRINTED_TEXTS = ["kWh", "230V", "50Hz", "10(60)A", "1600 imp/kWh", "No 20481", "m3", "CL 2", "Q3 2.5", "2024"]
SCENE_COLORS = [(188, 174, 150), (120, 128, 135), (92, 82, 70), (200, 205, 210), (70, 90, 80), (150, 120, 100)]
FACE_COLORS = [(238, 238, 232), (214, 222, 230), (230, 224, 206), (176, 186, 196), (245, 245, 245)]

Point = tuple[float, float]


def solve_homography(src: list[Point], dst: list[Point]) -> list[float]:
    """8 hệ số a..h để (x, y) -> ((ax+by+c)/(gx+hy+1), (dx+ey+f)/(gx+hy+1))."""
    rows, rhs = [], []
    for (x, y), (u, v) in zip(src, dst):
        rows.append([x, y, 1, 0, 0, 0, -u * x, -u * y])
        rows.append([0, 0, 0, x, y, 1, -v * x, -v * y])
        rhs.extend([u, v])
    return list(np.linalg.solve(np.array(rows, dtype=float), np.array(rhs, dtype=float)))


def apply_homography(coeffs: list[float], points: list[Point]) -> list[Point]:
    a, b, c, d, e, f, g, h = coeffs
    return [((a * x + b * y + c) / (g * x + h * y + 1), (d * x + e * y + f) / (g * x + h * y + 1)) for x, y in points]


def bounding_box(points: list[Point]) -> tuple[float, float, float, float]:
    xs, ys = [p[0] for p in points], [p[1] for p in points]
    return min(xs), min(ys), max(xs), max(ys)


def corners(box: tuple[float, float, float, float]) -> list[Point]:
    x1, y1, x2, y2 = box
    return [(x1, y1), (x2, y1), (x2, y2), (x1, y2)]


def build_counter_strip(
    crops: dict[int, list[Path]], digits: int, rng: random.Random
) -> tuple[Image.Image, list[tuple[int, tuple[float, float, float, float]]], str]:
    """Dải ô số (RGB) + box từng chữ số trong hệ toạ độ của dải."""
    values = [rng.randrange(10) for _ in range(digits)]
    invert = rng.random() < INVERT_PROBABILITY
    red_last = rng.random() < RED_LAST_CELL_PROBABILITY
    border = rng.randint(*WINDOW_BORDER)
    cells = [Image.open(rng.choice(crops[v])).convert("L") for v in values]
    gaps = [rng.randint(*CELL_GAP) for _ in range(digits - 1)]
    width = sum(c.width for c in cells) + sum(gaps) + 2 * border
    height = max(c.height for c in cells) + 2 * border
    strip = Image.new("RGB", (width, height), (18, 18, 18))

    x, boxes = border, []
    for index, (value, cell) in enumerate(zip(values, cells)):
        gray = np.asarray(ImageOps.invert(cell) if invert else cell, dtype=float)
        tint = (1.0, 0.45, 0.4) if red_last and index == digits - 1 else (1.0, 1.0, 1.0)
        rgb = np.stack([gray * t for t in tint], axis=-1).clip(0, 255).astype("uint8")
        strip.paste(Image.fromarray(rgb), (x, border))
        boxes.append((value, (float(x), float(border), float(x + cell.width), float(border + cell.height))))
        if index < digits - 1:
            x += cell.width + gaps[index]
    return strip, boxes, "".join(str(v) for v in values)


def draw_face(draw: ImageDraw.ImageDraw, rng: random.Random, window: tuple[int, int, int, int]) -> None:
    """Chữ in và vạch trên mặt đồng hồ, tránh đè lên ô số."""
    ink = (rng.randint(20, 70),) * 3
    wx1, wy1, wx2, wy2 = window
    for _ in range(rng.randint(3, 7)):
        text = rng.choice(PRINTED_TEXTS)
        font = ImageFont.load_default(size=rng.randint(14, 30))
        w, h = draw.textbbox((0, 0), text, font=font)[2:]
        above = rng.random() < 0.5
        y = rng.randint(max(0, wy1 - h - 90), max(1, wy1 - h - 6)) if above else rng.randint(wy2 + 6, wy2 + 90)
        x = rng.randint(max(0, wx1 - 60), max(1, wx2 - w + 60))
        draw.text((x, y), text, fill=ink, font=font)
    for _ in range(rng.randint(0, 3)):
        y = rng.choice([wy1 - rng.randint(8, 30), wy2 + rng.randint(8, 30)])
        draw.line([(wx1 - rng.randint(0, 40), y), (wx2 + rng.randint(0, 40), y)], fill=ink, width=rng.randint(1, 3))


def make_scene(strip: Image.Image, rng: random.Random) -> tuple[Image.Image, tuple[int, int, int, int]]:
    """Ảnh phẳng 640x640 gồm nền, mặt đồng hồ và ô số; trả về ảnh và box ô số."""
    scene_color = rng.choice(SCENE_COLORS)
    canvas = Image.new("RGB", (CANVAS, CANVAS), scene_color)
    draw = ImageDraw.Draw(canvas)

    scale = rng.uniform(0.75, 1.15) * min(1.0, CANVAS * rng.uniform(0.42, 0.58) / strip.width)
    strip = strip.resize((max(1, round(strip.width * scale)), max(1, round(strip.height * scale))), Image.BICUBIC)
    wx = (CANVAS - strip.width) // 2 + rng.randint(-30, 30)
    wy = rng.randint(int(CANVAS * 0.38), int(CANVAS * 0.5))
    window = (wx, wy, wx + strip.width, wy + strip.height)

    face = rng.choice(FACE_COLORS)
    margin = rng.randint(30, 80)
    face_box = (margin, margin + rng.randint(0, 40), CANVAS - margin, CANVAS - margin - rng.randint(0, 40))
    if rng.random() < 0.5:
        draw.rounded_rectangle(face_box, radius=rng.randint(10, 60), fill=face, outline=(30, 30, 30), width=3)
    else:
        draw.ellipse(face_box, fill=face, outline=(30, 30, 30), width=3)
    draw_face(draw, rng, window)
    canvas.paste(strip, (wx, wy))
    return canvas, window


def random_warp(rng: random.Random) -> list[Point]:
    """4 góc đích của khung 640x640: xoay, phóng to/thu nhỏ, dịch và nghiêng nhẹ."""
    angle, scale = math.radians(rng.uniform(-12, 12)), rng.uniform(0.85, 1.1)
    centre = (CANVAS / 2 + rng.uniform(-20, 20), CANVAS / 2 + rng.uniform(-20, 20))
    jitter = CANVAS * 0.06
    result = []
    for x, y in corners((0, 0, CANVAS, CANVAS)):
        dx, dy = (x - CANVAS / 2) * scale, (y - CANVAS / 2) * scale
        rx, ry = dx * math.cos(angle) - dy * math.sin(angle), dx * math.sin(angle) + dy * math.cos(angle)
        result.append((centre[0] + rx + rng.uniform(-jitter, jitter), centre[1] + ry + rng.uniform(-jitter, jitter)))
    return result


def degrade(image: Image.Image, rng: random.Random) -> Image.Image:
    """Sáng tối, mờ, nhiễu hạt."""
    arr = np.asarray(image, dtype=float) * rng.uniform(0.6, 1.2) + rng.uniform(-25, 25)
    image = Image.fromarray(arr.clip(0, 255).astype("uint8"))
    if rng.random() < 0.5:
        image = image.filter(ImageFilter.GaussianBlur(rng.uniform(0.4, 1.8)))
    noise = np.random.default_rng(rng.randrange(2**32)).normal(0, rng.uniform(1, 7), (CANVAS, CANVAS, 3))
    return Image.fromarray((np.asarray(image, dtype=float) + noise).clip(0, 255).astype("uint8"))


def jpeg(image: Image.Image, rng: random.Random) -> bytes:
    buffer = io.BytesIO()
    image.save(buffer, "JPEG", quality=rng.randint(*JPEG_QUALITY))
    return buffer.getvalue()


def make_sample(crops: dict[int, list[Path]], digits: int, rng: random.Random) -> dict:
    """Một ảnh nguyên đồng hồ: bytes JPEG, box ô số, box từng chữ số, số đọc đúng."""
    for _ in range(MAX_ATTEMPTS):
        strip, strip_boxes, reading = build_counter_strip(crops, digits, rng)
        scene, window = make_scene(strip, rng)
        factor = (window[2] - window[0]) / strip.width
        origin_x, origin_y = window[0], window[1]
        flat_digits = [
            (v, corners((origin_x + b[0] * factor, origin_y + b[1] * factor, origin_x + b[2] * factor, origin_y + b[3] * factor)))
            for v, b in strip_boxes
        ]
        dst = random_warp(rng)
        src = corners((0, 0, CANVAS, CANVAS))
        forward = solve_homography(src, dst)
        counter_box = bounding_box(apply_homography(forward, corners(window)))
        if counter_box[0] < 0 or counter_box[1] < 0 or counter_box[2] > CANVAS or counter_box[3] > CANVAS:
            continue
        inverse = solve_homography(dst, src)  # PIL ánh xạ ảnh ra -> ảnh vào
        warped = scene.transform((CANVAS, CANVAS), Image.PERSPECTIVE, inverse, Image.BICUBIC, fillcolor=scene.getpixel((2, 2)))
        warped = degrade(warped, rng)
        digit_boxes = [(v, bounding_box(apply_homography(forward, pts))) for v, pts in flat_digits]
        return {"image": warped, "counter": counter_box, "digits": digit_boxes, "reading": reading}
    raise RuntimeError("không dựng được ảnh hợp lệ, kiểm tra tham số cảnh")


def crop_counter(sample: dict, rng: random.Random) -> tuple[bytes, list[str]]:
    """Cắt như pipeline.py: box ô số + viền 5%, rồi dịch box chữ số về toạ độ ảnh cắt."""
    x1, y1, x2, y2 = sample["counter"]
    pad_x, pad_y = (x2 - x1) * COUNTER_CROP_PADDING, (y2 - y1) * COUNTER_CROP_PADDING
    left, top = max(0, math.floor(x1 - pad_x)), max(0, math.floor(y1 - pad_y))
    right, bottom = min(CANVAS, math.ceil(x2 + pad_x)), min(CANVAS, math.ceil(y2 + pad_y))
    crop = sample["image"].crop((left, top, right, bottom))
    lines = [yolo_line(v, (b[0] - left, b[1] - top, b[2] - left, b[3] - top), crop.width, crop.height) for v, b in sample["digits"]]
    return jpeg(crop, rng), lines


def build(src: Path, out_counter: Path, out_digits: Path, digits: int, seed: int, counts: dict[str, int]) -> None:
    crops = load_crops(src)
    per_split = {d: random_split(paths, seed) for d, paths in crops.items()}
    rng = random.Random(seed)
    readings = []
    for split, count in counts.items():
        pool = {d: per_split[d][split] for d in per_split}
        for i in range(count):
            sample = make_sample(pool, digits, rng)
            name = f"{split}_{i:05d}.jpg"
            place(out_counter, split, name, jpeg(sample["image"], rng), [yolo_line(0, sample["counter"], CANVAS, CANVAS)])
            crop_bytes, digit_lines = crop_counter(sample, rng)
            place(out_digits, split, name, crop_bytes, digit_lines)
            readings.append((split, name, sample["reading"]))

    with (out_counter / "readings.csv").open("w", newline="") as handle:
        writer = csv.writer(handle)
        writer.writerow(["split", "file", "reading"])
        writer.writerows(readings)
    base = {
        "source": "Meter Digit Image Dataset, doi:10.5281/zenodo.24287729 (CC BY 4.0) + mặt đồng hồ vẽ bằng code",
        "kind": "synthetic whole-meter images", "digits_per_meter": digits, "seed": seed, "images": counts,
        "canvas": CANVAS, "invert_probability": INVERT_PROBABILITY, "red_last_cell_probability": RED_LAST_CELL_PROBABILITY,
        "source_crops": sum(len(p) for p in crops.values()),
        "source_crops_per_split": {s: sum(len(per_split[d][s]) for d in per_split) for s in counts},
    }
    write_dataset_files(out_counter, ["counter"], {**base, "stage": "counter", "objects_per_image": 1})
    write_dataset_files(out_digits, [str(d) for d in range(10)], {**base, "stage": "digits", "objects_per_image": digits})


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--src", type=Path, required=True)
    parser.add_argument("--out-counter", type=Path, required=True)
    parser.add_argument("--out-digits", type=Path, required=True)
    parser.add_argument("--digits", type=int, default=5)
    parser.add_argument("--seed", type=int, default=0)
    for split, default in IMAGES_PER_SPLIT.items():
        parser.add_argument(f"--{split}-images", type=int, default=default)
    a = parser.parse_args()
    build(a.src, a.out_counter, a.out_digits, a.digits, a.seed, {s: getattr(a, f"{s}_images") for s in IMAGES_PER_SPLIT})
