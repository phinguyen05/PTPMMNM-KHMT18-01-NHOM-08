import io
from pathlib import Path
from typing import Tuple

import librosa
import numpy as np
import soundfile as sf

from .config import ALLOWED_EXTENSIONS, TARGET_SAMPLE_RATE, get_max_audio_duration


class AudioValidationError(Exception):
    def __init__(self, error_code: str, message: str, status_code: int = 422):
        self.error_code = error_code
        self.message = message
        self.status_code = status_code
        super().__init__(message)


def validate_and_load_audio(
    file_bytes: bytes,
    filename: str,
    max_duration: float | None = None,
) -> Tuple[np.ndarray, int, float]:
    if max_duration is None:
        max_duration = get_max_audio_duration()

    ext = Path(filename or "").suffix.lower()
    if ext not in ALLOWED_EXTENSIONS:
        raise AudioValidationError(
            error_code="UNSUPPORTED_FORMAT",
            message=f"Định dạng '{ext or 'không xác định'}' không được hỗ trợ. Chỉ chấp nhận: {', '.join(sorted(ALLOWED_EXTENSIONS))}.",
            status_code=400,
        )

    if not file_bytes:
        raise AudioValidationError(
            error_code="INVALID_AUDIO",
            message="Tệp âm thanh rỗng (0 bytes).",
            status_code=422,
        )

    try:
        y, sr = sf.read(io.BytesIO(file_bytes), always_2d=False)
    except Exception:
        try:
            y, sr = librosa.load(io.BytesIO(file_bytes), sr=None, mono=False)
        except Exception as exc:
            raise AudioValidationError(
                error_code="INVALID_AUDIO",
                message="Không thể giải mã tệp âm thanh. Tệp bị hỏng hoặc sai định dạng thực tế.",
                status_code=422,
            ) from exc

    if y is None or y.size == 0 or sr is None or sr <= 0:
        raise AudioValidationError(
            error_code="INVALID_AUDIO",
            message="Tệp âm thanh không chứa dữ liệu sóng âm hợp lệ.",
            status_code=422,
        )

    if y.ndim > 1:
        y = np.mean(y, axis=-1)

    y = y.astype(np.float32)

    if not np.isfinite(y).all() or float(np.max(np.abs(y))) < 1e-6:
        raise AudioValidationError(
            error_code="INVALID_AUDIO",
            message="Tín hiệu âm thanh bị lỗi hoặc hoàn toàn im lặng.",
            status_code=422,
        )

    duration = float(len(y) / sr)
    if duration > max_duration:
        raise AudioValidationError(
            error_code="AUDIO_TOO_LONG",
            message=f"Thời lượng âm thanh ({duration:.2f}s) vượt quá giới hạn cho phép ({max_duration:.1f}s).",
            status_code=422,
        )

    if sr != TARGET_SAMPLE_RATE:
        y = librosa.resample(y, orig_sr=sr, target_sr=TARGET_SAMPLE_RATE)
        sr = TARGET_SAMPLE_RATE

    peak = float(np.max(np.abs(y)))
    if peak > 0:
        y = y / peak

    return y, sr, duration


def extract_timbre_features(y: np.ndarray, sr: int = TARGET_SAMPLE_RATE) -> np.ndarray:
    """
    Trích xuất vector âm sắc 104 chiều (dùng chung cho cả train.py và API suy luận).
    """
    y_trimmed, _ = librosa.effects.trim(y, top_db=30)
    if y_trimmed.size < int(0.05 * sr):
        y_trimmed = y

    mfcc = librosa.feature.mfcc(y=y_trimmed, sr=sr, n_mfcc=20)
    n_frames = mfcc.shape[1]
    delta_width = min(9, n_frames if n_frames % 2 == 1 else n_frames - 1)
    mfcc_delta = librosa.feature.delta(mfcc, width=delta_width) if delta_width >= 3 else np.zeros_like(mfcc)
    spectral_contrast = librosa.feature.spectral_contrast(y=y_trimmed, sr=sr)
    centroid = librosa.feature.spectral_centroid(y=y_trimmed, sr=sr)
    bandwidth = librosa.feature.spectral_bandwidth(y=y_trimmed, sr=sr)
    rolloff = librosa.feature.spectral_rolloff(y=y_trimmed, sr=sr)
    zcr = librosa.feature.zero_crossing_rate(y=y_trimmed)
    rms = librosa.feature.rms(y=y_trimmed)

    blocks = [
        np.mean(mfcc, axis=1),
        np.std(mfcc, axis=1),
        np.mean(mfcc_delta, axis=1),
        np.std(mfcc_delta, axis=1),
        np.mean(spectral_contrast, axis=1),
        np.std(spectral_contrast, axis=1),
        np.mean(centroid, axis=1),
        np.std(centroid, axis=1),
        np.mean(bandwidth, axis=1),
        np.std(bandwidth, axis=1),
        np.mean(rolloff, axis=1),
        np.std(rolloff, axis=1),
        np.mean(zcr, axis=1),
        np.std(zcr, axis=1),
        np.mean(rms, axis=1),
        np.std(rms, axis=1),
    ]
    return np.concatenate(blocks).astype(np.float32)


def preprocess_and_extract(
    file_bytes: bytes,
    filename: str,
    max_duration: float | None = None,
) -> Tuple[np.ndarray, float]:
    y, sr, duration = validate_and_load_audio(file_bytes, filename, max_duration=max_duration)
    return extract_timbre_features(y, sr), duration