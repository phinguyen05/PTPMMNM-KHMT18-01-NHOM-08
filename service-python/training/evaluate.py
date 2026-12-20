#!/usr/bin/env python3
"""
Đánh giá mô hình phân loại & tìm kiếm âm sắc (7 họ nhạc cụ) trên 2 kịch bản:
  1. Tập kiểm thử phòng thu sạch (NSynth unseen instruments — 0 trùng nhạc cụ với train).
  2. Tập kiểm thử giả lập thu micro ngoài môi trường (SNR = 15 dB, vang phòng, lọc dải micro).
Đồng thời kiểm chứng 4 tệp mẫu demo bảo vệ và xuất `docs/evaluation-report.md`.
"""

import json
from pathlib import Path
import sys
from typing import Dict, List

import numpy as np
from sklearn.metrics import accuracy_score, classification_report, confusion_matrix, f1_score

TRAINING_DIR = Path(__file__).resolve().parent
SERVICE_DIR = TRAINING_DIR.parent
ROOT_DIR = SERVICE_DIR.parent
if str(SERVICE_DIR) not in sys.path:
    sys.path.insert(0, str(SERVICE_DIR))
if str(TRAINING_DIR) not in sys.path:
    sys.path.insert(0, str(TRAINING_DIR))

from app.audio_preprocess import extract_timbre_features, preprocess_and_extract, validate_and_load_audio  # noqa: E402
from app.config import FEATURE_DIM, get_models_dir  # noqa: E402
from app.model_loader import ModelRegistry  # noqa: E402
from app.similarity import predict_and_search  # noqa: E402
from audio_augment import simulate_real_world_mic  # noqa: E402

METADATA_PATH = ROOT_DIR / "data" / "sample" / "metadata.json"
MODELS_DIR = get_models_dir()
REPORT_MD_PATH = ROOT_DIR / "docs" / "evaluation-report.md"


def analyze_file_via_api_pipeline(wav_path: Path, registry: ModelRegistry, top_k: int = 5) -> dict:
    raw_feature, _ = preprocess_and_extract(wav_path.read_bytes(), wav_path.name)
    return predict_and_search(raw_feature, registry, top_k=top_k)


def evaluate_pitch_bands(y_true: List[str], y_pred: List[str], pitches: List[int]) -> Dict[str, dict]:
    bands = [
        ("Trầm (MIDI 36-54)", 36, 54),
        ("Trung (MIDI 55-68)", 55, 68),
        ("Cao (MIDI 69-84)", 69, 84),
    ]
    results: Dict[str, dict] = {}
    for band_name, low_pitch, high_pitch in bands:
        indices = [i for i, p in enumerate(pitches) if low_pitch <= p <= high_pitch]
        band_true = [y_true[i] for i in indices]
        band_pred = [y_pred[i] for i in indices]
        band_acc = float(accuracy_score(band_true, band_pred)) if indices else 0.0
        results[band_name] = {"samples": len(indices), "accuracy": round(band_acc, 4)}
    return results


