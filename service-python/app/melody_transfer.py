"""
Chuyển đổi giai điệu của cùng 1 đoạn nhạc/bài hát sang các họ nhạc cụ khác nhau
(Melody-to-Instrument / Timbre Transfer) hoàn toàn bằng Python + kho mẫu NSynth của dự án.

Quy trình 2 giai đoạn:
  Giai đoạn 1 — Trích xuất giai điệu thành chuỗi nốt MIDI (`extract_melody_notes`):
    1. Tiền xử lý tín hiệu (mono 16kHz, lọc thông cao 55Hz, khử nhiễu tự thích nghi).
    2. Ước lượng đường tần số cơ bản F0(t) bằng thuật toán xác suất pYIN (`librosa.pyin`),
       trong dải MIDI 36..84 (C2..C6).
    3. Phát hiện biên bắt đầu nốt mới (Onset Detection via Spectral Flux) & làm mượt trung vị
       (Median Filter) để loại bỏ rung/nhiễu cao độ tức thời.
    4. Phân đoạn chuỗi khung F0 thành danh sách sự kiện nốt rời rạc:
       `NoteEvent(start_sec, duration_sec, midi_pitch, note_name, velocity)`.

  Giai đoạn 2 — Tổng hợp lại giai điệu bằng họ nhạc cụ đích (`synthesize_melody_with_family`):
    1. Tra bảng mẫu âm thanh của `target_family` từ thư viện NSynth (`app-php/storage/library/`).
    2. Với từng nốt: chọn mẫu có cao độ MIDI gần nhất (ưu tiên khớp đúng 0 bán cung),
       dịch cao độ bằng `librosa.effects.pitch_shift` (có cache) nếu chênh lệch bán cung != 0.
    3. Cắt/đệm theo thời lượng nốt, áp đường bao ADSR mềm (fade-in 12ms, fade-out 65ms)
       và nhân theo cường độ `velocity`.
    4. Cộng chồng (Overlap-Add) vào bộ đệm sóng đầu ra và chuẩn hóa biên độ -1 dBFS.
"""

from dataclasses import asdict, dataclass
import io
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

import librosa
import numpy as np
from scipy.ndimage import median_filter
import soundfile as sf

from .audio_preprocess import (
    AudioValidationError,
    apply_highpass_filter,
    denoise_audio_adaptive,
    validate_and_load_audio,
)
from .config import (
    TARGET_SAMPLE_RATE,
    get_library_dir,
    get_max_melody_duration,
    midi_to_note_name,
)
from .model_loader import ModelRegistry


@dataclass
class NoteEvent:
    start_sec: float
    duration_sec: float
    midi_pitch: int
    note_name: str
    velocity: float


