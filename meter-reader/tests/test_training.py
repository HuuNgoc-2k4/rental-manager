import random
import tempfile
import unittest
from collections import Counter
from pathlib import Path

import numpy as np
from PIL import Image

from training.combine import drop_train_copies, group_splits, photo_of, trim_right, turn_left
from training.common import random_split, yolo_line
from training.evaluate import classify, summarize
from training.prepare_digits_real import LABELS, compose, drop_repeated_meters, load_labels
from training.prepare_digits_zenodo import build as build_digits, split_by_session
from training.prepare_roboflow import build as build_roboflow, label_boxes, zoom_crop
from training.prepare_ufpr import parse_annotation
from training.prepare_utility import integer_length
from training.prepare_water import apply_review, integer_count, label_quarter, rotate, spread, turn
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

    def test_synthetic_rows_keep_labels_aligned_and_split_by_recording_session(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            for d in range(10):  # chữ số 0 chỉ có ở lần quay 3, như bộ thật
                (root / "src" / str(d)).mkdir(parents=True)
                sessions = {"3": 10} if d == 0 else {"3": 8, "5": 1, "6": 1}
                for session, count in sessions.items():
                    for i in range(count):
                        Image.new("L", (80, 100), 100 + d * 10).save(root / "src" / str(d) / f"{d}_{session}_{i}.png")
            build_digits(root / "src", root / "out", 5, 0, {"train": 6, "val": 2, "test": 2})
            stats = __import__("json").loads((root / "out" / "stats.json").read_text())
            self.assertEqual(100, stats["source_crops"])
            self.assertEqual({"train": 82, "val": 9, "test": 9}, stats["source_crops_per_split"])
            self.assertEqual({"train": [], "val": [0], "test": [0]}, stats["classes_missing_in_split"])
            label = (root / "out" / "labels" / "train" / "train_00000.txt").read_text().split("\n")
            self.assertEqual(5, len([l for l in label if l]))
            image = Image.open(root / "out" / "images" / "train" / "train_00000.jpg")
            for line in filter(None, label):  # mỗi box nằm trong ảnh và có độ sáng ô khớp lớp (ô lớp d sáng 100+10d)
                cls, cx, cy, w, h = line.split()
                px = image.convert("L").getpixel((int(float(cx) * image.width), int(float(cy) * image.height)))
                self.assertAlmostEqual(100 + int(cls) * 10, px, delta=4)

    def test_each_recording_session_lands_in_exactly_one_split(self):
        paths = [Path(f"3_{session}_{frame}.png") for session in "1356" for frame in range(3)]
        result = split_by_session(paths, {"5"}, {"6"})
        self.assertEqual(sorted(p.stem for p in paths), sorted(p.stem for group in result.values() for p in group))
        self.assertEqual({"1", "3"}, {p.stem.split("_")[1] for p in result["train"]})
        self.assertEqual({"5"}, {p.stem.split("_")[1] for p in result["val"]})
        self.assertEqual({"6"}, {p.stem.split("_")[1] for p in result["test"]})

    def test_roboflow_export_keeps_one_counter_per_image_and_converts_polygons(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            (root / "data.yaml").write_text("nc: 2\nnames: ['kwh-rating', 'serial no.']\n")
            cases = {  # tên ảnh -> dòng nhãn
                "one": "0 0.5 0.5 0.2 0.1\n1 0.2 0.8 0.1 0.1\n",
                "polygon": "0 0.4 0.4 0.6 0.4 0.6 0.5 0.4 0.5\n",
                "two": "0 0.3 0.3 0.1 0.1\n0 0.7 0.7 0.1 0.1\n",
                "none": "1 0.2 0.8 0.1 0.1\n",
            }
            for split in ("train", "valid", "test"):
                (root / split / "images").mkdir(parents=True)
                (root / split / "labels").mkdir(parents=True)
            for name, label in cases.items():
                Image.new("RGB", (400, 200)).save(root / "train" / "images" / f"{name}.jpg")
                (root / "train" / "labels" / f"{name}.txt").write_text(label)
            build_roboflow(root, root / "out", "kwh-rating", "t", 1280)
            stats = __import__("json").loads((root / "out" / "stats.json").read_text())
            self.assertEqual({"train": 2, "val": 0, "test": 0}, stats["kept"])
            self.assertEqual((1, 1), (stats["dropped_no_counter"], stats["dropped_many_counters"]))
            self.assertEqual([(0, (0.4, 0.4, 0.6, 0.5))], label_boxes(root / "train" / "labels" / "polygon.txt"))
            kept = [(root / "out" / "labels" / "train" / f"t_train_{i:05d}.txt").read_text().split() for i in range(2)]
            self.assertEqual(["0", "0.500000", "0.500000", "0.200000", "0.100000"], kept[0])

    def test_zoom_crop_always_contains_the_whole_counter(self):
        rng = random.Random(0)
        for box in ((0, 0, 60, 20), (500, 300, 900, 400), (940, 700, 1000, 720)):
            for _ in range(200):
                left, top, right, bottom = zoom_crop(1000, 720, box, rng)
                self.assertTrue(0 <= left <= box[0] and 0 <= top <= box[1] and box[2] <= right <= 1000 and box[3] <= bottom <= 720)

    def test_digit_labels_are_complete_and_ordered(self):
        for row in load_labels(LABELS):
            self.assertEqual(len(row["reading"]), len(row["boxes"]), row["file"])
            lefts = [b[0] for b in row["boxes"]]
            self.assertEqual(lefts, sorted(lefts), row["file"])

    def test_a_meter_photographed_in_several_splits_stays_only_in_test(self):
        rows = [{"split": "train", "reading": "19523"}, {"split": "test", "reading": "19524"}, {"split": "train", "reading": "00429"}]
        self.assertEqual([r["reading"] for r in drop_repeated_meters(rows)], ["19524", "00429"])

    def test_drawn_tenths_wheel_is_background_and_does_not_cover_the_digits(self):
        photo = Image.fromarray(np.random.default_rng(0).integers(0, 255, (200, 600, 3), dtype=np.uint8))
        boxes = [(100.0 + 50 * i, 80.0, 130.0 + 50 * i, 120.0) for i in range(5)]
        plain, plain_boxes = compose(photo, boxes, random.Random(3), False)
        for seed in range(20):
            crop, placed = compose(photo, boxes, random.Random(seed), True)
            self.assertEqual(len(placed), 5)
            self.assertGreater(crop.width, placed[-1][2])
        self.assertAlmostEqual((plain_boxes[0][2] - plain_boxes[0][0]) / (plain_boxes[0][3] - plain_boxes[0][1]), 30 / 40, places=2)
        self.assertLessEqual(plain_boxes[-1][2], plain.width)

    def test_integer_part_follows_the_meter_line_and_red_wheels_give_the_direction(self):
        red = lambda pattern: [c == "R" for c in pattern]
        self.assertEqual((4, False), integer_count("US15", red("....RR")))
        self.assertEqual((4, True), integer_count("US15", red("RR....")))
        self.assertEqual((5, False), integer_count("TUIVICV", red(".....RRR")))
        self.assertIsNone(integer_count("US15", red("...RRR")))  # thiếu nhãn một bánh đen
        self.assertIsNone(integer_count("US15", red(".....")))  # không biết thiếu bánh nào
        self.assertEqual((5, False), integer_count("IMG", red(".....RR")))
        self.assertIsNone(integer_count("IMG", red("......")))

    def test_integer_length_trusts_the_value_in_the_file_name(self):
        self.assertEqual(5, integer_length("00095220", "95", [False] * 8))
        self.assertIsNone(integer_length("00095220", "96", [False] * 8))
        self.assertEqual(5, integer_length("00095220", None, [False] * 8))

    def test_rotated_labels_are_turned_back_onto_the_digits(self):
        pixels = np.full((200, 200), 128, dtype=np.uint8)
        boxes = [(0.2 + 0.15 * i, 0.1, 0.3 + 0.15 * i, 0.2) for i in range(4)]
        for x1, y1, x2, y2 in boxes:
            pixels[int(y1 * 200):int(y2 * 200), int(x1 * 200):int((x1 + x2) * 100)] = 255
        photo = Image.fromarray(pixels).convert("RGB")
        self.assertEqual(0, label_quarter(photo, boxes))
        self.assertEqual(3, label_quarter(photo, [turn(b, 1) for b in boxes]))

    def test_rotate_levels_a_vertical_row(self):
        photo = Image.new("RGB", (200, 400))
        _, placed = rotate(photo, [(90, 100 + 40 * i, 120, 120 + 40 * i) for i in range(3)], 90, 1.5)
        self.assertAlmostEqual(placed[0][1], placed[2][1], places=3)
        self.assertLess(placed[0][0], placed[2][0])

    def test_family_cap_takes_every_meter_before_a_second_photo_of_one(self):
        samples = [{"stem": f"{m}_{i}", "meter": m} for m in "abc" for i in range(5)]
        self.assertEqual({"a", "b", "c"}, {s["meter"] for s in spread(samples, 3)})

    def test_one_meter_moves_to_the_highest_priority_split(self):
        splits = {"a": "train", "b": "val", "c": "test", "d": "train"}
        self.assertEqual({"a": "test", "b": "test", "c": "test", "d": "train"}, group_splits(splits, [("a", "b"), ("b", "c")]))
        self.assertEqual("rfamr_train_00001", photo_of("rfamr_train_00001_zoom0"))
        self.assertEqual("rfamr_train_00001", photo_of("rfamr_train_00001_7"))
        self.assertEqual("rfamr_train_00001", photo_of("rfamr_train_00001"))

    def test_sideways_photo_and_its_box_turn_together(self):
        with tempfile.TemporaryDirectory() as tmp:
            src, out = Path(tmp) / "src", Path(tmp) / "out"
            (src / "images/train").mkdir(parents=True)
            (src / "labels/train").mkdir(parents=True)
            Image.new("RGB", (100, 200)).save(src / "images/train/a.jpg")
            (src / "labels/train/a.txt").write_text(yolo_line(0, (10, 20, 30, 120), 100, 200) + "\n")
            turn_left(src / "images/train/a.jpg", out, "train")
            self.assertEqual((200, 100), Image.open(out / "images/train/a.jpg").size)
            (_, box), = label_boxes(out / "labels/train/a.txt")
            for got, want in zip(box, (0.1, 0.7, 0.6, 0.9)):
                self.assertAlmostEqual(want, got, places=5)

    def test_trimmed_box_loses_only_its_right_edge_and_train_copies_of_test_are_removed(self):
        with tempfile.TemporaryDirectory() as tmp:
            src, out = Path(tmp) / "src", Path(tmp) / "out"
            (src / "images/test").mkdir(parents=True)
            (src / "labels/test").mkdir(parents=True)
            photo = Image.fromarray(np.random.default_rng(1).integers(0, 255, (64, 64, 3), dtype=np.uint8))
            photo.save(src / "images/test/a.jpg")
            (src / "labels/test/a.txt").write_text("0 0.5 0.5 0.6 0.2\n")
            trim_right(src / "images/test/a.jpg", out, "test")
            (_, (x1, _, x2, _)), = label_boxes(out / "labels/test/a.txt")
            self.assertAlmostEqual(0.2, x1, places=5)
            self.assertAlmostEqual(0.2 + 0.6 * 0.82, x2, places=5)
            self.assertEqual("0 0.5 0.5 0.6 0.2\n", (src / "labels/test/a.txt").read_text())
            trim_right(src / "images/test/a.jpg", out, "train")
            self.assertEqual(1, drop_train_copies(out))
            self.assertEqual([], list(out.glob("*/train/*")))

    def test_review_actions_can_be_combined(self):
        sample = {"stem": "s", "angle": 0, "boxes": [1, 2], "reading": "12"}
        (kept,) = apply_review([sample], {"s": "q1_flip_gas"}, Counter())
        self.assertEqual(("21", "train", 180), (kept["reading"], kept["split"], kept["angle"]))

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