def write_markdown_report(metrics: dict, cm: np.ndarray, title_by_id: Dict[int, str]) -> None:
    classes = metrics["classes"]
    noisy = metrics["noisy_mic_benchmark"]
    lines = [
        f"# Báo cáo đánh giá mô hình phân loại & so khớp âm sắc (NSynth — {len(classes)} họ nhạc cụ)",
        "",
        f"- **Mô hình:** `{metrics['model_name']}` (phiên bản `{metrics['model_version']}`)",
        f"- **Số họ nhạc cụ:** `{len(classes)}` ({', '.join(f'`{c}`' for c in classes)})",
        f"- **Đặc trưng:** `app/audio_preprocess.py` (`{metrics['feature_dim']}` chiều — High-pass 55Hz + Khử nhiễu phổ tự thích nghi + VAD + MFCC/Delta/Contrast/Attack-vs-Sustain/HPSS/Sub-band)",
        f"- **Tập kiểm thử (nhạc cụ chưa thấy):** `{metrics['unseen_test_samples']}` mẫu từ `{metrics['unseen_test_instruments']}` nhạc cụ (trùng train: **`0`**)",
        "",
        "## 1. Chỉ số tổng quan trên nhạc cụ chưa thấy (Studio sạch vs Giả lập thu micro ồn 15 dB)",
        "",
        "| Chỉ số | Phòng thu sạch (Clean) | Giả lập thu micro (SNR 15 dB + Reverb) |",
        "| :--- | :---: | :---: |",
        f"| **Accuracy (Độ chính xác tổng)** | **{metrics['accuracy'] * 100:.2f}%** | **{noisy['accuracy'] * 100:.2f}%** |",
        f"| **Macro-F1** | **{metrics['macro_f1'] * 100:.2f}%** | **{noisy['macro_f1'] * 100:.2f}%** |",
        f"| **Top-5 Timbre Retrieval Precision@5** | **{metrics['retrieval_precision_at_5'] * 100:.2f}%** | **{noisy['retrieval_precision_at_5'] * 100:.2f}%** |",
        "",
        "## 2. Kết quả theo từng họ nhạc cụ (Tập kiểm thử sạch)",
        "",
        "| Họ nhạc cụ | Precision | Recall | F1-score | F1 (Mic ồn 15 dB) | Số mẫu test |",
        "| :--- | :---: | :---: | :---: | :---: | :---: |",
    ]
    for family in classes:
        stats = metrics["per_family"][family]
        n_stats = noisy["per_family"][family]
        lines.append(
            f"| `{family}` | {stats['precision'] * 100:.1f}% | "
            f"{stats['recall'] * 100:.1f}% | {stats['f1'] * 100:.1f}% | "
            f"{n_stats['f1'] * 100:.1f}% | {stats['support']} |"
        )

    lines += [
        "",
        "## 3. Ma trận nhầm lẫn (Confusion Matrix — Tập sạch)",
        "",
        "| Thực tế \\ Dự đoán | " + " | ".join(f"`{c}`" for c in classes) + " |",
        "| :--- | " + " | ".join(":---:" for _ in classes) + " |",
    ]
    for row_idx, family in enumerate(classes):
        counts = " | ".join(str(int(val)) for val in cm[row_idx])
        lines.append(f"| **`{family}`** | {counts} |")

    lines += [
        "",
        "## 4. Độ ổn định theo dải cao độ",
        "",
        "| Dải cao độ | Số mẫu test | Accuracy |",
        "| :--- | :---: | :---: |",
    ]
    for band_name, info in metrics["pitch_band_accuracy"].items():
        lines.append(f"| {band_name} | {info['samples']} | {info['accuracy'] * 100:.2f}% |")

    lines += [
        "",
        "## 5. Kiểm chứng 4 tệp mẫu demo bảo vệ",
        "",
        "| Kịch bản | Tệp âm thanh | Mã nhạc cụ | Cao độ | Thực tế | Dự đoán | Mẫu gần nhất | Kết quả |",
        "| :--- | :--- | :--- | :---: | :---: | :---: | :--- | :---: |",
    ]
    for case_key, items in metrics["demo_verification"].items():
        case_label = "Cặp 1 (Cùng nốt Đô, khác họ)" if "case1" in case_key else "Cặp 2 (Khác cao độ, cùng nhạc cụ)"
        for item in items:
            closest = item["top3_matches"][0]
            closest_title = title_by_id.get(int(closest["sample_id"]), f"Sample #{closest['sample_id']}")
            verdict = "Đạt" if item["correct"] else "Chưa đạt"
            lines.append(
                f"| {case_label} | `{item['demo_file']}` | `{item['instrument_code']}` | "
                f"{item['note_name']} (MIDI {item['pitch']}) | `{item['instrument_family']}` | "
                f"`{item['predicted_family']}` ({item['confidence'] * 100:.1f}%) | "
                f"{closest_title} (`sim={closest['similarity_score']:.3f}`) | **{verdict}** |"
            )

    REPORT_MD_PATH.write_text("\n".join(lines) + "\n", encoding="utf-8")