def extract_melody_notes(
    y: np.ndarray,
    sr: int = TARGET_SAMPLE_RATE,
    min_midi: int = 36,
    max_midi: int = 84,
    min_note_duration: float = 0.08,
) -> List[NoteEvent]:
    """
    Trích xuất chuỗi nốt giai điệu từ sóng âm đơn âm / giai điệu chính bằng:
      pYIN (F0 tracking) + Spectral Flux Onset Detection + Median Smoothing + Segmentation.
    """
    hop_length = 256
    frame_length = 2048
    frame_dur = hop_length / float(sr)

    y_hp = apply_highpass_filter(y, sr=sr, cutoff_hz=55.0)
    y_clean, _, _ = denoise_audio_adaptive(y_hp, sr=sr)

    # 1. Đường năng lượng RMS & ngưỡng có tiếng
    rms = librosa.feature.rms(y=y_clean, frame_length=frame_length, hop_length=hop_length)[0]
    rms_max = float(np.max(rms)) if rms.size else 0.0
    if rms_max < 1e-5:
        return []
    # Ngưỡng năng lượng có tiếng: chặn trần ở 20% rms_max để không bị lọc mất giai điệu chơi liên tục
    rms_thresh = min(0.20 * rms_max, max(0.04 * rms_max, float(np.percentile(rms, 5)) * 1.4))

    # 2. Theo dõi cao độ F0 bằng pYIN
    f0, voiced_flag, voiced_prob = librosa.pyin(
        y_clean,
        fmin=float(librosa.midi_to_hz(min_midi)),
        fmax=float(librosa.midi_to_hz(max_midi)),
        sr=sr,
        frame_length=frame_length,
        hop_length=hop_length,
    )

    n_frames = len(f0)
    midi_track = np.full(n_frames, -1, dtype=np.int32)
    valid_mask = (
        voiced_flag
        & np.isfinite(f0)
        & (f0 > 0)
        & (voiced_prob >= 0.15)
        & (rms[:n_frames] >= rms_thresh)
    )
    if np.any(valid_mask):
        raw_midi = np.round(librosa.hz_to_midi(f0[valid_mask])).astype(np.int32)
        midi_track[valid_mask] = np.clip(raw_midi, min_midi, max_midi)

    # 3. Lọc trung vị (cửa sổ 5 khung ~ 80ms) chỉ trên các đoạn có tiếng để loại gai cao độ
    smoothed = midi_track.copy()
    i = 0
    while i < n_frames:
        if smoothed[i] < 0:
            i += 1
            continue
        j = i
        while j < n_frames and smoothed[j] >= 0:
            j += 1
        if j - i >= 5:
            smoothed[i:j] = median_filter(smoothed[i:j], size=5, mode="nearest")
        i = j

    # 4. Phát hiện các thời điểm gõ/chuyển nốt (Onset Detection) để tách 2 nốt trùng cao độ liên tiếp
    onset_frames = set(
        int(x)
        for x in librosa.onset.onset_detect(
            y=y_clean,
            sr=sr,
            hop_length=hop_length,
            backtrack=False,
            delta=0.35,
            wait=max(4, int(0.18 / frame_dur)),
        )
    )

    # 5. Phân đoạn thành danh sách NoteEvent
    raw_events: List[NoteEvent] = []
    cur_start: Optional[int] = None
    cur_pitch: int = -1

    def _flush_note(start_f: int, end_f: int, pitch: int) -> None:
        dur = (end_f - start_f) * frame_dur
        if pitch < 0 or dur < min_note_duration:
            return
        seg_rms = rms[start_f : min(end_f, len(rms))]
        vel = float(np.clip(np.mean(seg_rms) / (rms_max + 1e-8), 0.25, 1.0)) if seg_rms.size else 0.7
        raw_events.append(
            NoteEvent(
                start_sec=round(start_f * frame_dur, 4),
                duration_sec=round(dur, 4),
                midi_pitch=int(pitch),
                note_name=midi_to_note_name(int(pitch)),
                velocity=round(vel, 3),
            )
        )

    for idx in range(n_frames):
        p = int(smoothed[idx])
        is_onset = idx in onset_frames and cur_start is not None and (idx - cur_start) * frame_dur >= min_note_duration
        if p < 0:
            if cur_start is not None:
                _flush_note(cur_start, idx, cur_pitch)
                cur_start = None
                cur_pitch = -1
        elif cur_start is None:
            cur_start = idx
            cur_pitch = p
        elif p != cur_pitch or is_onset:
            _flush_note(cur_start, idx, cur_pitch)
            cur_start = idx
            cur_pitch = p

    if cur_start is not None:
        _flush_note(cur_start, n_frames, cur_pitch)

    return raw_events


