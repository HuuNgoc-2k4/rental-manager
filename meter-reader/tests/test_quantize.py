import importlib.util
import tempfile
import unittest
from pathlib import Path

from PIL import Image


@unittest.skipUnless(importlib.util.find_spec("onnx"), "cần pip install onnx (chỉ dùng lúc lượng tử hoá)")
class QuantizeTest(unittest.TestCase):
    def test_calibration_uses_only_images_and_is_reproducible(self):
        from training.quantize import calibration_paths

        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            for i in range(5):
                Image.new("RGB", (8, 8)).save(folder / f"{i}.jpg")
            (folder / "labels.txt").write_text("x")

            picked = calibration_paths(folder, 3)
            self.assertEqual(3, len(picked))
            self.assertTrue(all(p.suffix == ".jpg" for p in picked))
            self.assertEqual(picked, calibration_paths(folder, 3))

    def test_empty_calibration_folder_stops_instead_of_quantizing_blind(self):
        from training.quantize import calibration_paths

        with tempfile.TemporaryDirectory() as tmp, self.assertRaises(SystemExit):
            calibration_paths(Path(tmp), 3)

    def test_only_the_detect_head_stays_float(self):
        import onnx
        from onnx import helper

        from training.quantize import head_nodes

        nodes = [helper.make_node("Relu", ["x"], ["a"], name="/model.0/conv/Relu"), helper.make_node("Relu", ["a"], ["y"], name="/model.22/dfl/Relu")]
        graph = helper.make_graph(nodes, "g", [helper.make_tensor_value_info("x", onnx.TensorProto.FLOAT, [1])], [helper.make_tensor_value_info("y", onnx.TensorProto.FLOAT, [1])])
        self.assertEqual(["/model.22/dfl/Relu"], head_nodes(helper.make_model(graph)))


if __name__ == "__main__":
    unittest.main()
