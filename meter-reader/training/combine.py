"""Gộp các bộ đã chuẩn bị thành một bộ tầng 1 và một bộ tầng 2. Riêng công tơ điện Roboflow:

- roboflow_review.csv (cột file,action): `drop` bỏ ảnh có box ô số sai, `ccw` xoay ảnh chụp ngang 90 độ ngược kim đồng hồ, `trim` cắt bánh 1/10 khỏi box;
- bỏ ảnh train gần trùng ảnh val hoặc test (mọi bộ);
- gom ảnh cùng một công tơ (chụp gần trùng, hoặc trùng 4 chữ số đầu) về cùng một tập, ưu tiên test rồi val.

  python -m training.combine --electric data/counter-zoom --others data/counter-water data/counter-utility --out data/counter-all
  python -m training.combine --electric data/digits-real --others data/digits-water data/digits-utility --out data/digits-all \
      --photos data/counter-zoom
"""

from __future__ import annotations

import argparse
import csv
import os
import re
from collections import Counter
from pathlib import Path

import numpy as np
from PIL import Image

from .common import write_dataset_files, yolo_line
from .prepare_digits_real import LABELS
from .prepare_roboflow import label_boxes

REVIEW = Path(__file__).with_name("roboflow_review.csv")
SPLITS = ("test", "val", "train")  # thứ tự ưu tiên khi một công tơ nằm ở nhiều tập
TRIMMED_WIDTH = 0.82  # phần box còn lại sau khi bỏ bánh 1/10
SAME_SHOT = 0.95  # tương quan mặt công tơ; thấp hơn thì hai công tơ cùng kiểu cũng giống nhau
DERIVED = re.compile(r"(?<=_\d{5})(_zoom\d+|_\d)$")


def photo_of(stem: str) -> str:
    """Tên ảnh gốc của ảnh cắt gần (`_zoom0`) hoặc ảnh cắt chữ số (`_3`)."""
    return DERIVED.sub("", stem)


def face(path: Path) -> np.ndarray:
    """Vector mặt công tơ quanh ô số, để tìm ảnh chụp gần trùng."""
    image = Image.open(path)
    (_, (x, y, x2, y2)), = label_boxes(path.parents[2] / "labels" / path.parent.name / f"{path.stem}.txt")
    width, height = (x2 - x) * image.width, (y2 - y) * image.height
    cx, cy = (x + x2) / 2 * image.width, (y + y2) / 2 * image.height
    crop = image.convert("L").crop((int(cx - width * 1.5), int(cy - width), int(cx + width * 1.5), int(cy + width)))
    values = np.asarray(crop.resize((48, 32), Image.BILINEAR), dtype=np.float32).ravel()
    values -= values.mean()
    return values / max(1e-6, float(np.linalg.norm(values)))


def group_splits(splits: dict[str, str], pairs: list[tuple[str, str]]) -> dict[str, str]:
    """Tập mới của từng ảnh: cả nhóm (nối bằng pairs) theo tập ưu tiên cao nhất trong nhóm."""
    parent = {name: name for name in splits}

    def root(name: str) -> str:
        while parent[name] != name:
            parent[name] = parent[parent[name]]
            name = parent[name]
        return name

    for a, b in pairs:
        parent[root(a)] = root(b)
    best: dict[str, str] = {}
    for name, split in splits.items():
        key = root(name)
        if key not in best or SPLITS.index(split) < SPLITS.index(best[key]):
            best[key] = split
    return {name: best[root(name)] for name in splits}


def electric_splits(photos: Path, labels: Path) -> dict[str, str]:
    paths = sorted(p for p in photos.glob("images/*/*.jpg") if "_zoom" not in p.stem)
    splits = {p.stem: p.parent.name for p in paths}
    vectors = np.stack([face(p) for p in paths])
    similar = np.argwhere(np.triu(vectors @ vectors.T, 1) > SAME_SHOT)
    pairs = [(paths[i].stem, paths[j].stem) for i, j in similar]
    first: dict[str, str] = {}
    with labels.open(newline="") as f:
        for row in csv.DictReader(f):
            stem = Path(row["file"]).stem
            if stem in splits:
                pairs.append((stem, first.setdefault(row["reading"][:4], stem)))
    return group_splits(splits, pairs)


def link(source: Path, out: Path, split: str) -> None:
    """Ghép cứng ảnh và nhãn sang bộ gộp để không tốn thêm đĩa."""
    label = source.parents[2] / "labels" / source.parent.name / f"{source.stem}.txt"
    for kind, path in (("images", source), ("labels", label)):
        target = out / kind / split / path.name
        target.parent.mkdir(parents=True, exist_ok=True)
        if target.exists():
            raise FileExistsError(f"{target}: trùng tên, hoặc --out đã có dữ liệu cũ")
        os.link(path, target)


