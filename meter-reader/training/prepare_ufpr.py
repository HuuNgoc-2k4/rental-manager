"""UFPR-AMR (cần ký license bằng email trường) -> dữ liệu YOLO cho tầng 2 (chữ số) và bổ sung tầng 1.

Bộ này có vị trí từng chữ số, đã chia sẵn train/val/test. Mỗi ảnh có một file .txt cùng tên, dạng `khoá: giá trị`:
vùng ô số (4 số x y w h), giá trị đọc và vị trí từng chữ số. Parser dưới đây đoán khoá theo tên (counter, reading,
digit_N); nếu bộ thật đặt khác thì nó dừng và in file mẫu để sửa, không tự đoán tiếp.

  python -m training.prepare_ufpr --src DIR_UFPR --out-digits data/digits-ufpr --out-counter data/counter-ufpr
"""

from __future__ import annotations

import argparse
import io
import re
from pathlib import Path

from PIL import Image, ImageOps

from .common import IMAGE_EXTENSIONS, place, write_dataset_files, yolo_line

SPLIT_DIRS = {"train": "train", "val": "val", "test": "test"}
CLASS_NAMES = [str(d) for d in range(10)]


def parse_annotation(path: Path) -> dict:
    counter, reading, digits = None, None, {}
    for line in path.read_text(errors="ignore").splitlines():
        key, _, value = line.partition(":")
        key, value = key.strip().lower(), value.strip()
        numbers = [int(float(n)) for n in re.findall(r"-?\d+(?:\.\d+)?", value)]
        if "digit" in key and len(numbers) == 4 and (m := re.search(r"(\d+)", key)):
            digits[int(m.group(1))] = tuple(numbers)
        elif "counter" in key and len(numbers) == 4:
            counter = tuple(numbers)
        elif key in ("reading", "value", "label"):
            reading = re.sub(r"\D", "", value)
    if counter is None or not reading or len(digits) != len(reading):
        raise ValueError(f"Không hiểu định dạng {path}. Nội dung:\n{path.read_text(errors='ignore')}")
    return {"counter": counter, "reading": reading, "digits": [digits[i] for i in sorted(digits)]}


def xywh_to_box(v: tuple[int, int, int, int]) -> tuple[float, float, float, float]:
    return float(v[0]), float(v[1]), float(v[0] + v[2]), float(v[1] + v[3])


def build(src: Path, out_digits: Path, out_counter: Path) -> None:
    stats = {"source": "UFPR-AMR (Laroca et al. 2019), academic non-commercial", "splits": {}, "digits_annotated": 0, "skipped": 0}
    for split, folder in SPLIT_DIRS.items():
        dirs = [d for d in src.iterdir() if d.is_dir() and d.name.lower().startswith(folder)]
        images = sorted(p for d in dirs for p in d.rglob("*") if p.suffix.lower() in IMAGE_EXTENSIONS)
        used = 0
        for image_path in images:
            note = image_path.with_suffix(".txt")
            if not note.exists():
                stats["skipped"] += 1
                continue
            ann = parse_annotation(note)
            image = ImageOps.exif_transpose(Image.open(image_path)).convert("RGB")
            cx1, cy1, cx2, cy2 = xywh_to_box(ann["counter"])
            place(out_counter, split, image_path.name, image_path, [yolo_line(0, (cx1, cy1, cx2, cy2), *image.size)])

            crop = image.crop((int(cx1), int(cy1), int(cx2), int(cy2)))
            lines = []
            for char, d in zip(ann["reading"], ann["digits"]):
                x1, y1, x2, y2 = xywh_to_box(d)
                lines.append(yolo_line(int(char), (x1 - cx1, y1 - cy1, x2 - cx1, y2 - cy1), *crop.size))
            buffer = io.BytesIO()
            crop.save(buffer, "JPEG", quality=95)
            place(out_digits, split, image_path.stem + ".jpg", buffer.getvalue(), lines)
            stats["digits_annotated"] += len(lines)
            used += 1
        stats["splits"][split] = used
    write_dataset_files(out_digits, CLASS_NAMES, stats)
    write_dataset_files(out_counter, ["counter"], {**stats, "note": "ảnh nguyên khung + box ô số"})


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--src", type=Path, required=True)
    parser.add_argument("--out-digits", type=Path, required=True)
    parser.add_argument("--out-counter", type=Path, required=True)
    args = parser.parse_args()
    build(args.src, args.out_digits, args.out_counter)
