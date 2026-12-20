import json
import threading
from pathlib import Path
from typing import Any, Dict, List, Optional

import joblib
import numpy as np

from .config import FEATURE_DIM, get_models_dir


class ModelRegistry:
    def __init__(self, models_dir: Optional[Path] = None):
        self.models_dir = models_dir or get_models_dir()
        self.models_dir.mkdir(parents=True, exist_ok=True)

        self._lock = threading.RLock()
        self.classifier: Any = None
        self.scaler: Any = None
        self.model_version: str = "nsynth-timbre-v2"
        self.supported_families: List[str] = []
        self.index_vectors: np.ndarray = np.empty((0, FEATURE_DIM), dtype=np.float32)
        self.index_metadata: List[Dict[str, Any]] = []
        self.has_index: bool = False

    @property
    def is_model_loaded(self) -> bool:
        with self._lock:
            return self.classifier is not None and self.scaler is not None

    @property
    def indexed_count(self) -> int:
        with self._lock:
            return len(self.index_metadata)

    def load_all(self) -> None:
        with self._lock:
            self.models_dir.mkdir(parents=True, exist_ok=True)
            clf_path = self.models_dir / "classifier.joblib"
            scaler_path = self.models_dir / "scaler.joblib"
            info_path = self.models_dir / "model_info.json"

            if clf_path.exists() and scaler_path.exists():
                self.classifier = joblib.load(clf_path)
                if hasattr(self.classifier, "n_jobs"):
                    # Tắt đa luồng khi dự đoán từng mẫu đơn lẻ để tránh overhead khởi tạo thread pool
                    self.classifier.n_jobs = 1
                self.scaler = joblib.load(scaler_path)
                self.supported_families = [str(c) for c in getattr(self.classifier, "classes_", [])]
            else:
                self.classifier = None
                self.scaler = None
                self.supported_families = []

            if info_path.exists():
                info = json.loads(info_path.read_text(encoding="utf-8"))
                self.model_version = info.get("model_version", self.model_version)
                if not self.supported_families and isinstance(info.get("classes"), list):
                    self.supported_families = [str(c) for c in info["classes"]]

            self.load_index()

    def load_index(self) -> None:
        with self._lock:
            vec_path = self.models_dir / "library_index.npz"
            meta_path = self.models_dir / "library_metadata.json"

            if vec_path.exists() and meta_path.exists():
                data = np.load(vec_path)
                self.index_vectors = data["vectors"].astype(np.float32)
                self.index_metadata = json.loads(meta_path.read_text(encoding="utf-8"))
                self.has_index = True
            else:
                self.index_vectors = np.empty((0, FEATURE_DIM), dtype=np.float32)
                self.index_metadata = []
                self.has_index = False

    def update_index(self, vectors: np.ndarray, metadata: List[Dict[str, Any]]) -> None:
        with self._lock:
            self.models_dir.mkdir(parents=True, exist_ok=True)
            vec_path = self.models_dir / "library_index.npz"
            meta_path = self.models_dir / "library_metadata.json"

            if not metadata:
                self.index_vectors = np.empty((0, FEATURE_DIM), dtype=np.float32)
                self.index_metadata = []
            else:
                self.index_vectors = vectors.astype(np.float32)
                self.index_metadata = metadata

            self.has_index = True
            np.savez_compressed(vec_path, vectors=self.index_vectors)
            meta_path.write_text(
                json.dumps(self.index_metadata, ensure_ascii=False, indent=2),
                encoding="utf-8",
            )


registry = ModelRegistry()
