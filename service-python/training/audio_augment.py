"""
Mô phỏng môi trường thu âm micro thực tế (Data Augmentation & Noisy-Mic Benchmark):
  1. Lọc thông dải mô phỏng micro laptop/điện thoại (Bandpass 100 Hz .. 6800 Hz).
  2. Vang phòng nhẹ (Exponential-decay room impulse response 60..160 ms).
  3. Nhiễu nền thực tế (pha trộn nhiễu hồng 1/f kiểu tiếng quạt/điều hòa + nhiễu trắng nhiệt).
  4. Chèn khoảng nhiễu nền ngắn đầu/cuối (0.1..0.35s) để kiểm chứng năng lực cắt VAD.
"""

import numpy as np
from scipy.signal import butter, fftconvolve, sosfiltfilt


def _generate_pink_noise(n_samples: int, rng: np.random.Generator) -> np.ndarray:
    """Sinh nhiễu hồng (1/f) giống tiếng quạt/máy lạnh/ồn phòng thực tế bằng lọc phổ FFT."""
    white = rng.standard_normal(n_samples).astype(np.float32)
    freqs = np.fft.rfftfreq(n_samples)
    spec = np.fft.rfft(white)
    scale = np.ones_like(freqs, dtype=np.float32)
    scale[1:] = 1.0 / np.sqrt(freqs[1:] + 1e-4)
    pink = np.fft.irfft(spec * scale, n=n_samples).astype(np.float32)
    std = float(np.std(pink)) + 1e-8
    return pink / std


def _apply_mic_bandpass(
    y: np.ndarray,
    sr: int,
    low_hz: float,
    high_hz: float,
) -> np.ndarray:
    nyquist = 0.5 * sr
    low = max(1e-4, min(0.95, low_hz / nyquist))
    high = max(low + 0.02, min(0.95, high_hz / nyquist))
    sos = butter(3, [low, high], btype="bandpass", output="sos")
    return sosfiltfilt(sos, y).astype(np.float32)


def _apply_simple_reverb(
    y: np.ndarray,
    sr: int,
    rt60_sec: float,
    wet_mix: float,
    rng: np.random.Generator,
) -> np.ndarray:
    ir_len = max(64, int(rt60_sec * sr))
    t = np.linspace(0.0, rt60_sec, ir_len, dtype=np.float32)
    decay = np.exp(-6.9 * t / max(0.02, rt60_sec))
    ir = rng.standard_normal(ir_len).astype(np.float32) * decay
    ir[0] = 1.0
    ir = ir / (np.sqrt(np.sum(ir ** 2)) + 1e-8)
    wet = fftconvolve(y, ir, mode="full")[: len(y)].astype(np.float32)
    return ((1.0 - wet_mix) * y + wet_mix * wet).astype(np.float32)


def simulate_real_world_mic(
    y: np.ndarray,
    sr: int,
    rng: np.random.Generator,
    snr_db: float | None = None,
) -> np.ndarray:
    """
    Tạo bản sao giả lập âm thanh thu trực tiếp qua micro ngoài môi trường
    từ tín hiệu studio sạch `y` (mono, 16kHz).
    """
    out = y.astype(np.float32).copy()

    # 1. Mô phỏng đáp tuyến tần số micro (cắt bớt siêu trầm & siêu cao)
    low_hz = float(rng.uniform(85.0, 140.0))
    high_hz = float(rng.uniform(5500.0, 7200.0))
    out = _apply_mic_bandpass(out, sr, low_hz, high_hz)

    # 2. Vang phòng nhẹ
    if rng.random() < 0.85:
        rt60 = float(rng.uniform(0.06, 0.16))
        wet = float(rng.uniform(0.10, 0.25))
        out = _apply_simple_reverb(out, sr, rt60, wet, rng)

    # 3. Giả lập khoảng lệch đầu/cuối khi bấm nút ghi âm trên web
    pad_pre = int(rng.uniform(0.05, 0.25) * sr)
    pad_post = int(rng.uniform(0.05, 0.25) * sr)
    max_len = int(4.8 * sr)
    if len(out) + pad_pre + pad_post > max_len:
        keep_len = max(int(0.8 * sr), max_len - pad_pre - pad_post)
        out = out[:keep_len]
    out = np.concatenate([
        np.zeros(pad_pre, dtype=np.float32),
        out,
        np.zeros(pad_post, dtype=np.float32),
    ])

    # 4. Cộng tạp âm môi trường (70% nhiễu hồng 1/f + 30% nhiễu trắng)
    target_snr = float(snr_db if snr_db is not None else rng.uniform(11.0, 22.0))
    sig_rms = float(np.sqrt(np.mean(y ** 2) + 1e-10))
    noise_rms = sig_rms / (10.0 ** (target_snr / 20.0))

    pink = _generate_pink_noise(len(out), rng)
    white = rng.standard_normal(len(out)).astype(np.float32)
    noise = 0.72 * pink + 0.28 * white
    noise = noise / (float(np.std(noise)) + 1e-8) * noise_rms

    # 5. Thay đổi âm lượng thu (xa/gần micro) rồi chuẩn hóa tránh clipping
    gain = float(rng.uniform(0.55, 1.0))
    mixed = gain * (out + noise)
    peak = float(np.max(np.abs(mixed)))
    if peak > 1.0:
        mixed = mixed / peak

    return mixed.astype(np.float32)
