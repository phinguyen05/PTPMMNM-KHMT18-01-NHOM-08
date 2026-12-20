import io
from pathlib import Path
from typing import Any, Dict, Optional, Tuple

import librosa
import numpy as np
from scipy.ndimage import uniform_filter
from scipy.signal import butter, sosfiltfilt
import soundfile as sf

from .config import (
    ALLOWED_EXTENSIONS,
    FEATURE_DIM,
    TARGET_SAMPLE_RATE,
    get_max_audio_duration,
    midi_to_note_name,
)


class AudioValidationError(Exception):
    def __init__(self, error_code: str, message: str, status_code: int = 422):
        self.error_code = error_code
        self.message = message
        self.status_code = status_code
        super().__init__(message)


def apply_highpass_filter(y: np.ndarray, sr: int = TARGET_SAMPLE_RATE, cutoff_hz: float = 55.0) -> np.ndarray:
    """
    Lọc thông cao Butterworth bậc 4 (pha bằng 0 qua sosfiltfilt) để loại bỏ
    nhiễu tần số cực thấp (DC offset, tiếng ù điện 50Hz, gió/rung micro)
    nhưng vẫn giữ nguyên nốt trầm nhất trong dải MIDI 36 (C2 ~ 65.4 Hz).
    """
    if y.size < 32:
        return y
    nyquist = 0.5 * sr
    norm_cutoff = min(0.95, max(1e-4, cutoff_hz / nyquist))
    sos = butter(4, norm_cutoff, btype="highpass", output="sos")
    return sosfiltfilt(sos, y).astype(np.float32)


def estimate_snr_db(y: np.ndarray, frame_length: int = 1024, hop_length: int = 256) -> Tuple[float, float]:
    """
    Ước lượng tỷ lệ tín hiệu trên nhiễu (SNR, đơn vị dB) và mức nhiễu nền (noise_floor_rms)
    từ phân vị năng lượng RMS của các khung thời gian.
    """
    if y.size < frame_length:
        rms_val = float(np.sqrt(np.mean(y ** 2) + 1e-12))
        return 30.0, rms_val * 0.05

    rms = librosa.feature.rms(y=y, frame_length=frame_length, hop_length=hop_length)[0]
    noise_floor = float(np.percentile(rms, 10))
    signal_level = float(np.percentile(rms, 92))
    snr_db = float(20.0 * np.log10((signal_level + 1e-8) / (noise_floor + 1e-8)))
    snr_db = float(np.clip(snr_db, 0.0, 60.0))
    return snr_db, noise_floor


def denoise_audio_adaptive(
    y: np.ndarray,
    sr: int = TARGET_SAMPLE_RATE,
    n_fft: int = 1024,
    hop_length: int = 256,
) -> Tuple[np.ndarray, float, bool]:
    """
    Khử nhiễu phổ tự thích nghi (Adaptive Wiener-like Spectral Gating):
    - Phân biệt nhiễu nền thực sự với đuôi tắt dần của nhạc cụ (như đàn guitar):
      nhiễu nền có độ phẳng phổ cao (`quiet_flatness > 0.12`), còn đuôi nốt nhạc mang tính hài âm
      (độ phẳng phổ rất thấp).
    - Chỉ kích hoạt khử nhiễu khi thực sự có tạp âm nền (noise_floor > 0.008, SNR < 28 dB,
      và quiet_flatness > 0.12), giúp bảo toàn 100% âm sắc phòng thu sạch và lọc tốt âm thu micro.
    - Làm mượt mặt nạ phổ (3x3 uniform filter) để tránh hiện tượng nhiễu "musical noise".
    """
    snr_db, noise_floor = estimate_snr_db(y, frame_length=n_fft, hop_length=hop_length)
    if y.size < n_fft or noise_floor <= 0.008 or snr_db >= 28.0:
        return y, snr_db, False

    stft_mat = librosa.stft(y, n_fft=n_fft, hop_length=hop_length)
    mag = np.abs(stft_mat)
    phase = np.exp(1j * np.angle(stft_mat))

    frame_energy = np.mean(mag ** 2, axis=0)
    n_quiet = max(2, int(0.15 * len(frame_energy)))
    quiet_indices = np.argsort(frame_energy)[:n_quiet]

    flatness = librosa.feature.spectral_flatness(S=mag)[0]
    quiet_flatness = float(np.median(flatness[quiet_indices]))
    if quiet_flatness < 0.12:
        # Khung năng lượng thấp vẫn là đuôi hài âm của nhạc cụ (không phải tạp âm nền)
        return y, max(snr_db, 30.0), False

    noise_profile = np.median(mag[:, quiet_indices], axis=1, keepdims=True)

    # Mặt nạ suy giảm mềm dạng Wiener
    ratio_sq = (noise_profile / (mag + 1e-8)) ** 2
    soft_mask = np.clip(1.0 - 1.35 * ratio_sq, 0.05, 1.0)
    soft_mask = uniform_filter(soft_mask, size=(3, 3))

    cleaned = librosa.istft(mag * soft_mask * phase, hop_length=hop_length, length=len(y))
    cleaned = cleaned.astype(np.float32)

    peak = float(np.max(np.abs(cleaned)))
    if peak > 1e-6:
        cleaned = cleaned / peak

    return cleaned, snr_db, True


