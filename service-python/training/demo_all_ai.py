#!/usr/bin/env python3
"""
Script chạy thử nhanh toàn bộ 4 kịch bản AI trên máy cá nhân (không cần bật server riêng):
  1. GET  /health  — kiểm tra 6 họ nhạc cụ, 300 mẫu thư viện, 140 đặc trưng.
  2. POST /analyze — nhận dạng nốt Guitar C4 sạch (nhạc cụ chưa thấy khi train).
  3. POST /analyze — nhận dạng nốt Guitar C4 giả lập thu MICRO phòng học ồn 15 dB + vang phòng.
  4. POST /convert — chuyển giai điệu Twinkle Twinkle sang họ Organ & lưu file nghe thử.

Cách chạy:
    cd c:\\project\\PTPMMNM-KHMT18-01-NHOM-08
    .\\service-python\\.venv\\Scripts\\python.exe -u service-python\\training\\demo_all_ai.py
"""

import io
import json
from pathlib import Path
import sys

import numpy as np
import sklearn.ensemble  # noqa: F401  (nạp sẵn trên main thread cho Windows)
import soundfile as sf
from fastapi.testclient import TestClient

TRAINING_DIR = Path(__file__).resolve().parent
SERVICE_DIR = TRAINING_DIR.parent
ROOT_DIR = SERVICE_DIR.parent
if str(SERVICE_DIR) not in sys.path:
    sys.path.insert(0, str(SERVICE_DIR))
if str(TRAINING_DIR) not in sys.path:
    sys.path.insert(0, str(TRAINING_DIR))

from app.main import app  # noqa: E402
from audio_augment import simulate_real_world_mic  # noqa: E402


def main() -> int:
    demo_wav = ROOT_DIR / "data" / "sample" / "demo" / "case1_1_guitar_C4_guitar_acoustic_014-060-075.wav"
    mel_wav = ROOT_DIR / "data" / "sample" / "demo" / "converted" / "source_twinkle_melody.wav"

    with TestClient(app) as client:
        print("=== 1. GET /health ===")
        r1 = client.get("/health")
        print(json.dumps(r1.json(), indent=2, ensure_ascii=False))

        print("\n=== 2. POST /analyze (Mẫu phòng thu sạch: Guitar C4) ===")
        r2 = client.post(
            "/analyze",
            files={"file": (demo_wav.name, demo_wav.read_bytes(), "audio/wav")},
            data={"top_k": 3},
        )
        print(json.dumps(r2.json(), indent=2, ensure_ascii=False))

        print("\n=== 3. POST /analyze (Giả lập thu MICRO ồn quạt SNR=15dB + vang phòng) ===")
        y, sr = sf.read(demo_wav)
        y_mic = simulate_real_world_mic(y.astype(np.float32), sr, np.random.default_rng(123), snr_db=15.0)
        buf = io.BytesIO()
        sf.write(buf, y_mic, sr, format="WAV")
        r3 = client.post(
            "/analyze",
            files={"file": ("mic_room_guitar.wav", buf.getvalue(), "audio/wav")},
            data={"top_k": 3},
        )
        print(json.dumps(r3.json(), indent=2, ensure_ascii=False))

        print("\n=== 4. POST /convert (Chuyển giai điệu Twinkle Twinkle sang ORGAN) ===")
        r4 = client.post(
            "/convert",
            files={"file": (mel_wav.name, mel_wav.read_bytes(), "audio/wav")},
            data={"target_family": "organ", "response_format": "json"},
        )
        body4 = r4.json()
        b64_len = len(body4.pop("audio_base64", ""))
        body4["audio_base64_preview"] = f"<WAV base64: {b64_len} ký tự (~{b64_len * 3 // 4 // 1024} KB)>"
        print(json.dumps(body4, indent=2, ensure_ascii=False))

    print("\n[OK] Để nghe trực tiếp 6 bản nhạc đã chuyển giai điệu, mở thư mục:")
    print(f"     {ROOT_DIR / 'data' / 'sample' / 'demo' / 'converted'}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