def turn_left(source: Path, out: Path, split: str) -> None:
    """Xoay ảnh và box 90 độ ngược kim đồng hồ."""
    for kind in ("images", "labels"):
        (out / kind / split).mkdir(parents=True, exist_ok=True)
    Image.open(source).convert("RGB").transpose(Image.ROTATE_90).save(out / "images" / split / source.name, quality=90)
    lines = []
    for class_id, (x1, y1, x2, y2) in label_boxes(source.parents[2] / "labels" / source.parent.name / f"{source.stem}.txt"):
        lines.append(yolo_line(class_id, (y1, 1 - x2, y2, 1 - x1), 1, 1))
    (out / "labels" / split / f"{source.stem}.txt").write_text("\n".join(lines) + "\n")


def trim_right(source: Path, out: Path, split: str) -> None:
    """Thu mép phải box lại, ghi file nhãn mới để không sửa nhãn gốc qua liên kết cứng."""
    for kind in ("images", "labels"):
        (out / kind / split).mkdir(parents=True, exist_ok=True)
    os.link(source, out / "images" / split / source.name)
    label = source.parents[2] / "labels" / source.parent.name / f"{source.stem}.txt"
    lines = [yolo_line(c, (x1, y1, x1 + (x2 - x1) * TRIMMED_WIDTH, y2), 1, 1) for c, (x1, y1, x2, y2) in label_boxes(label)]
    (out / "labels" / split / f"{source.stem}.txt").write_text("\n".join(lines) + "\n")


def thumbnail(path: Path) -> np.ndarray:
    values = np.asarray(Image.open(path).convert("L").resize((32, 32)), dtype=np.float32).ravel()
    values -= values.mean()
    return values / max(1e-6, float(np.linalg.norm(values)))


def drop_train_copies(out: Path) -> int:
    """Xoá khỏi train (chỉ trong bộ gộp) ảnh gần trùng ảnh val/test, kèm ảnh cắt gần và ảnh nhân bản của nó."""
    paths = [p for p in sorted(out.glob("images/*/*.jpg")) if not DERIVED.search(p.stem)]
    held = [thumbnail(p) for p in paths if p.parent.name != "train"]
    train = [p for p in paths if p.parent.name == "train"]
    if not held or not train:
        return 0
    similar = (np.stack([thumbnail(p) for p in train]) @ np.stack(held).T).max(axis=1) > SAME_SHOT
    copies = {photo_of(p.stem) for p, same in zip(train, similar) if same}
    removed = 0
    for path in list(out.glob("images/train/*.jpg")):
        if photo_of(path.stem) in copies:
            path.unlink()
            (out / "labels" / "train" / f"{path.stem}.txt").unlink()
            removed += 1
    return removed


def combine(electric: Path, others: list[Path], out: Path, photos: Path, labels: Path, review: Path) -> None:
    splits = electric_splits(photos, labels)
    actions: dict[str, str] = {}
    if review.exists():
        with review.open(newline="") as f:
            actions = {Path(row["file"]).stem: row["action"] for row in csv.DictReader(f)}
    stats: Counter = Counter()
    for path in sorted(electric.glob("images/*/*.jpg")):
        photo, old = photo_of(path.stem), path.parent.name
        action = actions.get(photo)
        if action == "drop" and photos == electric:  # box ô số sai không làm hỏng nhãn chữ số
            stats["electric_bad_box"] += 1
            continue
        new = splits.get(photo, old)
        # tập test chỉ giữ ảnh thật nguyên bản: ảnh cắt gần hay ảnh vẽ thêm của train thì bỏ
        if new != old and path.stem != photo:
            stats["electric_dropped_leak"] += 1
            continue
        stats["electric_moved"] += new != old
        if action == "ccw" and photos == electric:  # bộ chữ số đã cắt theo hàng ngang, không xoay
            turn_left(path, out, new)
        elif action == "trim" and photos == electric:
            trim_right(path, out, new)
        else:
            link(path, out, new)
        stats[new] += 1
    for other in others:
        for path in sorted(other.glob("images/*/*.jpg")):
            link(path, out, path.parent.name)
            stats[path.parent.name] += 1
    removed = drop_train_copies(out)
    stats["train"] -= removed
    stats["train_copies_of_val_test_removed"] = removed
    classes = ["counter"] if "counter" in out.name else [str(d) for d in range(10)]
    write_dataset_files(out, classes, {"sources": [electric.name, *(o.name for o in others)], **stats})


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--electric", type=Path, required=True)
    parser.add_argument("--others", type=Path, nargs="+", required=True)
    parser.add_argument("--out", type=Path, required=True)
    parser.add_argument("--photos", type=Path, help="bộ tầng 1 công tơ điện, dùng để gom nhóm; mặc định là --electric")
    parser.add_argument("--labels", type=Path, default=LABELS)
    parser.add_argument("--review", type=Path, default=REVIEW)
    a = parser.parse_args()
    combine(a.electric, a.others, a.out, a.photos or a.electric, a.labels, a.review)