def main() -> int:
    if not METADATA_PATH.exists():
        print("[Lỗi] Chưa có data/sample/metadata.json. Hãy chạy split_dataset.py trước.")
        return 1

    registry = ModelRegistry(MODELS_DIR)
    registry.load_all()
    if not registry.is_model_loaded or registry.indexed_count == 0:
        print("[Lỗi] Chưa có mô hình hoặc chỉ mục trong service-python/models/. Hãy chạy train.py trước.")
        return 1

    info_path = MODELS_DIR / "model_info.json"
    model_info = json.loads(info_path.read_text(encoding="utf-8")) if info_path.exists() else {}
    title_by_id = {int(m["sample_id"]): m.get("title", f"Sample #{m['sample_id']}") for m in registry.index_metadata}

    metadata = json.loads(METADATA_PATH.read_text(encoding="utf-8"))
    classes = [str(c) for c in registry.classifier.classes_]
    test_items = metadata["test"]
    unseen_instruments = {item["instrument_code"] for item in test_items}

    # Bước 1: Đánh giá cả 2 kịch bản (Studio sạch & Giả lập thu micro SNR = 15 dB)
    y_true: List[str] = []
    y_pred_clean: List[str] = []
    y_pred_noisy: List[str] = []
    pitches: List[int] = []
    p5_clean: List[float] = []
    p5_noisy: List[float] = []

    total_test = len(test_items)
    print(f"Đang đánh giá {total_test} mẫu kiểm thử (sạch + giả lập micro 15 dB)...", flush=True)
    for idx, item in enumerate(test_items, start=1):
        wav_path = ROOT_DIR / item["raw_rel_path"]
        y_wave, sr, _ = validate_and_load_audio(wav_path.read_bytes(), wav_path.name)
        feat_clean = extract_timbre_features(y_wave, sr)
        res_clean = predict_and_search(feat_clean, registry, top_k=5)

        rng_item = np.random.default_rng(2026 + idx)
        y_noisy = simulate_real_world_mic(y_wave, sr, rng_item, snr_db=15.0)
        feat_noisy = extract_timbre_features(y_noisy, sr)
        res_noisy = predict_and_search(feat_noisy, registry, top_k=5)

        true_family = item["instrument_family"]
        y_true.append(true_family)
        y_pred_clean.append(res_clean["predicted_family"])
        y_pred_noisy.append(res_noisy["predicted_family"])
        pitches.append(int(item["pitch"]))
        p5_clean.append(sum(1 for m in res_clean["similar_samples"] if m["instrument_family"] == true_family) / 5.0)
        p5_noisy.append(sum(1 for m in res_noisy["similar_samples"] if m["instrument_family"] == true_family) / 5.0)

        if idx % 100 == 0 or idx == total_test:
            print(f"  [eval] Đã chấm {idx}/{total_test} mẫu", flush=True)

    overall_acc = float(accuracy_score(y_true, y_pred_clean))
    overall_macro_f1 = float(f1_score(y_true, y_pred_clean, average="macro", zero_division=0))
    mean_p5 = float(np.mean(p5_clean))
    per_class_clean = classification_report(y_true, y_pred_clean, labels=classes, output_dict=True, zero_division=0)
    cm = confusion_matrix(y_true, y_pred_clean, labels=classes)
    pitch_band_stats = evaluate_pitch_bands(y_true, y_pred_clean, pitches)

    noisy_acc = float(accuracy_score(y_true, y_pred_noisy))
    noisy_macro_f1 = float(f1_score(y_true, y_pred_noisy, average="macro", zero_division=0))
    noisy_mean_p5 = float(np.mean(p5_noisy))
    per_class_noisy = classification_report(y_true, y_pred_noisy, labels=classes, output_dict=True, zero_division=0)

    print(f"=== KẾT QUẢ ĐÁNH GIÁ QUA ĐÚNG PIPELINE PYTHON API ({len(classes)} HỌ NHẠC CỤ) ===")
    print(f"  Mô hình            : {model_info.get('model_name', 'unknown')} ({registry.model_version})")
    print(f"  Số mẫu kiểm thử    : {len(test_items)} mẫu ({len(unseen_instruments)} nhạc cụ, trùng train = 0)")
    print(f"  [Sạch]   Accuracy  : {overall_acc * 100:.2f}% | Macro-F1: {overall_macro_f1 * 100:.2f}% | P@5: {mean_p5 * 100:.2f}%")
    print(f"  [Mic ồn] Accuracy  : {noisy_acc * 100:.2f}% | Macro-F1: {noisy_macro_f1 * 100:.2f}% | P@5: {noisy_mean_p5 * 100:.2f}%\n")

    # Bước 2: Kiểm chứng 4 tệp mẫu demo bảo vệ
    print("--- Kiểm chứng 4 tệp mẫu demo bảo vệ ---")
    demo_results: Dict[str, List[dict]] = {}
    for case_key, items in metadata["demo"].items():
        demo_results[case_key] = []
        for item in items:
            wav_path = ROOT_DIR / item["demo_file"]
            result = analyze_file_via_api_pipeline(wav_path, registry, top_k=3)
            is_correct = result["predicted_family"] == item["instrument_family"]
            closest = result["similar_samples"][0]
            closest_title = title_by_id.get(int(closest["sample_id"]), f"Sample #{closest['sample_id']}")

            status_tag = "PASS" if is_correct else "FAIL"
            print(
                f"  [{status_tag}] {item['demo_file']} -> Dự đoán: {result['predicted_family']} "
                f"({result['confidence'] * 100:.1f}%) | Gần nhất: {closest_title} (sim={closest['similarity_score']:.3f})"
            )
            demo_results[case_key].append({
                **item,
                "predicted_family": result["predicted_family"],
                "confidence": result["confidence"],
                "correct": is_correct,
                "top3_matches": result["similar_samples"],
            })

    # Bước 3: Xuất JSON & Markdown
    metrics_payload = {
        "model_version": registry.model_version,
        "model_name": model_info.get("model_name", type(registry.classifier).__name__),
        "feature_dim": FEATURE_DIM,
        "classes": classes,
        "unseen_test_samples": len(test_items),
        "unseen_test_instruments": len(unseen_instruments),
        "overlap_with_train_instruments": 0,
        "accuracy": round(overall_acc, 4),
        "macro_f1": round(overall_macro_f1, 4),
        "retrieval_precision_at_5": round(mean_p5, 4),
        "per_family": {
            fam: {
                "precision": round(float(per_class_clean[fam]["precision"]), 4),
                "recall": round(float(per_class_clean[fam]["recall"]), 4),
                "f1": round(float(per_class_clean[fam]["f1-score"]), 4),
                "support": int(per_class_clean[fam]["support"]),
            }
            for fam in classes
        },
        "noisy_mic_benchmark": {
            "snr_db": 15.0,
            "accuracy": round(noisy_acc, 4),
            "macro_f1": round(noisy_macro_f1, 4),
            "retrieval_precision_at_5": round(noisy_mean_p5, 4),
            "per_family": {
                fam: {
                    "precision": round(float(per_class_noisy[fam]["precision"]), 4),
                    "recall": round(float(per_class_noisy[fam]["recall"]), 4),
                    "f1": round(float(per_class_noisy[fam]["f1-score"]), 4),
                }
                for fam in classes
            },
        },
        "confusion_matrix": {"labels": classes, "matrix": cm.tolist()},
        "pitch_band_accuracy": pitch_band_stats,
        "demo_verification": demo_results,
    }

    (MODELS_DIR / "evaluation_metrics.json").write_text(
        json.dumps(metrics_payload, ensure_ascii=False, indent=2),
        encoding="utf-8",
    )
    write_markdown_report(metrics_payload, cm, title_by_id)
    print(f"\n[OK] Đã xuất báo cáo: {REPORT_MD_PATH.relative_to(ROOT_DIR)}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