def extract_active_segment(
    y: np.ndarray,
    sr: int = TARGET_SAMPLE_RATE,
    frame_length: int = 1024,
    hop_length: int = 256,
    denoised: bool = False,
) -> np.ndarray:
    """
    Cắt khoảng lặng hoặc nhiễu nền rì rầm ở đầu/cuối (Energy-based VAD),
    nhưng luôn bảo toàn phần thân & đuôi tắt dần đặc trưng của nốt nhạc (tối thiểu 0.35s nếu có).
    """
    if y.size < frame_length:
        return y

    if not denoised:
        y_trim, _ = librosa.effects.trim(y, top_db=30)
        y_seg = y_trim if y_trim.size >= max(frame_length, int(0.25 * sr)) else y
    else:
        rms = librosa.feature.rms(y=y, frame_length=frame_length, hop_length=hop_length)[0]
        rms_max = float(np.max(rms))
        if rms_max < 1e-6:
            return y

        noise_floor = float(np.percentile(rms, 10))
        threshold = max(0.04 * rms_max, min(0.25 * rms_max, noise_floor * 1.6))
        active_frames = np.where(rms >= threshold)[0]

        if active_frames.size == 0:
            y_trim, _ = librosa.effects.trim(y, top_db=25)
            y_seg = y_trim if y_trim.size >= frame_length else y
        else:
            # Gom các đoạn hoạt động (nối khe hở nhỏ < 180ms) và chọn đoạn năng lượng lớn nhất
            max_gap_frames = max(1, int(0.18 * sr / hop_length))
            segments = []
            seg_start = int(active_frames[0])
            seg_prev = int(active_frames[0])
            for idx in active_frames[1:]:
                idx_int = int(idx)
                if idx_int - seg_prev <= max_gap_frames:
                    seg_prev = idx_int
                else:
                    segments.append((seg_start, seg_prev))
                    seg_start = idx_int
                    seg_prev = idx_int
            segments.append((seg_start, seg_prev))

            best_seg = max(segments, key=lambda s: float(np.sum(rms[s[0] : s[1] + 1] ** 2)))
            start_sample = max(0, best_seg[0] * hop_length - hop_length)
            end_sample = min(len(y), (best_seg[1] + 1) * hop_length + frame_length)

            min_keep = min(len(y), max(frame_length, int(0.35 * sr)))
            if end_sample - start_sample < min_keep:
                end_sample = min(len(y), start_sample + min_keep)
                start_sample = max(0, end_sample - min_keep)
            y_seg = y[start_sample:end_sample]

    peak = float(np.max(np.abs(y_seg)))
    if peak > 1e-6:
        y_seg = (y_seg / peak).astype(np.float32)

    return y_seg


def detect_dominant_pitch(y: np.ndarray, sr: int = TARGET_SAMPLE_RATE) -> Tuple[Optional[int], Optional[str]]:
    """
    Ước lượng cao độ chủ đạo của nốt đơn bằng thuật toán pYIN (dải MIDI 33..88).
    Trả về (midi_pitch, note_name), hoặc (None, None) nếu không xác định rõ.
    """
    if y.size < 2048:
        return None, None
    try:
        f0, voiced_flag, voiced_prob = librosa.pyin(
            y,
            fmin=float(librosa.midi_to_hz(33)),
            fmax=float(librosa.midi_to_hz(88)),
            sr=sr,
            frame_length=2048,
            hop_length=512,
        )
        valid_mask = voiced_flag & np.isfinite(f0) & (f0 > 0)
        if not np.any(valid_mask):
            return None, None
        # Ưu tiên các khung có xác suất voiced cao
        weights = voiced_prob[valid_mask]
        midi_vals = librosa.hz_to_midi(f0[valid_mask])
        top_mask = weights >= max(0.25, float(np.percentile(weights, 40)))
        chosen = midi_vals[top_mask] if np.any(top_mask) else midi_vals
        pitch = int(np.round(float(np.median(chosen))))
        pitch = int(np.clip(pitch, 21, 108))
        return pitch, midi_to_note_name(pitch)
    except Exception:
        return None, None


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


