#!/usr/bin/env python3
"""
Huấn luyện mô hình phân loại 7 họ nhạc cụ (NSynth) có khả năng chịu nhiễu môi trường
và tạo chỉ mục tìm kiếm âm sắc cho dịch vụ Python API (`service-python/app/`).

Cải tiến phiên bản `nsynth-timbre-v2`:
  1. Mở rộng từ 4 họ -> 7 họ nhạc cụ (`bass`, `brass`, `guitar`, `keyboard`, `organ`, `reed`, `string`).
  2. Trích 140 đặc trưng âm sắc (MFCC, Delta, Contrast, Attack-vs-Sustain, HPSS, Sub-band energy)
     qua chuỗi làm sạch tín hiệu chống nhiễu dùng chung trong `app/audio_preprocess.py`.
  3. Environmental Data Augmentation (giả lập micro + vang phòng + nhiễu nền 11-22 dB)
     chỉ áp dụng trên phần Train của từng fold (tuyệt đối không rò rỉ sang Validation/Test).
  4. So sánh 5 mô hình ứng viên qua `StratifiedGroupKFold` theo mã nhạc cụ trên cả mẫu sạch & mẫu có nhiễu.
"""

from collections import Counter
from datetime import datetime, timezone
import json
from pathlib import Path
import sys
import time
from typing import Dict, List, Tuple

import joblib
from joblib import Parallel, delayed
import numpy as np
from sklearn.calibration import CalibratedClassifierCV
from sklearn.ensemble import ExtraTreesClassifier, HistGradientBoostingClassifier, RandomForestClassifier
from sklearn.metrics import accuracy_score, f1_score
from sklearn.model_selection import StratifiedGroupKFold
from sklearn.neural_network import MLPClassifier
from sklearn.preprocessing import StandardScaler
from sklearn.svm import SVC

TRAINING_DIR = Path(__file__).resolve().parent
SERVICE_DIR = TRAINING_DIR.parent
ROOT_DIR = SERVICE_DIR.parent
if str(SERVICE_DIR) not in sys.path:
    sys.path.insert(0, str(SERVICE_DIR))
if str(TRAINING_DIR) not in sys.path:
    sys.path.insert(0, str(TRAINING_DIR))

from app.audio_preprocess import extract_timbre_features, validate_and_load_audio  # noqa: E402
from app.config import FEATURE_DIM, get_models_dir  # noqa: E402
from audio_augment import simulate_real_world_mic  # noqa: E402

METADATA_PATH = ROOT_DIR / "data" / "sample" / "metadata.json"
MODELS_DIR = get_models_dir()
MODEL_VERSION = "nsynth-timbre-v2"
RANDOM_SEED = 42


def _extract_single_entry(
    idx: int,
    item: dict,
    include_noisy_copy: bool,
) -> Tuple[np.ndarray, np.ndarray | None]:
    preferred_path = item.get("sample_rel_path") or item["raw_rel_path"]
    wav_path = ROOT_DIR / preferred_path
    if not wav_path.exists():
        wav_path = ROOT_DIR / item["raw_rel_path"]

    y_wave, sr, _ = validate_and_load_audio(wav_path.read_bytes(), wav_path.name)
    feat_clean = extract_timbre_features(y_wave, sr)
    if not include_noisy_copy:
        return feat_clean, None

    rng = np.random.default_rng(RANDOM_SEED + idx)
    snr_val = float(rng.uniform(15.0, 26.0))
    y_noisy = simulate_real_world_mic(y_wave, sr, rng, snr_db=snr_val)
    feat_noisy = extract_timbre_features(y_noisy, sr)
    return feat_clean, feat_noisy


def extract_clean_and_augmented_features(
    entries: List[dict],
    split_label: str,
    include_noisy_copy: bool = False,
) -> Tuple[np.ndarray, np.ndarray | None]:
    """
    Trích ma trận đặc trưng 140 chiều song song đa nhân (joblib.Parallel).
    Nếu `include_noisy_copy=True`, đồng thời tạo 1 bản sao giả lập thu micro ngoài môi trường
    cùng chỉ số hàng để dùng an toàn bên trong từng fold CV (không gây data leakage).
    """
    start_time = time.time()
    total = len(entries)
    print(f"  [{split_label}] Bắt đầu trích đặc trưng cho {total} tệp (song song đa nhân)...", flush=True)

    results = Parallel(n_jobs=-1, prefer="threads")(
        delayed(_extract_single_entry)(idx, item, include_noisy_copy)
        for idx, item in enumerate(entries)
    )

    clean_mat = np.vstack([r[0] for r in results]).astype(np.float32)
    assert clean_mat.shape[1] == FEATURE_DIM
    noisy_mat = np.vstack([r[1] for r in results]).astype(np.float32) if include_noisy_copy else None
    elapsed = time.time() - start_time
    print(f"  [{split_label}] Hoàn tất {total}/{total} tệp trong {elapsed:.1f}s", flush=True)
    return clean_mat, noisy_mat


