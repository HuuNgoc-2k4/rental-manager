"""Bộ Roboflow Universe xuất định dạng YOLOv8 -> dữ liệu tầng 1 (vùng ô số `counter`).

Chỉ giữ ảnh có ĐÚNG MỘT box thuộc lớp ô số (pipeline.py từ chối ảnh có nhiều ô số), bỏ các lớp khác (ví dụ số seri).
Nhãn dạng đa giác (một số ảnh) được đổi thành hộp bao. Ảnh thu nhỏ về --max-side để đỡ tốn đĩa, nhãn đã chuẩn hoá
nên không đổi. Giữ nguyên chia tập train/valid/test của bản xuất (valid -> val).

Ảnh gốc hầu hết chụp cả đồng hồ, trong khi máy quét trên web bảo người dùng đưa ô số sát khung ngắm. `--zoom-copies N` thêm N ảnh
cắt gần quanh ô số cho mỗi ảnh train và val (tập test giữ nguyên) để tầng 1 quen với ảnh chụp gần.

  python -m training.prepare_roboflow --src data/raw/rf-automatic-meter-reading --counter-class kwh-rating \
      --out-counter data/counter-zoom --zoom-copies 1
"""

from __future__ import annotations

import argparse
import ast
import io
import random
import re
from pathlib import Path

from PIL import Image

from .common import IMAGE_EXTENSIONS, place, write_dataset_files, yolo_line

SPLIT_DIRS = {"train": "train", "valid": "val", "test": "test"}
MAX_SIDE = 1280
JPEG_QUALITY = 90
ZOOM_FILL = (0.35, 0.95)  # ô số chiếm bao nhiêu phần bề ngang ảnh cắt gần
ZOOM_ASPECT = (0.6, 1.8)  # cao / rộng, gồm cả khung ngang của webcam và khung dọc của điện thoại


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


def zoom_crop(width: int, height: int, box: tuple[float, float, float, float], rng: random.Random) -> tuple[int, int, int, int]:
    """Khung cắt ngẫu nhiên chứa trọn ô số (pixel), ô số chiếm ZOOM_FILL bề ngang."""
    x1, y1, x2, y2 = box
    crop_w = min(width, (x2 - x1) / rng.uniform(*ZOOM_FILL))
    crop_h = min(height, max(crop_w * rng.uniform(*ZOOM_ASPECT), (y2 - y1) * 1.2))
    left = rng.uniform(max(0.0, x2 - crop_w), min(x1, width - crop_w))
    top = rng.uniform(max(0.0, y2 - crop_h), min(y1, height - crop_h))
    return int(left), int(top), min(width, int(left + crop_w) + 1), min(height, int(top + crop_h) + 1)


def save_photo(out: Path, split: str, name: str, image: Image.Image, box: tuple[float, float, float, float], max_side: int) -> None:
    """Thu ảnh về max_side rồi ghi kèm nhãn, box tính theo pixel của ảnh truyền vào."""
    label = yolo_line(0, box, *image.size)
    image.thumbnail((max_side, max_side))
    buffer = io.BytesIO()
    image.save(buffer, "JPEG", quality=JPEG_QUALITY)
    place(out, split, name, buffer.getvalue(), [label])


def build(src: Path, out: Path, counter_class: str, prefix: str, max_side: int, zoom_copies: int = 0) -> None:
    names = class_names(src)
    if counter_class not in names:
        raise ValueError(f"không có lớp '{counter_class}', các lớp hiện có: {names}")
    counter_id = names.index(counter_class)
    rng = random.Random(0)
    stats = {"source": str(src.name), "zoom_copies_train_val": zoom_copies, "counter_class": counter_class, "classes_in_source": names, "kept": {}, "dropped_no_counter": 0, "dropped_many_counters": 0}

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
            width, height = image.size
            x1, y1, x2, y2 = counters[0][0] * width, counters[0][1] * height, counters[0][2] * width, counters[0][3] * height
            for copy in range(zoom_copies if split != "test" else 0):
                left, top, right, bottom = zoom_crop(width, height, (x1, y1, x2, y2), rng)
                save_photo(out, split, f"{prefix}_{split}_{kept:05d}_zoom{copy}.jpg", image.crop((left, top, right, bottom)),
                           (x1 - left, y1 - top, x2 - left, y2 - top), max_side)
            save_photo(out, split, f"{prefix}_{split}_{kept:05d}.jpg", image, (x1, y1, x2, y2), max_side)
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
    parser.add_argument("--zoom-copies", type=int, default=0)
    a = parser.parse_args()
    build(a.src, a.out_counter, a.counter_class, a.prefix, a.max_side, a.zoom_copies)