def clean_audio_for_analysis(
    y: np.ndarray,
    sr: int = TARGET_SAMPLE_RATE,
) -> Tuple[np.ndarray, Dict[str, Any]]:
    """
    Chuỗi làm sạch tín hiệu dùng chung cho cả train (sau augmentation) và suy luận API:
    1) Lọc thông cao 55 Hz loại ù nền/gió micro
    2) Khử nhiễu phổ tự thích nghi (chỉ kích hoạt khi có nhiễu nền)
    3) Cắt vùng âm thanh hoạt động (Energy VAD)
    """
    y_hp = apply_highpass_filter(y, sr=sr, cutoff_hz=55.0)
    y_clean, snr_db, denoised = denoise_audio_adaptive(y_hp, sr=sr)
    y_active = extract_active_segment(y_clean, sr=sr, denoised=denoised)

    warning = None
    if snr_db < 10.0:
        warning = "Âm thanh có nhiều tạp âm nền (SNR thấp); nên thu gần nguồn âm hơn để tăng độ chính xác."
    elif len(y_active) < int(0.15 * sr):
        warning = "Đoạn nốt nhạc quá ngắn (< 0.15s); nên giữ nốt tối thiểu 0.5–2 giây."

    quality_info = {
        "estimated_snr_db": round(snr_db, 2),
        "denoised_applied": denoised,
        "active_duration_seconds": round(float(len(y_active) / sr), 3),
        "audio_quality_warning": warning,
    }
    return y_active, quality_info