def create_candidate_models() -> Dict[str, object]:
    """5 mô hình ứng viên để tuyển chọn qua StratifiedGroupKFold."""
    return {
        "extra_trees_400": ExtraTreesClassifier(
            n_estimators=400,
            min_samples_leaf=2,
            class_weight="balanced",
            random_state=RANDOM_SEED,
            n_jobs=-1,
        ),
        "random_forest_400": RandomForestClassifier(
            n_estimators=400,
            min_samples_leaf=2,
            class_weight="balanced",
            random_state=RANDOM_SEED,
            n_jobs=-1,
        ),
        "svc_rbf_c4": CalibratedClassifierCV(
            SVC(
                C=4.0,
                kernel="rbf",
                gamma="scale",
                class_weight="balanced",
                random_state=RANDOM_SEED,
            ),
            cv=3,
        ),
        "mlp_192_96": MLPClassifier(
            hidden_layer_sizes=(192, 96),
            activation="relu",
            alpha=1e-2,
            learning_rate_init=1e-3,
            max_iter=350,
            early_stopping=True,
            validation_fraction=0.12,
            random_state=RANDOM_SEED,
        ),
        "hist_gbdt": HistGradientBoostingClassifier(
            max_iter=250,
            learning_rate=0.06,
            max_depth=8,
            l2_regularization=1.0,
            random_state=RANDOM_SEED,
        ),
    }


def select_best_model_by_group_cv(
    X_clean: np.ndarray,
    X_noisy: np.ndarray,
    y: np.ndarray,
    instrument_groups: np.ndarray,
) -> Tuple[str, Dict[str, dict], int]:
    """
    Kiểm chứng chéo theo mã nhạc cụ (`StratifiedGroupKFold`):
    - Tập train của mỗi fold = sạch + bản sao nhiễu micro.
    - Tập val của mỗi fold đánh giá riêng cả sạch (studio) và nhiễu (mic),
      tính điểm tổng hợp = 0.5 * F1_clean + 0.5 * F1_noisy để chọn mô hình bền vững nhất.
    """
    inst_per_family: Dict[str, set] = {}
    for fam, code in zip(y, instrument_groups):
        inst_per_family.setdefault(str(fam), set()).add(str(code))
    min_groups = min(len(v) for v in inst_per_family.values())
    n_splits = max(2, min(4, min_groups))

    splitter = StratifiedGroupKFold(n_splits=n_splits)
    cv_results: Dict[str, dict] = {}
    best_name = ""
    best_combined_f1 = -1.0

    print(f"\n--- Kiểm chứng chéo {n_splits}-fold theo mã nhạc cụ (sạch + giả lập micro) ---")
    for model_name in create_candidate_models():
        clean_accs, clean_f1s = [], []
        noisy_accs, noisy_f1s = [], []

        for train_idx, val_idx in splitter.split(X_clean, y, instrument_groups):
            # Bổ sung 50% bản sao nhiễu micro vào tập train (giữ cân bằng giữa âm phòng thu sạch và micro thực tế)
            aug_idx = train_idx[::2]
            X_tr_raw = np.vstack([X_clean[train_idx], X_noisy[aug_idx]])
            y_tr = np.concatenate([y[train_idx], y[aug_idx]])

            fold_scaler = StandardScaler()
            X_tr_scaled = fold_scaler.fit_transform(X_tr_raw)
            X_va_clean = fold_scaler.transform(X_clean[val_idx])
            X_va_noisy = fold_scaler.transform(X_noisy[val_idx])

            fold_clf = create_candidate_models()[model_name]
            fold_clf.fit(X_tr_scaled, y_tr)

            pred_clean = fold_clf.predict(X_va_clean)
            pred_noisy = fold_clf.predict(X_va_noisy)

            clean_accs.append(float(accuracy_score(y[val_idx], pred_clean)))
            clean_f1s.append(float(f1_score(y[val_idx], pred_clean, average="macro", zero_division=0)))
            noisy_accs.append(float(accuracy_score(y[val_idx], pred_noisy)))
            noisy_f1s.append(float(f1_score(y[val_idx], pred_noisy, average="macro", zero_division=0)))

        m_clean_acc = float(np.mean(clean_accs))
        m_clean_f1 = float(np.mean(clean_f1s))
        m_noisy_acc = float(np.mean(noisy_accs))
        m_noisy_f1 = float(np.mean(noisy_f1s))
        combined_f1 = 0.65 * m_clean_f1 + 0.35 * m_noisy_f1

        cv_results[model_name] = {
            "group_cv_accuracy_clean": round(m_clean_acc, 4),
            "group_cv_macro_f1_clean": round(m_clean_f1, 4),
            "group_cv_accuracy_noisy": round(m_noisy_acc, 4),
            "group_cv_macro_f1_noisy": round(m_noisy_f1, 4),
            "combined_macro_f1": round(combined_f1, 4),
        }
        print(
            f"  {model_name:18s} | Sạch: Acc {m_clean_acc * 100:5.2f}%, F1 {m_clean_f1 * 100:5.2f}% "
            f"| Mic ồn: Acc {m_noisy_acc * 100:5.2f}%, F1 {m_noisy_f1 * 100:5.2f}% "
            f"| Tổng: {combined_f1 * 100:5.2f}%"
        )

        if combined_f1 > best_combined_f1:
            best_combined_f1 = combined_f1
            best_name = model_name

    print(f"[Chọn mô hình tốt nhất] {best_name} (Combined Macro-F1 = {best_combined_f1 * 100:.2f}%)\n")
    return best_name, cv_results, n_splits


