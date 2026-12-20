#!/usr/bin/env python3
"""
Script minh họa thực tế tính năng Chuyển giai điệu sang các họ nhạc cụ khác:
  1. Tạo đoạn giai điệu mẫu "Twinkle Twinkle Little Star" (C4-C4-G4-G4-A4-A4-G4, 7 nốt)
     dạng sóng đầu vào (giả lập tiếng huýt sáo / giai điệu gốc).
  2. Gọi `convert_melody_bytes` chuyển giai điệu này sang 4 họ nhạc cụ khác nhau:
     `guitar`, `brass`, `keyboard`, `string`.
  3. Lưu kết quả ra `data/sample/demo/converted/` để nghe trực tiếp và trình diễn bảo vệ.

Cách chạy:
    service-python/.venv/Scripts/python.exe service-python/training/demo_melody_transfer.py
"""

import io
import json
from pathlib import Path
import sys

import numpy as np
import soundfile as sf

TRAINING_DIR = Path(__file__).resolve().parent
SERVICE_DIR = TRAINING_DIR.parent
ROOT_DIR = SERVICE_DIR.parent
if str(SERVICE_DIR) not in sys.path:
    sys.path.insert(0, str(SERVICE_DIR))

from app.config import TARGET_SAMPLE_RATE, get_library_dir, get_models_dir  # noqa: E402
from app.melody_transfer import convert_melody_bytes  # noqa: E402
from app.model_loader import ModelRegistry  # noqa: E402

OUTPUT_DIR = ROOT_DIR / "data" / "sample" / "demo" / "converted"


def build_twinkle_source_wav(sr: int = TARGET_SAMPLE_RATE) -> bytes:
    """
    Tạo giai điệu 7 nốt đầu bài "Twinkle Twinkle Little Star":
      C4 (60), C4 (60), G4 (67), G4 (67), A4 (69), A4 (69), G4 (67)
    """
    melody = [
        (60, 0.42),
        (60, 0.42),
        (67, 0.42),
        (67, 0.42),
        (69, 0.42),
        (69, 0.42),
        (67, 0.80),
    ]
    gap = np.zeros(int(0.06 * sr), dtype=np.float32)
    chunks = []
    for midi_pitch, dur in melody:
        freq = 440.0 * (2.0 ** ((midi_pitch - 69) / 12.0))
        n = int(dur * sr)
        t = np.linspace(0.0, dur, n, endpoint=False, dtype=np.float32)
        env = np.minimum(1.0, t / 0.02) * np.minimum(1.0, (dur - t) / 0.05)
        wave = env * (0.75 * np.sin(2.0 * np.pi * freq * t) + 0.20 * np.sin(4.0 * np.pi * freq * t))
        chunks.append(wave.astype(np.float32))
        chunks.append(gap)

    full_wave = np.concatenate(chunks)
    buf = io.BytesIO()
    sf.write(buf, full_wave, sr, format="WAV", subtype="PCM_16")
    return buf.getvalue()


def main() -> int:
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)
    registry = ModelRegistry(get_models_dir())
    registry.load_all()

    source_bytes = build_twinkle_source_wav()
    source_path = OUTPUT_DIR / "source_twinkle_melody.wav"
    source_path.write_bytes(source_bytes)
    print(f"[OK] Đã tạo giai điệu nguồn: {source_path.relative_to(ROOT_DIR)}")

    target_families = ["guitar", "brass", "keyboard", "string", "organ", "bass"]
    summary = {}
    for fam in target_families:
        wav_bytes, info = convert_melody_bytes(
            file_bytes=source_bytes,
            filename=source_path.name,
            target_family=fam,
            registry=registry,
            library_dir=get_library_dir(),
        )
        out_file = OUTPUT_DIR / f"twinkle_as_{fam}.wav"
        out_file.write_bytes(wav_bytes)
        note_seq = " -> ".join(n["note_name"] for n in info["notes"])
        summary[fam] = {
            "output_file": str(out_file.relative_to(ROOT_DIR)),
            "note_count": info["note_count"],
            "notes_detected": note_seq,
            "synthesis_stats": info["synthesis_stats"],
        }
        print(f"  [{fam:8s}] -> {out_file.name} | {info['note_count']} nốt: {note_seq}")

    (OUTPUT_DIR / "conversion_demo_manifest.json").write_text(
        json.dumps(summary, ensure_ascii=False, indent=2),
        encoding="utf-8",
    )
    print(f"[OK] Đã lưu manifest tại: {(OUTPUT_DIR / 'conversion_demo_manifest.json').relative_to(ROOT_DIR)}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
