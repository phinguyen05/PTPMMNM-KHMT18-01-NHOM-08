import io
from pathlib import Path

import joblib
import numpy as np
import pytest
import soundfile as sf
from fastapi.testclient import TestClient
from sklearn.linear_model import LogisticRegression
from sklearn.preprocessing import StandardScaler

from app.audio_preprocess import extract_timbre_features
from app.main import app
from app.model_loader import registry


def _make_wav_bytes(
    freq: float,
    duration_sec: float,
    timbre: str = "guitar",
    sr: int = 16000,
) -> bytes:
    t = np.linspace(0, duration_sec, int(sr * duration_sec), endpoint=False, dtype=np.float32)
    if timbre == "guitar":
        # Âm sắc giàu hài âm bậc cao + biên độ tắt dần kiểu gảy dây
        envelope = np.exp(-2.2 * t)
        wave = envelope * (
            0.55 * np.sin(2 * np.pi * freq * t)
            + 0.30 * np.sin(2 * np.pi * 2 * freq * t)
            + 0.20 * np.sin(2 * np.pi * 3 * freq * t)
            + 0.12 * np.sin(2 * np.pi * 4 * freq * t)
        )
    else:
        # Âm sắc sáo: chủ yếu tần số cơ bản + biên độ ngân đều
        wave = 0.85 * np.sin(2 * np.pi * freq * t) + 0.05 * np.sin(2 * np.pi * 2 * freq * t)

    buf = io.BytesIO()
    sf.write(buf, wave.astype(np.float32), sr, format="WAV")
    return buf.getvalue()


@pytest.fixture()
def setup_test_env(tmp_path: Path):
    models_dir = tmp_path / "models"
    models_dir.mkdir(parents=True, exist_ok=True)
    registry.models_dir = models_dir

    wav_guitar = _make_wav_bytes(freq=261.63, duration_sec=1.5, timbre="guitar")
    wav_flute = _make_wav_bytes(freq=523.25, duration_sec=1.5, timbre="flute")

    p_guitar = tmp_path / "guitar_c4.wav"
    p_flute = tmp_path / "flute_c5.wav"
    p_guitar.write_bytes(wav_guitar)
    p_flute.write_bytes(wav_flute)

    y_g, sr = sf.read(io.BytesIO(wav_guitar))
    y_f, _ = sf.read(io.BytesIO(wav_flute))
    X = np.vstack([
        extract_timbre_features(y_g.astype(np.float32), sr),
        extract_timbre_features(y_f.astype(np.float32), sr),
    ])
    y = np.array(["guitar", "flute"])

    scaler = StandardScaler().fit(X)
    clf = LogisticRegression(C=10.0).fit(scaler.transform(X), y)

    joblib.dump(scaler, models_dir / "scaler.joblib")
    joblib.dump(clf, models_dir / "classifier.joblib")

    registry.load_all()
    return {"p_guitar": p_guitar, "p_flute": p_flute, "wav_guitar": wav_guitar}


def test_health_endpoint(setup_test_env):
    with TestClient(app) as client:
        res = client.get("/health")
        assert res.status_code == 200
        assert res.json()["model_loaded"] is True


def test_rebuild_index_and_analyze_valid(setup_test_env):
    with TestClient(app) as client:
        payload = {
            "samples": [
                {
                    "sample_id": 101,
                    "file_path": str(setup_test_env["p_guitar"]),
                    "instrument_family": "guitar",
                    "pitch": 60,
                    "status": "published",
                },
                {
                    "sample_id": 102,
                    "file_path": str(setup_test_env["p_flute"]),
                    "instrument_family": "flute",
                    "pitch": 72,
                    "status": "published",
                },
            ]
        }
        r_idx = client.post("/index/rebuild", json=payload)
        assert r_idx.status_code == 200
        assert r_idx.json()["indexed_count"] == 2

        files = {"file": ("query.wav", setup_test_env["wav_guitar"], "audio/wav")}
        r_ana = client.post("/analyze", files=files, data={"top_k": 2})
        assert r_ana.status_code == 200
        body = r_ana.json()
        assert body["predicted_family"] == "guitar"
        assert body["similar_samples"][0]["sample_id"] == 101

        client.post("/index/rebuild", json={"samples": [payload["samples"][1]]})
        r_ana2 = client.post("/analyze", files=files, data={"top_k": 2})
        returned_ids = [s["sample_id"] for s in r_ana2.json()["similar_samples"]]
        assert 101 not in returned_ids


def test_analyze_rejects_too_long_and_corrupt_audio(setup_test_env):
    long_wav = _make_wav_bytes(freq=440.0, duration_sec=6.2, timbre="guitar")
    with TestClient(app) as client:
        res_long = client.post("/analyze", files={"file": ("too_long.wav", long_wav, "audio/wav")})
        assert res_long.status_code == 422
        assert res_long.json()["error_code"] == "AUDIO_TOO_LONG"

        res_fake = client.post("/analyze", files={"file": ("fake.wav", b"not-audio", "audio/wav")})
        assert res_fake.status_code == 422
        assert res_fake.json()["error_code"] == "INVALID_AUDIO"

        res_empty = client.post("/analyze", files={"file": ("empty.wav", b"", "audio/wav")})
        assert res_empty.status_code == 422
        assert res_empty.json()["error_code"] == "INVALID_AUDIO"