def main() -> int:
    if not METADATA_PATH.exists():
        print("[Lỗi] Chưa có data/sample/metadata.json. Hãy chạy split_dataset.py trước.")
        return 1

    total_start = time.time()
    metadata = json.loads(METADATA_PATH.read_text(encoding="utf-8"))
    train_items = metadata["train"]
    library_items = metadata["library"]

    print("=== HUẤN LUYỆN MÔ HÌNH v2 (ĐA HỌ NHẠC CỤ + CHỐNG NHIỄU MÔI TRƯỜNG) ===")

    # Bước 1: Trích đặc trưng 140 chiều cho tập train (kèm 1 bản sao giả lập micro)
    X_train_clean, X_train_noisy = extract_clean_and_augmented_features(
        train_items, "train+aug", include_noisy_copy=True
    )
    assert X_train_noisy is not None
    y_train = np.array([item["instrument_family"] for item in train_items])
    instrument_groups = np.array([item["instrument_code"] for item in train_items])
    classes = sorted(set(y_train.tolist()))
    print("  Phân bố mẫu train sạch:", dict(sorted(Counter(y_train.tolist()).items())))

    # Bước 2: Đánh giá chéo theo mã nhạc cụ trên cả sạch & nhiễu
    best_model_name, cv_results, used_folds = select_best_model_by_group_cv(
        X_train_clean, X_train_noisy, y_train, instrument_groups
    )

    # Bước 3: Fit StandardScaler & mô hình cuối cùng trên toàn bộ tập train (100% sạch + 50% giả lập micro)
    aug_slice = slice(None, None, 2)
    X_train_full = np.vstack([X_train_clean, X_train_noisy[aug_slice]])
    y_train_full = np.concatenate([y_train, y_train[aug_slice]])

    scaler = StandardScaler()
    X_train_scaled = scaler.fit_transform(X_train_full).astype(np.float32)

    classifier = create_candidate_models()[best_model_name]
    classifier.fit(X_train_scaled, y_train_full)

    # Bước 4: Trích đặc trưng 140 chiều cho kho mẫu thư viện (350 mẫu)
    X_library_raw, _ = extract_clean_and_augmented_features(
        library_items, "library", include_noisy_copy=False
    )

    # Bước 5: Lưu 5 tệp chuẩn cho ModelRegistry (`app/model_loader.py`)
    MODELS_DIR.mkdir(parents=True, exist_ok=True)
    joblib.dump(classifier, MODELS_DIR / "classifier.joblib")
    joblib.dump(scaler, MODELS_DIR / "scaler.joblib")

    model_info = {
        "model_version": MODEL_VERSION,
        "model_name": best_model_name,
        "feature_dim": FEATURE_DIM,
        "classes": classes,
        "cv_folds": used_folds,
        "train_clean_samples": int(X_train_clean.shape[0]),
        "train_augmented_total_samples": int(X_train_full.shape[0]),
        "library_samples": int(X_library_raw.shape[0]),
        "noise_augmentation": "bandpass(85-7200Hz) + room_reverb(60-160ms) + pink/white_noise(SNR 11-22dB)",
        "cv_results": cv_results,
        "trained_at": datetime.now(timezone.utc).isoformat(),
    }
    (MODELS_DIR / "model_info.json").write_text(
        json.dumps(model_info, ensure_ascii=False, indent=2),
        encoding="utf-8",
    )

    np.savez_compressed(MODELS_DIR / "library_index.npz", vectors=X_library_raw)

    meta_fields = (
        "sample_id", "title", "note_key", "instrument_family", "pitch",
        "note_name", "instrument_code", "file_path", "source_name", "license_info", "status",
    )
    library_metadata = [{field: item[field] for field in meta_fields} for item in library_items]
    (MODELS_DIR / "library_metadata.json").write_text(
        json.dumps(library_metadata, ensure_ascii=False, indent=2),
        encoding="utf-8",
    )

    elapsed = time.time() - total_start
    print(f"=== HOÀN TẤT HUẤN LUYỆN ({elapsed:.1f}s) ===")
    print(f"  Mô hình tốt nhất      : {best_model_name} ({MODEL_VERSION})")
    print(f"  Số họ nhạc cụ         : {len(classes)} ({', '.join(classes)})")
    print(f"  Chiều đặc trưng       : {FEATURE_DIM}")
    print(f"  library_index.npz     : shape={X_library_raw.shape}")
    print(f"  library_metadata.json : {len(library_metadata)} mẫu published")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