def extract_timbre_features(y: np.ndarray, sr: int = TARGET_SAMPLE_RATE) -> np.ndarray:
    """
    Trích xuất vector âm sắc 140 chiều (dùng chung 100% cho train.py và API suy luận):
      - 40 chiều : 20 MFCC (mean, std)
      - 40 chiều : 20 Delta MFCC (mean, std)
      - 14 chiều : 7 Spectral Contrast (mean, std)
      - 12 chiều : Centroid, Bandwidth, Rolloff, Flatness, ZCR, RMS (mean, std)
      - 20 chiều : Âm sắc đầu nốt (Attack 0..250ms) & chênh lệch Sustain - Attack (10 MFCC)
      -  6 chiều : HPSS (tỷ lệ Harmonic / Percussive) + động học đường bao (attack energy, decay slope, crest, attack time)
      -  8 chiều : Tỷ lệ năng lượng 4 dải tần chuẩn hóa (<180, 180-600, 600-2200, >2200 Hz; mean & std)
    """
    y_active, _ = clean_audio_for_analysis(y, sr=sr)

    n_fft = 1024
    hop_length = 256

    S_mag = np.abs(librosa.stft(y_active, n_fft=n_fft, hop_length=hop_length))
    S_pow = S_mag ** 2

    mel_spec = librosa.feature.melspectrogram(S=S_pow, sr=sr)
    mfcc = librosa.feature.mfcc(S=librosa.power_to_db(mel_spec), n_mfcc=20)
    n_frames = mfcc.shape[1]
    delta_width = min(9, n_frames if n_frames % 2 == 1 else n_frames - 1)
    mfcc_delta = librosa.feature.delta(mfcc, width=delta_width) if delta_width >= 3 else np.zeros_like(mfcc)

    spectral_contrast = librosa.feature.spectral_contrast(S=S_mag, sr=sr, n_fft=n_fft)
    centroid = librosa.feature.spectral_centroid(S=S_mag, sr=sr)
    bandwidth = librosa.feature.spectral_bandwidth(S=S_mag, sr=sr)
    rolloff = librosa.feature.spectral_rolloff(S=S_mag, sr=sr)
    flatness = librosa.feature.spectral_flatness(S=S_mag)
    zcr = librosa.feature.zero_crossing_rate(y=y_active, frame_length=n_fft, hop_length=hop_length)
    rms = librosa.feature.rms(S=S_mag, frame_length=n_fft, hop_length=hop_length)

    # --- Đặc trưng Attack (0..250ms đầu) vs Sustain (phần thân sau) ---
    attack_frames = max(1, min(n_frames, int(0.25 * sr / hop_length)))
    if n_frames > attack_frames + 1:
        mfcc_attack = np.mean(mfcc[:10, :attack_frames], axis=1)
        mfcc_sustain = np.mean(mfcc[:10, attack_frames:], axis=1)
    else:
        mid = max(1, n_frames // 2)
        mfcc_attack = np.mean(mfcc[:10, :mid], axis=1)
        mfcc_sustain = np.mean(mfcc[:10, mid:], axis=1) if n_frames > mid else mfcc_attack
    mfcc_sustain_diff = mfcc_sustain - mfcc_attack

    # --- HPSS (Harmonic-Percussive Source Separation) & Envelope Dynamics ---
    H_mag, P_mag = librosa.decompose.hpss(S_mag, kernel_size=15)
    h_energy = float(np.sum(H_mag ** 2))
    p_energy = float(np.sum(P_mag ** 2))
    total_hp = h_energy + p_energy + 1e-12
    harmonic_ratio = h_energy / total_hp
    percussive_ratio = p_energy / total_hp

    rms_1d = rms[0]
    total_rms_energy = float(np.sum(rms_1d ** 2)) + 1e-12
    attack_rms_energy = float(np.sum(rms_1d[:attack_frames] ** 2))
    attack_energy_ratio = attack_rms_energy / total_rms_energy

    if len(rms_1d) >= 3:
        t_axis = np.linspace(0.0, 1.0, len(rms_1d), dtype=np.float32)
        log_rms = np.log(rms_1d + 1e-6)
        decay_slope = float(np.polyfit(t_axis, log_rms, 1)[0])
        attack_time_norm = float(np.argmax(rms_1d) / max(1, len(rms_1d) - 1))
    else:
        decay_slope = 0.0
        attack_time_norm = 0.0

    rms_mean_val = float(np.mean(rms_1d)) + 1e-8
    crest_factor = float(np.log1p(float(np.max(np.abs(y_active))) / rms_mean_val))

    hpss_env_block = np.array(
        [
            harmonic_ratio,
            percussive_ratio,
            attack_energy_ratio,
            decay_slope,
            crest_factor,
            attack_time_norm,
        ],
        dtype=np.float32,
    )

    # --- Tỷ lệ năng lượng 4 dải tần chuẩn hóa ---
    freqs = librosa.fft_frequencies(sr=sr, n_fft=n_fft)
    frame_total_pow = np.sum(S_pow, axis=0) + 1e-12
    band_masks = [
        freqs < 180.0,
        (freqs >= 180.0) & (freqs < 600.0),
        (freqs >= 600.0) & (freqs < 2200.0),
        freqs >= 2200.0,
    ]
    band_means = []
    band_stds = []
    for mask in band_masks:
        ratios = np.sum(S_pow[mask, :], axis=0) / frame_total_pow
        band_means.append(float(np.mean(ratios)))
        band_stds.append(float(np.std(ratios)))
    band_block = np.array(band_means + band_stds, dtype=np.float32)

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
        np.mean(flatness, axis=1),
        np.std(flatness, axis=1),
        np.mean(zcr, axis=1),
        np.std(zcr, axis=1),
        np.mean(rms, axis=1),
        np.std(rms, axis=1),
        mfcc_attack,
        mfcc_sustain_diff,
        hpss_env_block,
        band_block,
    ]
    feat = np.concatenate(blocks).astype(np.float32)
    feat = np.nan_to_num(feat, nan=0.0, posinf=0.0, neginf=0.0)
    assert feat.shape[0] == FEATURE_DIM, f"Expected {FEATURE_DIM} features, got {feat.shape[0]}"
    return feat


def preprocess_and_extract(
    file_bytes: bytes,
    filename: str,
    max_duration: float | None = None,
) -> Tuple[np.ndarray, float]:
    y, sr, duration = validate_and_load_audio(file_bytes, filename, max_duration=max_duration)
    return extract_timbre_features(y, sr), duration


def preprocess_and_analyze_signal(
    file_bytes: bytes,
    filename: str,
    max_duration: float | None = None,
) -> Tuple[np.ndarray, float, Dict[str, Any]]:
    """
    Dùng cho endpoint POST /analyze: vừa trích 140 đặc trưng âm sắc, vừa trả thêm
    thông tin chất lượng âm thanh (SNR, có khử nhiễu không, cảnh báo) và cao độ nốt nhạc.
    """
    y, sr, duration = validate_and_load_audio(file_bytes, filename, max_duration=max_duration)
    y_active, quality_info = clean_audio_for_analysis(y, sr=sr)
    features = extract_timbre_features(y, sr=sr)
    pitch_midi, note_name = detect_dominant_pitch(y_active, sr=sr)
    quality_info["detected_pitch"] = pitch_midi
    quality_info["detected_note_name"] = note_name
    return features, duration, quality_info
