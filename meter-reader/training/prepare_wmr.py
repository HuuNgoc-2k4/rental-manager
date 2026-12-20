"""Bộ WMR (Dryad, CC0) -> dữ liệu YOLO cho tầng 1 (khoanh vùng ô số).

WMR chỉ có mặt nạ vùng số và giá trị đọc, KHÔNG có box từng chữ số, nên bộ này không dùng cho tầng 2.
Dryad chặn tải bằng script, hãy tải file zip bằng trình duyệt rồi giải nén:
  python -m training.prepare_wmr inspect Word-Wheel_Water_Meter_Dataset.zip
  python -m training.prepare_wmr build --images DIR_ANH --masks DIR_MASK --out data/counter-wmr --limit 5000
"""

from __future__ import annotations

import argparse
import collections
import random
import zipfile
from pathlib import Path

import numpy as np
from PIL import Image

from .common import IMAGE_EXTENSIONS, place, random_split, write_dataset_files, yolo_line

MIN_MASK_PIXELS = 20  # mask nhỏ hơn thế coi là nhiễu, bỏ ảnh


def inspect(zip_path: Path) -> None:
    """In cấu trúc file zip để biết thư mục ảnh và mặt nạ nằm đâu trước khi chạy build."""
    groups: dict[tuple[str, str], list[str]] = collections.defaultdict(list)
    with zipfile.ZipFile(zip_path) as z:
        for name in z.namelist():
            if not name.endswith("/"):
                groups[(str(Path(name).parent), Path(name).suffix.lower())].append(name)
    for (folder, ext), names in sorted(groups.items()):
        print(f"{len(names):>7}  {folder or '.'}  [{ext or 'no ext'}]  vd: {Path(names[0]).name}")


def mask_box(path: Path) -> tuple[float, float, float, float] | None:
    mask = np.asarray(Image.open(path))
    if mask.ndim == 3:
        mask = mask.max(axis=2)
    ys, xs = np.nonzero(mask)
    if len(xs) < MIN_MASK_PIXELS:
        return None
    return float(xs.min()), float(ys.min()), float(xs.max() + 1), float(ys.max() + 1)


def build(images: Path, masks: Path, out: Path, limit: int | None, seed: int) -> None:
    image_by_stem = {p.stem: p for p in images.rglob("*") if p.suffix.lower() in IMAGE_EXTENSIONS}
    mask_by_stem = {p.stem: p for p in masks.rglob("*.png")}
    stems = sorted(image_by_stem.keys() & mask_by_stem.keys())
    stats = {
        "source": "WMR, doi:10.5061/dryad.7d7wm3860 (CC0)",
        "images_found": len(image_by_stem), "masks_found": len(mask_by_stem), "paired": len(stems),
        "unpaired_images": len(image_by_stem) - len(stems), "empty_masks": 0, "limit": limit, "seed": seed,
    }

    labelled = []
    for stem in stems:
        box = mask_box(mask_by_stem[stem])
        if box is None:
            stats["empty_masks"] += 1
        else:
            labelled.append((stem, box))
    if limit and len(labelled) > limit:
        labelled = random.Random(seed).sample(labelled, limit)

    stats["used"] = len(labelled)
    stats["splits"] = {}
    for split, items in random_split(labelled, seed).items():
        for stem, box in items:
            path = image_by_stem[stem]
            width, height = Image.open(path).size
            place(out, split, path.name, path, [yolo_line(0, box, width, height)])
        stats["splits"][split] = len(items)
    write_dataset_files(out, ["counter"], stats)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(dest="command", required=True)
    sub.add_parser("inspect").add_argument("zip", type=Path)
    b = sub.add_parser("build")
    b.add_argument("--images", type=Path, required=True)
    b.add_argument("--masks", type=Path, required=True)
    b.add_argument("--out", type=Path, required=True)
    b.add_argument("--limit", type=int, help="Chỉ lấy tối đa N ảnh (ngẫu nhiên, cố định theo seed)")
    b.add_argument("--seed", type=int, default=0)
    args = parser.parse_args()
    inspect(args.zip) if args.command == "inspect" else build(args.images, args.masks, args.out, args.limit, args.seed)
