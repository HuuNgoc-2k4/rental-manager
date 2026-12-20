"""Meter Digit Image Dataset (Zenodo 24287729, CC BY 4.0) -> hàng chữ số GIẢ LẬP cho tầng 2.

Bộ này chỉ có ảnh từng chữ số (thư mục 0-9), không có ảnh cả ô số. Script ghép ngẫu nhiên N ảnh thành một hàng
như ô số của đồng hồ bánh xe và gán box theo từng ô ghép, nên box là ô cắt chứ không bó sát nét chữ.
Chia train/val/test theo LẦN QUAY của ảnh gốc trước khi ghép (ảnh cùng lần quay gần như giống hệt nhau nên chia từng ảnh sẽ rò rỉ).
Dùng để khởi động tầng 2 khi chưa có UFPR-AMR, rồi tinh chỉnh tiếp bằng ảnh thật. Số liệu đo trên tập ghép
không phản ánh ảnh thật, báo cáo phải nói rõ.

  python -m training.prepare_digits_zenodo --src data/raw/digits-zenodo/digitsDataset --out data/digits-synthetic
"""

from __future__ import annotations

import argparse
import io
import random
from pathlib import Path

import numpy as np
from PIL import Image, ImageFilter

from .common import IMAGE_EXTENSIONS, place, write_dataset_files, yolo_line

ROWS_PER_SPLIT = {"train": 4000, "val": 500, "test": 500}
VAL_SESSIONS = {"5"}  # lần quay giữ lại làm val
TEST_SESSIONS = {"6"}  # lần quay giữ lại làm test, khác hẳn các lần còn lại (tương quan ảnh gần nhất 0,69-0,92 so với 0,98)
MAX_GAP = 6  # khe giữa hai ô, pixel
MAX_Y_JITTER = 4
PAD = 8  # viền quanh hàng số, giống phần vỏ đồng hồ quanh ô số
JPEG_QUALITY = 92


def load_crops(src: Path) -> dict[int, list[Path]]:
    return {d: sorted(p for p in (src / str(d)).iterdir() if p.suffix.lower() in IMAGE_EXTENSIONS) for d in range(10)}


def split_by_session(paths: list[Path], val_sessions: set[str], test_sessions: set[str]) -> dict[str, list[Path]]:
    """Mỗi lần quay (số giữa trong tên file) về đúng một tập. Ảnh trong một lần quay gần như giống hệt nhau, chia từng
    ảnh hoặc từng khối ảnh liền nhau vẫn rò rỉ: ảnh test có bản sao gần giống (tương quan 0,99) ở train."""
    result: dict[str, list[Path]] = {"train": [], "val": [], "test": []}
    for path in paths:
        session = path.stem.split("_")[1]
        result["test" if session in test_sessions else "val" if session in val_sessions else "train"].append(path)
    return result


def compose_row(crops: dict[int, list[Path]], digits: int, rng: random.Random) -> tuple[bytes, list[str]]:
    available = [d for d in crops if crops[d]]  # chữ số 0 chỉ có ở một lần quay nên vắng mặt ở val và test
    values = [rng.choice(available) for _ in range(digits)]
    cells = [Image.open(rng.choice(crops[v])).convert("L") for v in values]
    width = sum(c.width for c in cells) + MAX_GAP * (digits - 1) + 2 * PAD
    height = max(c.height for c in cells) + 2 * MAX_Y_JITTER + 2 * PAD
    background = int(np.median(np.asarray(cells[0])))
    canvas = Image.new("L", (width, height), background)

    x, boxes = PAD, []
    for value, cell in zip(values, cells):
        y = PAD + MAX_Y_JITTER + rng.randint(-MAX_Y_JITTER, MAX_Y_JITTER)
        canvas.paste(cell, (x, y))
        boxes.append((value, (float(x), float(y), float(x + cell.width), float(y + cell.height))))
        x += cell.width + rng.randint(0, MAX_GAP)

    if rng.random() < 0.3:
        canvas = canvas.filter(ImageFilter.GaussianBlur(rng.uniform(0.3, 1.2)))
    buffer = io.BytesIO()
    canvas.convert("RGB").save(buffer, "JPEG", quality=JPEG_QUALITY)
    return buffer.getvalue(), [yolo_line(v, b, width, height) for v, b in boxes]


def build(src: Path, out: Path, digits: int, seed: int, rows: dict[str, int], val_sessions: set[str] = VAL_SESSIONS, test_sessions: set[str] = TEST_SESSIONS) -> None:
    crops = load_crops(src)
    per_split = {d: split_by_session(paths, val_sessions, test_sessions) for d, paths in crops.items()}
    rng = random.Random(seed)
    stats = {
        "source": "Meter Digit Image Dataset, doi:10.5281/zenodo.24287729 (CC BY 4.0)",
        "kind": "synthetic rows composed from single-digit crops", "digits_per_row": digits, "seed": seed,
        "source_crops": sum(len(p) for p in crops.values()),
        "source_crops_per_class": {str(d): len(p) for d, p in crops.items()},
        "source_crops_per_split": {s: sum(len(per_split[d][s]) for d in per_split) for s in rows},
        "rows": rows, "val_sessions": sorted(val_sessions), "test_sessions": sorted(test_sessions),
        "classes_missing_in_split": {s: [d for d in per_split if not per_split[d][s]] for s in rows},
    }
    for split, count in rows.items():
        pool = {d: per_split[d][split] for d in per_split}
        for i in range(count):
            image, labels = compose_row(pool, digits, rng)
            place(out, split, f"{split}_{i:05d}.jpg", image, labels)
    write_dataset_files(out, [str(d) for d in range(10)], stats)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--src", type=Path, required=True)
    parser.add_argument("--out", type=Path, required=True)
    parser.add_argument("--digits", type=int, default=5)
    parser.add_argument("--seed", type=int, default=0)
    for split, default in ROWS_PER_SPLIT.items():
        parser.add_argument(f"--{split}-rows", type=int, default=default)
    a = parser.parse_args()
    build(a.src, a.out, a.digits, a.seed, {s: getattr(a, f"{s}_rows") for s in ROWS_PER_SPLIT})
