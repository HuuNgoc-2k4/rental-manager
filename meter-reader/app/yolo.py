"""Tiền xử lý ảnh, giải mã đầu ra YOLO ONNX và NMS bằng numpy thuần (không cần torch / ultralytics khi chạy)."""

from __future__ import annotations

import io
from dataclasses import dataclass

import numpy as np
from PIL import Image, ImageOps

PAD_COLOR = 114  # màu nền letterbox mặc định của ultralytics
Box = tuple[float, float, float, float]  # x1, y1, x2, y2 theo pixel ảnh gốc


@dataclass(frozen=True)
class Detection:
    box: Box
    confidence: float
    class_id: int


@dataclass(frozen=True)
class Letterbox:
    scale: float
    pad_x: float
    pad_y: float


def load_image(data: bytes) -> Image.Image:
    """Mở ảnh, xoay theo EXIF (ảnh chụp dọc từ điện thoại) và ép về RGB."""
    image = Image.open(io.BytesIO(data))
    return ImageOps.exif_transpose(image).convert("RGB")


def letterbox(image: Image.Image, size: int) -> tuple[np.ndarray, Letterbox]:
    """Co ảnh vừa khung size x size giữ tỉ lệ, đệm màu xám. Trả tensor NCHW float32 [0,1]."""
    width, height = image.size
    scale = min(size / width, size / height)
    new_w, new_h = max(1, round(width * scale)), max(1, round(height * scale))
    canvas = Image.new("RGB", (size, size), (PAD_COLOR,) * 3)
    pad_x, pad_y = (size - new_w) / 2, (size - new_h) / 2
    canvas.paste(image.resize((new_w, new_h), Image.BILINEAR), (int(pad_x), int(pad_y)))
    tensor = np.asarray(canvas, dtype=np.float32).transpose(2, 0, 1)[None] / 255.0
    return np.ascontiguousarray(tensor), Letterbox(scale, int(pad_x), int(pad_y))


def iou(a: Box, b: Box) -> float:
    ix = max(0.0, min(a[2], b[2]) - max(a[0], b[0]))
    iy = max(0.0, min(a[3], b[3]) - max(a[1], b[1]))
    inter = ix * iy
    union = (a[2] - a[0]) * (a[3] - a[1]) + (b[2] - b[0]) * (b[3] - b[1]) - inter
    return inter / union if union > 0 else 0.0


def nms(detections: list[Detection], iou_threshold: float, class_agnostic: bool) -> list[Detection]:
    """Giữ box điểm cao nhất, loại box trùng. Chữ số dùng class_agnostic để một vị trí chỉ ra một số."""
    kept: list[Detection] = []
    for det in sorted(detections, key=lambda d: d.confidence, reverse=True):
        clash = any(
            (class_agnostic or k.class_id == det.class_id) and iou(k.box, det.box) > iou_threshold
            for k in kept
        )
        if not clash:
            kept.append(det)
    return kept


def decode(output: np.ndarray, lb: Letterbox, image_size: tuple[int, int], conf_threshold: float) -> list[Detection]:
    """Đầu ra detect của YOLOv8/YOLO11 xuất ONNX: (1, 4+nc, N) với box xywh theo pixel ảnh đã letterbox.

    Trả box về toạ độ ảnh gốc, đã kẹp vào biên ảnh. Chưa NMS.
    """
    preds = output[0]
    boxes, scores = preds[:4].T, preds[4:].T
    class_ids = scores.argmax(axis=1)
    confidences = scores[np.arange(len(scores)), class_ids]
    keep = confidences >= conf_threshold

    width, height = image_size
    result = []
    for (cx, cy, w, h), conf, cls in zip(boxes[keep], confidences[keep], class_ids[keep]):
        x1 = (cx - w / 2 - lb.pad_x) / lb.scale
        y1 = (cy - h / 2 - lb.pad_y) / lb.scale
        x2 = (cx + w / 2 - lb.pad_x) / lb.scale
        y2 = (cy + h / 2 - lb.pad_y) / lb.scale
        box = (max(0.0, float(x1)), max(0.0, float(y1)), min(float(width), float(x2)), min(float(height), float(y2)))
        if box[2] > box[0] and box[3] > box[1]:
            result.append(Detection(box, float(conf), int(cls)))
    return result
