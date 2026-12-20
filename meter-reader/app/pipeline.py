"""Pipeline hai tầng: ảnh đồng hồ -> vùng ô số (tầng 1) -> từng chữ số (tầng 2) -> chuỗi số.

Service chỉ đọc và báo các lỗi hình học (không thấy ô số, nhiều ô số, chữ số lệch hàng / chồng nhau).
Luật nghiệp vụ (số chữ số khai báo, ngưỡng tin cậy theo đồng hồ) nằm bên Laravel.
"""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Protocol

import numpy as np
from PIL import Image

from .yolo import Detection, decode, iou, letterbox, load_image, nms

COUNTER_MIN_CONFIDENCE = 0.5
COUNTER_NMS_IOU = 0.5
# Cắt rộng ra một chút để không mất chữ số sát mép vùng ô số.
COUNTER_CROP_PADDING = 0.05
# Lấy cả chữ số điểm thấp để Laravel tự quyết ngưỡng từ chối; box ít tin cậy vẫn làm sai số chữ số nên bị chặn ở đó.
DIGIT_MIN_CONFIDENCE = 0.25
DIGIT_NMS_IOU = 0.45
# Độ lệch chuẩn tâm y của các chữ số, tính theo chiều cao chữ số trung vị. Giá trị khởi điểm, chỉnh theo tập đánh giá.
MAX_ROW_DEVIATION = 0.25
# Hai chữ số liền kề chồng nhau quá ngưỡng này là chụp chéo hoặc bánh xe đang quay.
MAX_NEIGHBOUR_IOU = 0.3

NO_COUNTER = "no_counter"
MULTIPLE_COUNTERS = "multiple_counters"
NO_DIGITS = "no_digits"
MISALIGNED_DIGITS = "misaligned_digits"
OVERLAPPING_DIGITS = "overlapping_digits"


class Session(Protocol):
    """Phần của onnxruntime.InferenceSession mà pipeline dùng, để test thay bằng bản giả."""

    def run(self, output_names: Any, input_feed: dict[str, np.ndarray]) -> list[np.ndarray]: ...


@dataclass
class Model:
    session: Session
    input_name: str
    size: int


class MeterReader:
    def __init__(self, counter: Model, digits: Model) -> None:
        self.counter = counter
        self.digits = digits

    def read(self, data: bytes) -> dict[str, Any]:
        image = load_image(data)

        counters = self._detect(self.counter, image, COUNTER_MIN_CONFIDENCE, COUNTER_NMS_IOU, class_agnostic=True)
        if not counters:
            return self._reject(NO_COUNTER)
        if len(counters) > 1:
            return self._reject(MULTIPLE_COUNTERS, counters=counters)

        counter = counters[0]
        crop, (offset_x, offset_y) = self._crop(image, counter)
        digits = self._detect(self.digits, crop, DIGIT_MIN_CONFIDENCE, DIGIT_NMS_IOU, class_agnostic=True)
        digits.sort(key=lambda d: (d.box[0] + d.box[2]) / 2)

        reason = self._geometry_reject(digits)
        return {
            "reading": None if reason else "".join(str(d.class_id) for d in digits),
            "reject_reason": reason,
            "counter": self._box_json(counter),
            "digits": [
                {"digit": d.class_id, "confidence": round(d.confidence, 4), "box": self._rounded(d.box, offset_x, offset_y)}
                for d in digits
            ],
        }

    @staticmethod
    def _detect(model: Model, image: Image.Image, conf: float, iou_threshold: float, class_agnostic: bool) -> list[Detection]:
        tensor, lb = letterbox(image, model.size)
        output = model.session.run(None, {model.input_name: tensor})[0]
        return nms(decode(output, lb, image.size, conf), iou_threshold, class_agnostic)

    @staticmethod
    def _crop(image: Image.Image, counter: Detection) -> tuple[Image.Image, tuple[int, int]]:
        x1, y1, x2, y2 = counter.box
        pad_x, pad_y = (x2 - x1) * COUNTER_CROP_PADDING, (y2 - y1) * COUNTER_CROP_PADDING
        left, top = max(0, int(x1 - pad_x)), max(0, int(y1 - pad_y))
        right, bottom = min(image.width, int(x2 + pad_x) + 1), min(image.height, int(y2 + pad_y) + 1)
        return image.crop((left, top, right, bottom)), (left, top)

    @staticmethod
    def _geometry_reject(digits: list[Detection]) -> str | None:
        if not digits:
            return NO_DIGITS
        heights = [d.box[3] - d.box[1] for d in digits]
        centers_y = [(d.box[1] + d.box[3]) / 2 for d in digits]
        if len(digits) > 1 and float(np.std(centers_y)) > MAX_ROW_DEVIATION * float(np.median(heights)):
            return MISALIGNED_DIGITS
        for left, right in zip(digits, digits[1:]):
            if iou(left.box, right.box) > MAX_NEIGHBOUR_IOU:
                return OVERLAPPING_DIGITS
        return None

    @staticmethod
    def _rounded(box: tuple[float, float, float, float], offset_x: int = 0, offset_y: int = 0) -> list[float]:
        return [round(box[0] + offset_x, 1), round(box[1] + offset_y, 1), round(box[2] + offset_x, 1), round(box[3] + offset_y, 1)]

    def _box_json(self, det: Detection) -> dict[str, Any]:
        return {"confidence": round(det.confidence, 4), "box": self._rounded(det.box)}

    def _reject(self, reason: str, counters: list[Detection] | None = None) -> dict[str, Any]:
        return {
            "reading": None,
            "reject_reason": reason,
            "counter": self._box_json(counters[0]) if counters else None,
            "digits": [],
        }