def _collect_family_samples(
    target_family: str,
    registry: Optional[ModelRegistry] = None,
    library_dir: Optional[Path] = None,
) -> Dict[int, Path]:
    """
    Xây bảng ánh xạ `{midi_pitch: wav_path}` cho `target_family` từ chỉ mục `registry`
    và thư mục thư viện mẫu (`app-php/storage/library/`).
    """
    lib_dir = library_dir or get_library_dir()
    pitch_to_path: Dict[int, Path] = {}
    blocked_names = set()
    family_norm = target_family.strip().lower()

    # Ưu tiên lấy từ metadata đang nạp trong ModelRegistry
    if registry is not None:
        with registry._lock:
            for meta in registry.index_metadata:
                if str(meta.get("instrument_family", "")).strip().lower() != family_norm:
                    continue
                fp = meta.get("file_path")
                if str(meta.get("status", "published")).strip().lower() != "published":
                    if fp:
                        blocked_names.add(Path(str(fp)).name.lower())
                    continue
                pitch = meta.get("pitch")
                if pitch is None or not fp:
                    continue
                candidate = Path(str(fp))
                if not candidate.is_absolute():
                    candidate = lib_dir / candidate.name
                if candidate.exists() and int(pitch) not in pitch_to_path:
                    pitch_to_path[int(pitch)] = candidate

    # Fallback: quét trực tiếp thư mục library theo tên tệp chuẩn NSynth `<family>_<source>_<id>-<pitch>-<vel>.wav`
    allow_fallback = (registry is None) or (not getattr(registry, "has_index", False))
    if not pitch_to_path and allow_fallback and lib_dir.exists():
        for wav in sorted(lib_dir.glob(f"{family_norm}_*.wav")):
            if wav.name.lower() in blocked_names:
                continue
            parts = wav.stem.split("-")
            if len(parts) >= 2 and parts[-2].isdigit():
                pitch = int(parts[-2])
                pitch_to_path.setdefault(pitch, wav)

    return pitch_to_path


def _load_trimmed_note_sample(path: Path, sr: int) -> np.ndarray:
    y, orig_sr = sf.read(path, always_2d=False)
    if y.ndim > 1:
        y = np.mean(y, axis=-1)
    y = y.astype(np.float32)
    if orig_sr != sr:
        y = librosa.resample(y, orig_sr=orig_sr, target_sr=sr)
    # Cắt khoảng lặng đầu để nốt phát đúng nhịp onset
    y_trim, _ = librosa.effects.trim(y, top_db=35)
    if y_trim.size >= int(0.1 * sr):
        y = y_trim
    peak = float(np.max(np.abs(y)))
    if peak > 1e-6:
        y = y / peak
    return y.astype(np.float32)


