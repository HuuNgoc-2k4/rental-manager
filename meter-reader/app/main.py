"""FastAPI: POST /read-meter nhận ảnh, trả JSON. Không DB, không state."""

from __future__ import annotations

import os
from pathlib import Path

import onnxruntime as ort
from fastapi import FastAPI, File, HTTPException, UploadFile

from .pipeline import MeterReader, Model

MODEL_DIR = Path(os.environ.get("METER_MODEL_DIR", Path(__file__).resolve().parent.parent / "models"))
MAX_IMAGE_BYTES = 15 * 1024 * 1024
DEFAULT_INPUT_SIZE = 640

app = FastAPI(title="Meter reader")
_reader: MeterReader | None = None


def _load(path: Path) -> Model:
    session = ort.InferenceSession(str(path), providers=["CPUExecutionProvider"])
    meta = session.get_inputs()[0]
    height = meta.shape[2] if isinstance(meta.shape[2], int) else DEFAULT_INPUT_SIZE
    return Model(session, meta.name, height)


def get_reader() -> MeterReader | None:
    """Nạp lười hai model; thiếu file thì trả None để endpoint báo 503 thay vì sập."""
    global _reader
    counter, digits = MODEL_DIR / "counter.onnx", MODEL_DIR / "digits.onnx"
    if _reader is None and counter.is_file() and digits.is_file():
        _reader = MeterReader(_load(counter), _load(digits))
    return _reader


@app.get("/health")
def health() -> dict:
    return {"ready": get_reader() is not None}


@app.post("/read-meter")
def read_meter(image: UploadFile = File(...)) -> dict:
    reader = get_reader()
    if reader is None:
        raise HTTPException(status_code=503, detail="model_not_ready")

    data = image.file.read(MAX_IMAGE_BYTES + 1)
    if len(data) > MAX_IMAGE_BYTES:
        raise HTTPException(status_code=413, detail="image_too_large")

    try:
        return reader.read(data)
    except OSError:  # Pillow không giải mã được file
        raise HTTPException(status_code=422, detail="invalid_image")
