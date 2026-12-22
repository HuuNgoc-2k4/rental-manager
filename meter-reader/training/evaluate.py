"""Đánh giá đầu-cuối trên một thư mục ảnh có nhãn: độ chính xác cả chuỗi, tỉ lệ từ chối, đường cong ngưỡng tin cậy.

labels.csv có cột `file,reading` (đọc dạng chuỗi để giữ số 0 đầu) và tuỳ chọn `group` (vd vn, wmr_hard, wmr_clean).
Số chữ số khai báo của đồng hồ được lấy bằng độ dài nhãn, giống luật số chữ số bên Laravel.

  python -m training.evaluate --images DIR --labels labels.csv --out report/
"""

from __future__ import annotations

import argparse
import csv
import json
import time
from pathlib import Path

THRESHOLDS = [round(0.30 + 0.05 * i, 2) for i in range(14)]  # 0.30 .. 0.95


def classify(record: dict, expected: str, threshold: float) -> str:
    """accepted_correct | accepted_wrong | rejected, theo đúng các luật từ chối của hệ thống."""
    digits = record["digits"]
    rejected = (
        record["reject_reason"] is not None
        or len(digits) != len(expected)
        or min((d["confidence"] for d in digits), default=0.0) < threshold
    )
    if rejected:
        return "rejected"
    return "accepted_correct" if record["reading"] == expected else "accepted_wrong"


def summarize(records: list[dict], labels: dict[str, str], thresholds: list[float] = THRESHOLDS) -> list[dict]:
    """Mỗi ngưỡng một dòng: số ảnh, tỉ lệ từ chối, tỉ lệ đọc sai trong số đã chấp nhận, độ chính xác cả chuỗi."""
    rows = []
    for t in thresholds:
        counts = {"accepted_correct": 0, "accepted_wrong": 0, "rejected": 0}
        for r in records:
            counts[classify(r, labels[r["file"]], t)] += 1
        accepted = counts["accepted_correct"] + counts["accepted_wrong"]
        total = len(records)
        rows.append({
            "threshold": t, "images": total, "reject_rate": counts["rejected"] / total if total else 0.0,
            "error_rate_among_accepted": counts["accepted_wrong"] / accepted if accepted else 0.0,
            "sequence_accuracy": counts["accepted_correct"] / total if total else 0.0, **counts,
        })
    return rows


def run(images: Path, labels_csv: Path, out: Path) -> None:
    from app import main  # nạp model giống service thật

    reader = main.get_reader()
    if reader is None:
        raise SystemExit("Chưa có models/counter.onnx và models/digits.onnx")

    with labels_csv.open(newline="") as f:
        rows = list(csv.DictReader(f))
    labels = {r["file"]: r["reading"] for r in rows}
    groups = {r["file"]: r.get("group") or "all" for r in rows}

    records, latencies = [], []
    for name in labels:
        started = time.perf_counter()
        result = reader.read((images / name).read_bytes())
        latencies.append((time.perf_counter() - started) * 1000)
        records.append({"file": name, **result})

    out.mkdir(parents=True, exist_ok=True)
    curve = summarize(records, labels)
    with (out / "threshold_curve.csv").open("w", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=list(curve[0]))
        writer.writeheader()
        writer.writerows(curve)

    per_group = {g: summarize([r for r in records if groups[r["file"]] == g], labels, [0.6]) [0] for g in sorted(set(groups.values()))}
    summary = {"images": len(records), "mean_latency_ms": sum(latencies) / len(latencies), "per_group_at_0.6": per_group}
    (out / "summary.json").write_text(json.dumps(summary, indent=2))
    (out / "records.json").write_text(json.dumps(records, indent=2))
    print(json.dumps(summary, indent=2))


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--images", type=Path, required=True)
    parser.add_argument("--labels", dest="labels_csv", type=Path, required=True)
    parser.add_argument("--out", type=Path, required=True)
    run(**vars(parser.parse_args()))
