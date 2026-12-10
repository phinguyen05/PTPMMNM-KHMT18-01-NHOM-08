from typing import Any, Dict, List

import numpy as np

from .model_loader import ModelRegistry


class ModelNotReadyError(Exception):
    pass


def _l2_normalize(mat: np.ndarray) -> np.ndarray:
    norms = np.linalg.norm(mat, axis=-1, keepdims=True)
    norms = np.where(norms < 1e-12, 1.0, norms)
    return mat / norms


def predict_and_search(
    raw_feature: np.ndarray,
    registry: ModelRegistry,
    top_k: int = 5,
) -> Dict[str, Any]:
    with registry._lock:
        if not registry.is_model_loaded:
            raise ModelNotReadyError("Mô hình phân loại chưa được nạp vào service-python/models/.")

        x_2d = raw_feature.reshape(1, -1)
        x_scaled = registry.scaler.transform(x_2d).astype(np.float32)

        proba = registry.classifier.predict_proba(x_scaled)[0]
        classes = [str(c) for c in registry.classifier.classes_]
        best_idx = int(np.argmax(proba))

        predicted_family = classes[best_idx]
        confidence = round(float(proba[best_idx]), 4)
        probabilities = {
            cls_name: round(float(prob), 4)
            for cls_name, prob in sorted(zip(classes, proba), key=lambda item: item[1], reverse=True)
        }

        similar_samples: List[Dict[str, Any]] = []
        if len(registry.index_metadata) > 0 and registry.index_vectors.shape[0] == len(registry.index_metadata):
            valid_indices = [
                i for i, item in enumerate(registry.index_metadata)
                if item.get("status", "published") == "published"
            ]

            if valid_indices:
                lib_raw = registry.index_vectors[valid_indices]
                lib_scaled = registry.scaler.transform(lib_raw).astype(np.float32)

                q_norm = _l2_normalize(x_scaled)[0]
                lib_norm = _l2_normalize(lib_scaled)
                scores = lib_norm @ q_norm

                ranked_order = np.argsort(-scores)[: max(1, top_k)]
                for idx_in_valid in ranked_order:
                    orig_idx = valid_indices[int(idx_in_valid)]
                    meta = registry.index_metadata[orig_idx]
                    similar_samples.append(
                        {
                            "sample_id": meta["sample_id"],
                            "instrument_family": meta["instrument_family"],
                            "pitch": meta.get("pitch"),
                            "similarity_score": round(float(scores[int(idx_in_valid)]), 4),
                        }
                    )

        return {
            "predicted_family": predicted_family,
            "confidence": confidence,
            "probabilities": probabilities,
            "similar_samples": similar_samples,
        }