#!/usr/bin/env python3
"""
Huấn luyện mô hình phân loại họ nhạc cụ và tạo chỉ mục tìm kiếm âm sắc
tương thích hoàn toàn với dịch vụ Python API (`service-python/app/`).

Quy trình thực hiện:
  1. Đọc danh sách mẫu từ `data/sample/metadata.json`.
  2. Gọi trực tiếp `preprocess_and_extract` từ `app/audio_preprocess.py` (104 đặc trưng librosa)
     để bảo đảm đặc trưng lúc huấn luyện khớp 100% với lúc suy luận API.
  3. Kiểm chứng chéo 4-fold `StratifiedGroupKFold` theo mã nhạc cụ (`instrument_code`)
     để chọn mô hình tổng quát tốt nhất trên nhạc cụ chưa từng thấy.
  4. Lưu đúng 5 tệp đầu ra mà `app/model_loader.py` (ModelRegistry) và `app/similarity.py` yêu cầu:
     - `service-python/models/classifier.joblib` (mô hình phân loại huấn luyện trên đặc trưng đã chuẩn hóa)
     - `service-python/models/scaler.joblib`     (StandardScaler chuẩn hóa 104 đặc trưng)
     - `service-python/models/model_info.json`   (thông tin phiên bản & chỉ số đánh giá chéo)
     - `service-python/models/library_index.npz` (key `vectors`: ma trận đặc trưng thô (N, 104) của thư viện)
     - `service-python/models/library_metadata.json` (siêu dữ liệu 200 mẫu `published`)

Cách chạy:
    python service-python/training/train.py
"""

from datetime import datetime, timezone
import json
from pathlib import Path
import sys
import time
from typing import Dict, List, Tuple

import joblib
import numpy as np
from sklearn.ensemble import ExtraTreesClassifier, RandomForestClassifier
from sklearn.metrics import accuracy_score, f1_score
from sklearn.model_selection import StratifiedGroupKFold
from sklearn.preprocessing import StandardScaler
from sklearn.svm import SVC

# Thêm thư mục `service-python/` vào sys.path để import dùng chung `app.audio_preprocess`
TRAINING_DIR = Path(__file__).resolve().parent
SERVICE_DIR = TRAINING_DIR.parent
ROOT_DIR = SERVICE_DIR.parent
if str(SERVICE_DIR) not in sys.path:
    sys.path.insert(0, str(SERVICE_DIR))

from app.audio_preprocess import preprocess_and_extract  # noqa: E402
from app.config import FEATURE_DIM, get_models_dir  # noqa: E402

METADATA_PATH = ROOT_DIR / "data" / "sample" / "metadata.json"
MODELS_DIR = get_models_dir()
MODEL_VERSION = "nsynth-timbre-v1"
CV_FOLDS = 4


def extract_feature_matrix(entries: List[dict], split_label: str) -> np.ndarray:
    """
    Trích ma trận đặc trưng thô kích thước (N, 104) bằng đúng hàm `preprocess_and_extract`
    của dịch vụ API để bảo đảm nhất quán 100% giữa huấn luyện và dự đoán thực tế.
    """
    rows = []
    start_time = time.time()
    total = len(entries)

    for index, item in enumerate(entries, start=1):
        preferred_path = item.get("sample_rel_path") or item["raw_rel_path"]
        wav_path = ROOT_DIR / preferred_path
        if not wav_path.exists():
            wav_path = ROOT_DIR / item["raw_rel_path"]

        file_bytes = wav_path.read_bytes()
        feature_vec, _ = preprocess_and_extract(file_bytes, wav_path.name)
        rows.append(feature_vec)

        if index % 200 == 0 or index == total:
            elapsed = time.time() - start_time
            print(f"  [{split_label}] Đã trích đặc trưng {index}/{total} tệp ({elapsed:.1f}s)")

    matrix = np.vstack(rows).astype(np.float32)
    assert matrix.shape[1] == FEATURE_DIM, f"Số chiều đặc trưng ({matrix.shape[1]}) khác FEATURE_DIM ({FEATURE_DIM})"
    return matrix


def create_candidate_models() -> Dict[str, object]:
    """Danh sách các mô hình phân loại ứng viên để chọn qua kiểm chứng chéo theo nhạc cụ."""
    return {
        "random_forest_300": RandomForestClassifier(
            n_estimators=300,
            min_samples_leaf=2,
            class_weight="balanced",
            random_state=42,
            n_jobs=-1,
        ),
        "extra_trees_300": ExtraTreesClassifier(
            n_estimators=300,
            min_samples_leaf=2,
            class_weight="balanced",
            random_state=42,
            n_jobs=-1,
        ),
        "svc_rbf_c3": SVC(
            C=3.0,
            kernel="rbf",
            gamma="scale",
            probability=True,
            class_weight="balanced",
            random_state=42,
        ),
    }


