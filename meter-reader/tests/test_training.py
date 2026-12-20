import tempfile
import unittest
from pathlib import Path

import numpy as np
from PIL import Image

from training.common import random_split, yolo_line
from training.evaluate import classify, summarize
from training.prepare_digits_zenodo import build as build_digits
from training.prepare_meters_synthetic import apply_homography, build as build_meters, solve_homography
from training.prepare_ufpr import parse_annotation
from training.prepare_wmr import build, mask_box


def record(file, reading, confidences, reason=None):
    return {"file": file, "reading": reading, "reject_reason": reason,
            "digits": [{"digit": int(c), "confidence": p} for c, p in zip(reading or "", confidences)]}


class TrainingToolsTest(unittest.TestCase):
    def test_classify_applies_the_rejection_rules(self):
        self.assertEqual("accepted_correct", classify(record("a", "12345", [0.9] * 5), "12345", 0.6))
        self.assertEqual("accepted_wrong", classify(record("a", "12346", [0.9] * 5), "12345", 0.6))
        self.assertEqual("rejected", classify(record("a", "12345", [0.9, 0.9, 0.5, 0.9, 0.9]), "12345", 0.6))
        self.assertEqual("rejected", classify(record("a", "1234", [0.9] * 4), "12345", 0.6))
        self.assertEqual("rejected", classify(record("a", None, [], "no_counter"), "12345", 0.6))

    def test_summary_trades_rejections_for_fewer_errors(self):
        records = [record("ok", "11111", [0.95] * 5), record("bad", "22223", [0.7] * 5)]
        low, high = summarize(records, {"ok": "11111", "bad": "22222"}, [0.5, 0.9])
        self.assertEqual((0.5, 0.0), (low["error_rate_among_accepted"], low["reject_rate"]))
        self.assertEqual((0.0, 0.5, 1.0), (high["error_rate_among_accepted"], high["reject_rate"], high["sequence_accuracy"] * 2))

    def test_yolo_line_and_split_are_stable(self):
        self.assertEqual("3 0.500000 0.500000 0.500000 0.250000", yolo_line(3, (25, 37.5, 75, 62.5), 100, 100))
        self.assertEqual(random_split(list(range(10)), 1), random_split(list(range(10)), 1))
        self.assertEqual(10, sum(len(v) for v in random_split(list(range(10)), 1).values()))

    def test_wmr_builds_a_box_from_the_mask_and_counts_for_the_report(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            (root / "img").mkdir(), (root / "mask").mkdir()
            for i in range(10):
                Image.new("RGB", (100, 50)).save(root / "img" / f"{i}.png")
                mask = np.zeros((50, 100), dtype=np.uint8)
                mask[10:20, 30:70] = 1 if i else 0  # ảnh 0 mask rỗng
                Image.fromarray(mask).save(root / "mask" / f"{i}.png")
            self.assertEqual((30.0, 10.0, 70.0, 20.0), mask_box(root / "mask" / "1.png"))
            build(root / "img", root / "mask", root / "out", None, 0)
            stats = __import__("json").loads((root / "out" / "stats.json").read_text())
            self.assertEqual((10, 1, 9), (stats["paired"], stats["empty_masks"], stats["used"]))
            self.assertEqual(9, sum(stats["splits"].values()))

    def test_synthetic_rows_keep_labels_aligned_and_split_by_source_crop(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            for d in range(10):
                (root / "src" / str(d)).mkdir(parents=True)
                for i in range(10):
                    Image.new("L", (80, 100), 100 + d * 10).save(root / "src" / str(d) / f"{d}_1_{i}.png")
            build_digits(root / "src", root / "out", 5, 0, {"train": 6, "val": 2, "test": 2})
            stats = __import__("json").loads((root / "out" / "stats.json").read_text())
            self.assertEqual(100, stats["source_crops"])
            self.assertEqual({"train": 80, "val": 10, "test": 10}, stats["source_crops_per_split"])
            label = (root / "out" / "labels" / "train" / "train_00000.txt").read_text().split("\n")
            self.assertEqual(5, len([l for l in label if l]))
            image = Image.open(root / "out" / "images" / "train" / "train_00000.jpg")
            for line in filter(None, label):  # mỗi box nằm trong ảnh và có độ sáng ô khớp lớp (ô lớp d sáng 100+10d)
                cls, cx, cy, w, h = line.split()
                px = image.convert("L").getpixel((int(float(cx) * image.width), int(float(cy) * image.height)))
                self.assertAlmostEqual(100 + int(cls) * 10, px, delta=4)

    def test_homography_maps_the_corners_it_was_solved_for(self):
        src = [(0, 0), (640, 0), (640, 640), (0, 640)]
        dst = [(30, 10), (610, 40), (630, 600), (20, 650)]
        for got, want in zip(apply_homography(solve_homography(src, dst), src), dst):
            self.assertAlmostEqual(want[0], got[0], places=6)
            self.assertAlmostEqual(want[1], got[1], places=6)

    def test_whole_meter_images_keep_counter_and_digit_labels_consistent(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            for d in range(10):
                (root / "src" / str(d)).mkdir(parents=True)
                for i in range(10):
                    Image.new("L", (80, 100), 100 + d * 10).save(root / "src" / str(d) / f"{d}_1_{i}.png")
            build_meters(root / "src", root / "counter", root / "digits", 5, 0, {"train": 6, "val": 2, "test": 2})
            rows = (root / "counter" / "readings.csv").read_text().split("\n")[1:]
            rows = [r.split(",") for r in rows if r]
            self.assertEqual(10, len(rows))
            for split, name, reading in rows:
                stem = Path(name).stem
                counter = (root / "counter" / "labels" / split / f"{stem}.txt").read_text().split("\n")
                self.assertEqual(1, len([l for l in counter if l]))
                digits = [l.split() for l in (root / "digits" / "labels" / split / f"{stem}.txt").read_text().split("\n") if l]
                self.assertEqual(5, len(digits))
                self.assertEqual(reading, "".join(d[0] for d in sorted(digits, key=lambda d: float(d[1]))))
                for _, cx, cy, w, h in digits:  # box chữ số nằm trọn trong ảnh cắt
                    self.assertGreaterEqual(float(cx) - float(w) / 2, -1e-6)
                    self.assertLessEqual(float(cx) + float(w) / 2, 1 + 1e-6)

    def test_ufpr_parser_fails_loudly_on_an_unknown_format(self):
        with tempfile.TemporaryDirectory() as tmp:
            good, bad = Path(tmp) / "a.txt", Path(tmp) / "b.txt"
            good.write_text("camera: LG\nposition_counter: 10 20 300 80\nreading: 01\ndigit_1: 10 20 30 80\ndigit_2: 50 20 30 80\n")
            bad.write_text("something: else\n")
            self.assertEqual("01", parse_annotation(good)["reading"])
            with self.assertRaises(ValueError):
                parse_annotation(bad)


if __name__ == "__main__":
    unittest.main()