def _apply_adsr_envelope(note_wave: np.ndarray, target_len: int, sr: int) -> np.ndarray:
    """Cắt/đệm mẫu về `target_len` và áp đường bao fade-in / release mềm chống tiếng click."""
    release_len = min(int(0.065 * sr), max(32, target_len // 3))
    render_len = target_len + release_len

    if len(note_wave) >= render_len:
        seg = note_wave[:render_len].copy()
    else:
        seg = np.pad(note_wave, (0, render_len - len(note_wave)), mode="constant")

    fade_in = min(int(0.012 * sr), max(8, len(seg) // 6))
    if fade_in > 1:
        seg[:fade_in] *= np.linspace(0.0, 1.0, fade_in, dtype=np.float32)

    if release_len > 1:
        seg[-release_len:] *= np.linspace(1.0, 0.0, release_len, dtype=np.float32)

    return seg


def synthesize_melody_with_family(
    notes: List[NoteEvent],
    target_family: str,
    total_duration: float,
    sr: int = TARGET_SAMPLE_RATE,
    registry: Optional[ModelRegistry] = None,
    library_dir: Optional[Path] = None,
) -> Tuple[np.ndarray, Dict[str, Any]]:
    """
    Tổng hợp lại danh sách nốt `notes` bằng âm sắc của `target_family`
    bằng kỹ thuật ghép mẫu theo cao độ gần nhất + Pitch Shifting (cached) + Overlap-Add.
    """
    pitch_map = _collect_family_samples(target_family, registry=registry, library_dir=library_dir)
    if not pitch_map:
        raise AudioValidationError(
            error_code="UNSUPPORTED_TARGET_FAMILY",
            message=f"Không tìm thấy mẫu thư viện cho họ nhạc cụ đích '{target_family}'.",
            status_code=400,
        )

    available_pitches = sorted(pitch_map.keys())
    raw_cache: Dict[Path, np.ndarray] = {}
    shifted_cache: Dict[Tuple[Path, int], np.ndarray] = {}

    release_pad = int(0.25 * sr)
    max_note_end = max((n.start_sec + n.duration_sec for n in notes), default=total_duration)
    out_len = max(int(max(total_duration, max_note_end) * sr) + release_pad, int(0.5 * sr))
    out_buffer = np.zeros(out_len, dtype=np.float32)

    exact_pitch_hits = 0
    shifted_notes = 0

    for note in notes:
        nearest_pitch = min(available_pitches, key=lambda p: abs(p - note.midi_pitch))
        semitone_shift = note.midi_pitch - nearest_pitch
        sample_path = pitch_map[nearest_pitch]

        if sample_path not in raw_cache:
            raw_cache[sample_path] = _load_trimmed_note_sample(sample_path, sr=sr)

        cache_key = (sample_path, semitone_shift)
        if cache_key not in shifted_cache:
            base_wave = raw_cache[sample_path]
            if semitone_shift == 0:
                shifted_cache[cache_key] = base_wave
            else:
                # Giới hạn dịch cao độ trong +-12 bán cung để không bị méo âm sắc
                clamped_shift = int(np.clip(semitone_shift, -12, 12))
                shifted_cache[cache_key] = librosa.effects.pitch_shift(
                    base_wave, sr=sr, n_steps=float(clamped_shift)
                ).astype(np.float32)

        if semitone_shift == 0:
            exact_pitch_hits += 1
        else:
            shifted_notes += 1

        target_len = max(int(0.06 * sr), int(note.duration_sec * sr))
        shaped = _apply_adsr_envelope(shifted_cache[cache_key], target_len=target_len, sr=sr) * float(note.velocity)

        start_idx = max(0, int(note.start_sec * sr))
        end_idx = start_idx + len(shaped)
        if end_idx > len(out_buffer):
            out_buffer = np.pad(out_buffer, (0, end_idx - len(out_buffer)), mode="constant")
        out_buffer[start_idx:end_idx] += shaped

    # Chuẩn hóa biên độ -1 dBFS (~0.89) để tránh vỡ tiếng khi nhiều nốt chồng đuôi release
    peak = float(np.max(np.abs(out_buffer)))
    if peak > 1e-6:
        out_buffer = (out_buffer / peak * 0.89).astype(np.float32)

    stats = {
        "available_library_pitches": len(available_pitches),
        "exact_pitch_hits": exact_pitch_hits,
        "pitch_shifted_notes": shifted_notes,
    }
    return out_buffer, stats


def convert_melody_bytes(
    file_bytes: bytes,
    filename: str,
    target_family: str,
    registry: Optional[ModelRegistry] = None,
    library_dir: Optional[Path] = None,
    max_duration: Optional[float] = None,
) -> Tuple[bytes, Dict[str, Any]]:
    """
    Luồng hoàn chỉnh cho endpoint POST /convert:
      file âm thanh đầu vào -> tách chuỗi nốt MIDI -> tổng hợp WAV bằng `target_family`.
    """
    limit = max_duration if max_duration is not None else get_max_melody_duration()
    y, sr, duration = validate_and_load_audio(file_bytes, filename, max_duration=limit)

    notes = extract_melody_notes(y, sr=sr)
    if not notes:
        raise AudioValidationError(
            error_code="NO_MELODY_DETECTED",
            message="Không phát hiện được giai điệu nốt nhạc rõ ràng trong tệp âm thanh đầu vào.",
            status_code=422,
        )

    out_wave, synth_stats = synthesize_melody_with_family(
        notes=notes,
        target_family=target_family,
        total_duration=duration,
        sr=sr,
        registry=registry,
        library_dir=library_dir,
    )

    wav_buf = io.BytesIO()
    sf.write(wav_buf, out_wave, sr, format="WAV", subtype="PCM_16")
    wav_bytes = wav_buf.getvalue()

    info = {
        "target_family": target_family.strip().lower(),
        "sample_rate": sr,
        "input_duration_seconds": round(duration, 3),
        "output_duration_seconds": round(len(out_wave) / float(sr), 3),
        "note_count": len(notes),
        "notes": [asdict(n) for n in notes],
        "synthesis_stats": synth_stats,
    }
    return wav_bytes, info
