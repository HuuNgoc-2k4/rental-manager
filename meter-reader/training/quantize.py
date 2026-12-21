"""Lượng tử hoá int8 model ONNX đã train để file nhỏ ~4 lần, đỡ RAM cho VPS nhỏ và đỡ dung lượng tải về điện thoại.

Static (QDQ, hiệu chỉnh bằng ảnh thật của tập train, tiền xử lý y hệt service) cho kết quả sát fp32 hơn dynamic.
Đầu dò cuối của YOLO (model.22: giải mã box + điểm lớp) giữ fp32 vì lượng tử hoá ở đó làm lệch box và điểm tin cậy.

  python -m training.quantize counter --src models/counter.onnx --calib data/counter-rf-automatic/images/train --out models/counter.int8.onnx
  python -m training.quantize digits  --src models/digits.onnx  --calib data/digits-synthetic/images/train   --out models/digits.int8.onnx

Cần `pip install onnx` (chỉ lúc lượng tử hoá, service chạy thật không cần). Đo lại độ chính xác trước khi thay model.
"""

from __future__ import annotations

import argparse
import random
import sys
import tempfile
from pathlib import Path

import onnx
import onnxruntime as ort
from onnx import version_converter
from onnxruntime.quantization import CalibrationDataReader, QuantFormat, QuantType, quantize_static
from onnxruntime.quantization.shape_inference import quant_pre_process

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from app.yolo import letterbox, load_image  # noqa: E402  cùng tiền xử lý với service

CALIBRATION_IMAGES = 200
IMAGE_SUFFIXES = {".jpg", ".jpeg", ".png", ".webp"}
HEAD_PREFIX = "/model.22/"
PER_CHANNEL_MIN_OPSET = 13


class ImageReader(CalibrationDataReader):
    """Đưa từng ảnh hiệu chỉnh qua letterbox giống service."""

    def __init__(self, paths: list[Path], input_name: str, size: int) -> None:
        self.items = iter(paths)
        self.input_name = input_name
        self.size = size

    def get_next(self) -> dict | None:
        path = next(self.items, None)
        if path is None:
            return None
        tensor, _ = letterbox(load_image(path.read_bytes()), self.size)
        return {self.input_name: tensor}


def calibration_paths(folder: Path, count: int, seed: int = 0) -> list[Path]:
    paths = sorted(p for p in folder.iterdir() if p.suffix.lower() in IMAGE_SUFFIXES)
    if not paths:
        raise SystemExit(f"Không có ảnh hiệu chỉnh trong {folder}")
    random.Random(seed).shuffle(paths)
    return paths[:count]


def head_nodes(model: onnx.ModelProto) -> list[str]:
    return [node.name for node in model.graph.node if node.name.startswith(HEAD_PREFIX)]


def quantize(src: Path, calib: Path, out: Path, count: int = CALIBRATION_IMAGES) -> dict:
    session = ort.InferenceSession(str(src), providers=["CPUExecutionProvider"])
    meta = session.get_inputs()[0]

    with tempfile.TemporaryDirectory() as tmp:
        prepared = Path(tmp) / "prepared.onnx"
        quant_pre_process(str(src), str(prepared), skip_symbolic_shape=True)  # input cố định 1x3xNxN nên không cần sympy
        model = onnx.load(str(prepared))
        if model.opset_import[0].version < PER_CHANNEL_MIN_OPSET:
            # train.py xuất opset 12, mà DequantizeLinear theo từng kênh (thuộc tính axis) cần opset 13
            model = version_converter.convert_version(model, PER_CHANNEL_MIN_OPSET)
            onnx.save(model, str(prepared))
        excluded = head_nodes(model)
        quantize_static(
            str(prepared), str(out),
            ImageReader(calibration_paths(calib, count), meta.name, meta.shape[2]),
            quant_format=QuantFormat.QDQ, per_channel=True,
            activation_type=QuantType.QUInt8, weight_type=QuantType.QInt8,
            nodes_to_exclude=excluded
        )
    return {"src_mb": round(src.stat().st_size / 1e6, 1), "out_mb": round(out.stat().st_size / 1e6, 1), "fp32_head_nodes": len(excluded)}


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("stage", choices=["counter", "digits"])
    parser.add_argument("--src", type=Path, required=True)
    parser.add_argument("--calib", type=Path, required=True, help="Thư mục ảnh train dùng hiệu chỉnh (không dùng ảnh test)")
    parser.add_argument("--out", type=Path, required=True)
    parser.add_argument("--count", type=int, default=CALIBRATION_IMAGES)
    args = parser.parse_args()
    print(args.stage, quantize(args.src, args.calib, args.out, args.count))


if __name__ == "__main__":
    main()
