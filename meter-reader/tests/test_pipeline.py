"""Chạy: cd meter-reader && python3 -m unittest discover -s tests -t ."""

import io
import tempfile
import unittest
from pathlib import Path

import numpy as np
from fastapi.testclient import TestClient
from PIL import Image

from app import main
from app.pipeline import MISALIGNED_DIGITS, MULTIPLE_COUNTERS, NO_COUNTER, NO_DIGITS, OVERLAPPING_DIGITS, MeterReader, Model
from app.yolo import Detection, letterbox

IMAGE_SIZE = (640, 640)  # letterbox 640 là scale 1, không đệm
COUNTER_BOX = (100.0, 200.0, 500.0, 300.0)
DIGIT_MODEL_SIZE = 320


class StubSession:
    """Giả onnxruntime: trả sẵn một đầu ra YOLO (1, 4+nc, N) dựng từ danh sách (box x1y1x2y2 trong ảnh đưa vào model, lớp, điểm)."""

    def __init__(self, items, image_size, model_size, num_classes):
        lb = letterbox(Image.new("RGB", image_size), model_size)[1]
        out = np.zeros((1, 4 + num_classes, len(items)), dtype=np.float32)
        for i, ((x1, y1, x2, y2), cls, conf) in enumerate(items):
            out[0, :4, i] = [
                (x1 + x2) / 2 * lb.scale + lb.pad_x, (y1 + y2) / 2 * lb.scale + lb.pad_y,
                (x2 - x1) * lb.scale, (y2 - y1) * lb.scale,
            ]
            out[0, 4 + cls, i] = conf
        self.out = out

    def run(self, names, feed):
        return [self.out]


def png_bytes():
    buf = io.BytesIO()
    Image.new("RGB", IMAGE_SIZE, (200, 200, 200)).save(buf, "PNG")
    return buf.getvalue()


def crop_size():
    crop, _ = MeterReader._crop(Image.new("RGB", IMAGE_SIZE), Detection(COUNTER_BOX, 0.9, 0))
    return crop.size


def reader(counters, digits):
    counter_model = Model(StubSession(counters, IMAGE_SIZE, 640, 1), "images", 640)
    digit_model = Model(StubSession(digits, crop_size(), DIGIT_MODEL_SIZE, 10), "images", DIGIT_MODEL_SIZE)
    return MeterReader(counter_model, digit_model)


def row(values, confidence=0.9, top=20.0, step=60.0, width=40.0, height=60.0):
    return [((10 + i * step, top, 10 + i * step + width, top + height), v, confidence) for i, v in enumerate(values)]


ONE_COUNTER = [(COUNTER_BOX, 0, 0.9)]


class PipelineTest(unittest.TestCase):
    def test_reads_digits_left_to_right_even_when_detected_out_of_order(self):
        items = row([0, 1, 2, 3, 4])
        items.reverse()
        result = reader(ONE_COUNTER, items).read(png_bytes())

        self.assertIsNone(result["reject_reason"])
        self.assertEqual("01234", result["reading"])
        self.assertEqual([0, 1, 2, 3, 4], [d["digit"] for d in result["digits"]])
        self.assertAlmostEqual(0.9, result["digits"][0]["confidence"])
        # Box chữ số trả về theo toạ độ ảnh gốc (đã cộng lại offset vùng cắt)
        self.assertGreaterEqual(result["digits"][0]["box"][0], COUNTER_BOX[0] - 25)

    def test_duplicate_boxes_on_one_digit_are_merged(self):
        items = row([7, 8]) + [((11.0, 20.0, 51.0, 80.0), 1, 0.4)]
        self.assertEqual("78", reader(ONE_COUNTER, items).read(png_bytes())["reading"])

    def test_rejects_when_no_counter(self):
        result = reader([], row([1, 2, 3])).read(png_bytes())
        self.assertEqual(NO_COUNTER, result["reject_reason"])
        self.assertIsNone(result["reading"])

    def test_rejects_when_several_counters(self):
        two = [(COUNTER_BOX, 0, 0.9), ((100.0, 400.0, 500.0, 500.0), 0, 0.8)]
        self.assertEqual(MULTIPLE_COUNTERS, reader(two, row([1, 2, 3])).read(png_bytes())["reject_reason"])

    def test_rejects_when_no_digit_found(self):
        self.assertEqual(NO_DIGITS, reader(ONE_COUNTER, []).read(png_bytes())["reject_reason"])

    def test_rejects_misaligned_digits(self):
        items = row([1, 2, 3, 4, 5])
        items[2] = ((items[2][0][0], 70.0, items[2][0][2], 130.0), 3, 0.9)  # một số tụt hẳn xuống dưới
        self.assertEqual(MISALIGNED_DIGITS, reader(ONE_COUNTER, items).read(png_bytes())["reject_reason"])

    def test_rejects_overlapping_neighbours(self):
        items = row([1, 2, 3], step=18.0)  # rộng 40 mà bước 18: chồng lấn nặng nhưng chưa bị NMS loại
        self.assertEqual(OVERLAPPING_DIGITS, reader(ONE_COUNTER, items).read(png_bytes())["reject_reason"])


class ApiTest(unittest.TestCase):
    def test_returns_503_when_models_are_missing(self):
        with tempfile.TemporaryDirectory() as empty:
            main.MODEL_DIR, main._reader = Path(empty), None
            client = TestClient(main.app)
            self.assertEqual({"ready": False}, client.get("/health").json())
            response = client.post("/read-meter", files={"image": ("a.png", png_bytes(), "image/png")})
        self.assertEqual(503, response.status_code)
        self.assertEqual("model_not_ready", response.json()["detail"])

    def test_returns_422_for_a_file_that_is_not_an_image(self):
        main._reader = reader(ONE_COUNTER, row([1, 2, 3]))
        try:
            response = TestClient(main.app).post("/read-meter", files={"image": ("a.png", b"not an image", "image/png")})
        finally:
            main._reader = None
        self.assertEqual(422, response.status_code)

    def test_returns_the_reading_as_json(self):
        main._reader = reader(ONE_COUNTER, row([4, 2]))
        try:
            response = TestClient(main.app).post("/read-meter", files={"image": ("a.png", png_bytes(), "image/png")})
        finally:
            main._reader = None
        self.assertEqual(200, response.status_code)
        self.assertEqual("42", response.json()["reading"])


if __name__ == "__main__":
    unittest.main()
