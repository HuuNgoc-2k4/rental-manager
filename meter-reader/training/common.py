"""Phần dùng chung của các script chuẩn bị dữ liệu: ghi nhãn YOLO, chia tập, ghi thống kê cho báo cáo."""

from __future__ import annotations

import json
import random
import shutil
from pathlib import Path

SPLIT_RATIOS = {"train": 0.8, "val": 0.1, "test": 0.1}
IMAGE_EXTENSIONS = {".jpg", ".jpeg", ".png", ".webp", ".bmp"}


def yolo_line(class_id: int, box: tuple[float, float, float, float], width: int, height: int) -> str:
    """Box x1,y1,x2,y2 theo pixel -> dòng nhãn YOLO chuẩn hoá."""
    x1, y1, x2, y2 = box
    return f"{class_id} {(x1 + x2) / 2 / width:.6f} {(y1 + y2) / 2 / height:.6f} {(x2 - x1) / width:.6f} {(y2 - y1) / height:.6f}"


def random_split(items: list, seed: int) -> dict[str, list]:
    items = sorted(items)
    random.Random(seed).shuffle(items)
    n_train, n_val = round(len(items) * SPLIT_RATIOS["train"]), round(len(items) * SPLIT_RATIOS["val"])
    return {"train": items[:n_train], "val": items[n_train:n_train + n_val], "test": items[n_train + n_val:]}


def place(out: Path, split: str, name: str, image: Path | bytes, label_lines: list[str]) -> None:
    (out / "images" / split).mkdir(parents=True, exist_ok=True)
    (out / "labels" / split).mkdir(parents=True, exist_ok=True)
    target = out / "images" / split / name
    if isinstance(image, bytes):
        target.write_bytes(image)
    else:
        shutil.copy2(image, target)
    (out / "labels" / split / (Path(name).stem + ".txt")).write_text("\n".join(label_lines) + "\n")


def write_dataset_files(out: Path, class_names: list[str], stats: dict) -> None:
    """data.yaml cho ultralytics (không ghi `path:` để ultralytics lấy thư mục chứa file, chép sang máy khác vẫn chạy) và stats.json (số liệu thật để chép vào báo cáo)."""
    names = "\n".join(f"  {i}: {n}" for i, n in enumerate(class_names))
    (out / "data.yaml").write_text(f"train: images/train\nval: images/val\ntest: images/test\nnames:\n{names}\n")
    (out / "stats.json").write_text(json.dumps(stats, indent=2, ensure_ascii=False))
    print(json.dumps(stats, indent=2, ensure_ascii=False))
