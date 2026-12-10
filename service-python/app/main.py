from contextlib import asynccontextmanager
from pathlib import Path
from typing import Any, Dict, List, Optional

import numpy as np
from fastapi import FastAPI, File, Form, UploadFile
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field

from .audio_preprocess import AudioValidationError, preprocess_and_extract
from .config import FEATURE_DIM, SERVICE_DIR, get_max_audio_duration
from .model_loader import registry
from .similarity import ModelNotReadyError, predict_and_search


@asynccontextmanager
async def lifespan(app: FastAPI):
    registry.load_all()
    yield


app = FastAPI(
    title="NSynth Timbre Classification & Similarity Service",
    version="1.0.0",
    lifespan=lifespan,
)


class SampleIndexItem(BaseModel):
    sample_id: int
    file_path: str
    instrument_family: str
    pitch: Optional[int] = None
    status: str = Field(default="published")


class RebuildIndexRequest(BaseModel):
    samples: List[SampleIndexItem]


@app.exception_handler(AudioValidationError)
async def audio_validation_exception_handler(_, exc: AudioValidationError):
    return JSONResponse(
        status_code=exc.status_code,
        content={"error_code": exc.error_code, "message": exc.message},
    )


@app.get("/health")
def health_check() -> Dict[str, Any]:
    return {
        "status": "ok",
        "model_loaded": registry.is_model_loaded,
        "indexed_samples": registry.indexed_count,
        "max_duration_seconds": get_max_audio_duration(),
        "model_version": registry.model_version,
    }


@app.post("/analyze")
async def analyze_audio(
    file: UploadFile = File(...),
    top_k: int = Form(default=5),
) -> Dict[str, Any]:
    file_bytes = await file.read()
    features, duration = preprocess_and_extract(file_bytes, file.filename or "audio.wav")

    try:
        result = predict_and_search(features, registry=registry, top_k=top_k)
    except ModelNotReadyError as exc:
        return JSONResponse(
            status_code=503,
            content={"error_code": "MODEL_NOT_READY", "message": str(exc)},
        )

    return {
        **result,
        "duration_seconds": round(duration, 3),
    }


@app.post("/index/rebuild")
def rebuild_index(payload: RebuildIndexRequest) -> Dict[str, Any]:
    with registry._lock:
        cached_vectors: Dict[tuple, np.ndarray] = {}
        if len(registry.index_metadata) == registry.index_vectors.shape[0]:
            for idx, meta in enumerate(registry.index_metadata):
                sig = meta.get("_cache_sig")
                if sig is not None:
                    cached_vectors[tuple(sig)] = registry.index_vectors[idx]
                elif "sample_id" in meta and "file_path" in meta:
                    cached_vectors[(int(meta["sample_id"]), Path(str(meta["file_path"])).name)] = registry.index_vectors[idx]

    vectors: List[np.ndarray] = []
    metadata: List[Dict[str, Any]] = []
    skipped_count = 0

    for item in payload.samples:
        if item.status != "published":
            skipped_count += 1
            continue

        resolved_path = Path(item.file_path)
        if not resolved_path.is_absolute():
            resolved_path = (SERVICE_DIR / resolved_path).resolve()

        if not resolved_path.exists():
            skipped_count += 1
            continue

        stat = resolved_path.stat()
        full_sig = (item.sample_id, resolved_path.name, stat.st_size, stat.st_mtime_ns)
        legacy_sig = (item.sample_id, resolved_path.name)

        try:
            if full_sig in cached_vectors:
                feat = cached_vectors[full_sig]
            elif legacy_sig in cached_vectors:
                feat = cached_vectors[legacy_sig]
            else:
                file_bytes = resolved_path.read_bytes()
                feat, _ = preprocess_and_extract(file_bytes, resolved_path.name)

            vectors.append(feat)
            metadata.append(
                {
                    "sample_id": item.sample_id,
                    "instrument_family": item.instrument_family,
                    "pitch": item.pitch,
                    "file_path": resolved_path.name,
                    "status": "published",
                    "_cache_sig": list(full_sig),
                }
            )
        except AudioValidationError:
            skipped_count += 1

    vec_matrix = np.vstack(vectors) if vectors else np.empty((0, FEATURE_DIM), dtype=np.float32)
    registry.update_index(vec_matrix, metadata)

    return {
        "status": "rebuilt",
        "indexed_count": len(metadata),
        "skipped_count": skipped_count,
    }