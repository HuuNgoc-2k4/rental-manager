"""Fine-tune YOLO từ trọng số pretrained, tự resume khi phiên Kaggle/Colab bị ngắt, rồi xuất ONNX vào models/.

  python -m training.train counter --data data/counter/data.yaml --imgsz 640
  python -m training.train digits  --data data/digits/data.yaml  --imgsz 320

Cần `pip install ultralytics` (AGPL-3.0, chỉ dùng lúc huấn luyện, service chạy thật không import nó).
"""

from __future__ import annotations

import argparse
import json
import shutil
from pathlib import Path

from ultralytics import YOLO

PRETRAINED = "yolov8n.pt"  # máy mạnh hơn: --model yolov8s.pt hoặc yolov8m.pt (service chỉ đọc .onnx nên đổi cỡ model không phải sửa service)
MODELS_DIR = Path(__file__).resolve().parent.parent / "models"


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("stage", choices=["counter", "digits"])
    parser.add_argument("--data", required=True)
    parser.add_argument("--imgsz", type=int, required=True)
    parser.add_argument("--epochs", type=int, default=100)
    parser.add_argument("--batch", type=int, default=16)
    parser.add_argument("--patience", type=int, default=30, help="Dừng khi chừng này vòng liên tiếp không cải thiện mAP trên val")
    parser.add_argument("--model", default=PRETRAINED)
    parser.add_argument("--project", default="runs", help="Trên Kaggle đặt /kaggle/working/runs để checkpoint không mất")
    args = parser.parse_args()

    run_dir = Path(args.project) / args.stage
    last = run_dir / "weights" / "last.pt"
    if last.exists():
        YOLO(str(last)).train(resume=True)
    else:
        # fliplr=0: lật ngang làm chữ số và vùng ô số bị soi gương, thứ không bao giờ có ở ảnh thật
        YOLO(args.model).train(data=args.data, epochs=args.epochs, imgsz=args.imgsz, batch=args.batch, patience=args.patience, fliplr=0.0,
                               project=args.project, name=args.stage, exist_ok=True, save_period=1)

    best = YOLO(str(run_dir / "weights" / "best.pt"))
    # Số liệu để chép vào báo cáo: đo trên tập test, không phải tập val đã dùng chọn checkpoint.
    metrics = best.val(data=args.data, split="test", imgsz=args.imgsz)
    summary = {"stage": args.stage, "imgsz": args.imgsz, "precision": float(metrics.box.mp), "recall": float(metrics.box.mr),
               "map50": float(metrics.box.map50), "map50_95": float(metrics.box.map)}
    (run_dir / "metrics.json").write_text(json.dumps(summary, indent=2))
    print(summary)

    exported = best.export(format="onnx", imgsz=args.imgsz, opset=12, simplify=True)
    MODELS_DIR.mkdir(exist_ok=True)
    shutil.copy2(exported, MODELS_DIR / f"{args.stage}.onnx")


if __name__ == "__main__":
    main()