def select_best_model_by_group_cv(
    X_raw: np.ndarray,
    y: np.ndarray,
    instrument_groups: np.ndarray,
) -> Tuple[str, Dict[str, dict]]:
    """
    Đánh giá chéo 4-fold theo mã nhạc cụ (`StratifiedGroupKFold`):
    trong mỗi fold, StandardScaler chỉ fit trên phần train của fold để tránh rò rỉ dữ liệu.
    """
    splitter = StratifiedGroupKFold(n_splits=CV_FOLDS)
    cv_results: Dict[str, dict] = {}
    best_name = ""
    best_macro_f1 = -1.0

    print(f"\n--- Kiểm chứng chéo {CV_FOLDS}-fold theo mã nhạc cụ ---")
    for model_name in create_candidate_models():
        fold_accs = []
        fold_f1s = []

        for train_idx, val_idx in splitter.split(X_raw, y, instrument_groups):
            fold_scaler = StandardScaler()
            X_tr_scaled = fold_scaler.fit_transform(X_raw[train_idx])
            X_va_scaled = fold_scaler.transform(X_raw[val_idx])

            fold_clf = create_candidate_models()[model_name]
            fold_clf.fit(X_tr_scaled, y[train_idx])
            preds = fold_clf.predict(X_va_scaled)

            fold_accs.append(float(accuracy_score(y[val_idx], preds)))
            fold_f1s.append(float(f1_score(y[val_idx], preds, average="macro", zero_division=0)))

        mean_acc = float(np.mean(fold_accs))
        mean_f1 = float(np.mean(fold_f1s))
        cv_results[model_name] = {
            "group_cv_accuracy": round(mean_acc, 4),
            "group_cv_macro_f1": round(mean_f1, 4),
        }
        print(f"  {model_name:18s} | Accuracy: {mean_acc * 100:5.2f}% | Macro-F1: {mean_f1 * 100:5.2f}%")

        if mean_f1 > best_macro_f1:
            best_macro_f1 = mean_f1
            best_name = model_name

    print(f"[Chọn mô hình tốt nhất] {best_name} (Macro-F1 = {best_macro_f1 * 100:.2f}%)\n")
    return best_name, cv_results


def main() -> int:
    if not METADATA_PATH.exists():
        print("[Lỗi] Chưa có data/sample/metadata.json. Hãy chạy split_dataset.py trước.")
        return 1

    total_start = time.time()
    metadata = json.loads(METADATA_PATH.read_text(encoding="utf-8"))
    train_items = metadata["train"]
    library_items = metadata["library"]

    print("=== HUẤN LUYỆN MÔ HÌNH & TẠO CHỈ MỤC CHO DỊCH VỤ PYTHON API ===")

    # Bước 1: Trích đặc trưng 104 chiều cho tập train bằng hàm dùng chung của API
    X_train_raw = extract_feature_matrix(train_items, "train")
    y_train = np.array([item["instrument_family"] for item in train_items])
    instrument_groups = np.array([item["instrument_code"] for item in train_items])
    classes = sorted(set(y_train.tolist()))

    # Bước 2: Đánh giá chéo theo mã nhạc cụ để chọn mô hình tốt nhất
    best_model_name, cv_results = select_best_model_by_group_cv(X_train_raw, y_train, instrument_groups)

    # Bước 3: Fit StandardScaler và huấn luyện mô hình cuối cùng trên toàn bộ tập train
    scaler = StandardScaler()
    X_train_scaled = scaler.fit_transform(X_train_raw).astype(np.float32)

    classifier = create_candidate_models()[best_model_name]
    classifier.fit(X_train_scaled, y_train)

    # Bước 4: Trích đặc trưng thô (104 chiều) cho 200 mẫu thư viện (similarity.py sẽ tự scale khi tìm kiếm)
    X_library_raw = extract_feature_matrix(library_items, "library")

    # Bước 5: Lưu đúng 5 tệp theo cấu trúc ModelRegistry trong `app/model_loader.py`
    MODELS_DIR.mkdir(parents=True, exist_ok=True)

    joblib.dump(classifier, MODELS_DIR / "classifier.joblib")
    joblib.dump(scaler, MODELS_DIR / "scaler.joblib")

    model_info = {
        "model_version": MODEL_VERSION,
        "model_name": best_model_name,
        "feature_dim": FEATURE_DIM,
        "classes": classes,
        "train_samples": int(X_train_raw.shape[0]),
        "library_samples": int(X_library_raw.shape[0]),
        "cv_results": cv_results,
        "trained_at": datetime.now(timezone.utc).isoformat(),
    }
    (MODELS_DIR / "model_info.json").write_text(
        json.dumps(model_info, ensure_ascii=False, indent=2),
        encoding="utf-8",
    )

    # Key `vectors` khớp chính xác với `ModelRegistry.load_index()` trong `app/model_loader.py`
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
    print("  classifier.joblib     : đã lưu trong service-python/models/")
    print("  scaler.joblib         : đã lưu trong service-python/models/")
    print("  model_info.json       : đã lưu trong service-python/models/")
    print(f"  library_index.npz     : shape={X_library_raw.shape} (key='vectors')")
    print(f"  library_metadata.json : {len(library_metadata)} mẫu published")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
