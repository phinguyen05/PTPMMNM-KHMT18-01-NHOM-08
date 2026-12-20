import base64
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
    noise_level: float = 0.0,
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

    if noise_level > 0.0:
        rng = np.random.default_rng(7)
        wave = wave + noise_level * rng.standard_normal(len(wave)).astype(np.float32)

    buf = io.BytesIO()
    sf.write(buf, wave.astype(np.float32), sr, format="WAV")
    return buf.getvalue()


def _make_melody_wav_bytes(sr: int = 16000) -> bytes:
    """Tạo đoạn giai điệu 3 nốt rõ ràng: C4 (60) -> E4 (64) -> G4 (67)."""
    notes = [(261.63, 0.35), (329.63, 0.35), (392.00, 0.40)]
    gap = np.zeros(int(0.06 * sr), dtype=np.float32)
    parts = []
    for freq, dur in notes:
        t = np.linspace(0, dur, int(sr * dur), endpoint=False, dtype=np.float32)
        env = np.minimum(1.0, t / 0.02) * np.minimum(1.0, (dur - t) / 0.04)
        parts.append((env * 0.8 * np.sin(2 * np.pi * freq * t)).astype(np.float32))
        parts.append(gap)
    full = np.concatenate(parts)
    buf = io.BytesIO()
    sf.write(buf, full, sr, format="WAV")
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
    return {
        "tmp_path": tmp_path,
        "p_guitar": p_guitar,
        "p_flute": p_flute,
        "wav_guitar": wav_guitar,
    }


def test_health_endpoint(setup_test_env):
    with TestClient(app) as client:
        res = client.get("/health")
        assert res.status_code == 200
        body = res.json()
        assert body["model_loaded"] is True
        assert body["feature_dim"] == 140
        assert set(body["supported_families"]) == {"flute", "guitar"}
        assert isinstance(body["max_melody_duration_seconds"], (int, float))
        assert body["max_melody_duration_seconds"] > 0
        assert isinstance(body["model_version"], str) and body["model_version"]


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
        assert body["detected_pitch"] == 60
        assert body["detected_note_name"] == "C4"
        assert "estimated_snr_db" in body
        assert set(body["probabilities"].keys()) == {"flute", "guitar"}
        assert isinstance(body["low_confidence"], bool)
        assert "audio_quality_warning" in body

        client.post("/index/rebuild", json={"samples": [payload["samples"][1]]})
        r_ana2 = client.post("/analyze", files=files, data={"top_k": 2})
        returned_ids = [s["sample_id"] for s in r_ana2.json()["similar_samples"]]
        assert 101 not in returned_ids


def test_analyze_noisy_mic_audio_still_predicts(setup_test_env):
    noisy_guitar = _make_wav_bytes(freq=261.63, duration_sec=1.5, timbre="guitar", noise_level=0.04)
    with TestClient(app) as client:
        res = client.post(
            "/analyze",
            files={"file": ("mic_recording.wav", noisy_guitar, "audio/wav")},
            data={"top_k": 2},
        )
        assert res.status_code == 200
        body = res.json()
        assert body["predicted_family"] == "guitar"
        assert body["denoised_applied"] is True


def test_convert_melody_endpoint(setup_test_env, monkeypatch):
    monkeypatch.setenv("AUDIO_LIBRARY_DIR", str(setup_test_env["tmp_path"]))
    # Đặt tên file theo quy ước NSynth trong thư mục tạm để melody_transfer tìm thấy
    lib_guitar = setup_test_env["tmp_path"] / "guitar_acoustic_001-060-075.wav"
    lib_guitar.write_bytes(setup_test_env["wav_guitar"])

    melody_wav = _make_melody_wav_bytes()
    with TestClient(app) as client:
        res_json = client.post(
            "/convert",
            files={"file": ("melody.wav", melody_wav, "audio/wav")},
            data={"target_family": "guitar", "response_format": "json"},
        )
        assert res_json.status_code == 200
        body = res_json.json()
        assert body["target_family"] == "guitar"
        assert body["note_count"] >= 3
        decoded = base64.b64decode(body["audio_base64"])
        out_wave, out_sr = sf.read(io.BytesIO(decoded))
        assert out_sr == 16000
        assert len(out_wave) > 8000

        res_wav = client.post(
            "/convert",
            files={"file": ("melody.wav", melody_wav, "audio/wav")},
            data={"target_family": "guitar", "response_format": "wav"},
        )
        assert res_wav.status_code == 200
        assert res_wav.headers["content-type"] == "audio/wav"
        assert res_wav.headers["content-disposition"] == 'attachment; filename="converted_guitar.wav"'
        assert int(res_wav.headers["x-note-count"]) >= 3
        assert res_wav.headers["x-target-family"] == "guitar"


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

        # top_k ngoài khoảng [1, 50]
        valid_wav = setup_test_env["wav_guitar"]
        r_k0 = client.post("/analyze", files={"file": ("q.wav", valid_wav, "audio/wav")}, data={"top_k": 0})
        assert r_k0.status_code == 422
        r_k51 = client.post("/analyze", files={"file": ("q.wav", valid_wav, "audio/wav")}, data={"top_k": 51})
        assert r_k51.status_code == 422


def test_analyze_low_confidence_sets_warning(setup_test_env, monkeypatch):
    # Bộ test chỉ có 2 lớp nên confidence luôn >= 0.5; nâng ngưỡng để kiểm tra nhánh < LOW_CONFIDENCE_THRESHOLD
    monkeypatch.setattr("app.main.LOW_CONFIDENCE_THRESHOLD", 1.01)
    with TestClient(app) as client:
        res = client.post(
            "/analyze",
            files={"file": ("query.wav", setup_test_env["wav_guitar"], "audio/wav")},
            data={"top_k": 1},
        )
        assert res.status_code == 200
        body = res.json()
        assert body["low_confidence"] is True
        assert body["audio_quality_warning"]


def test_convert_rejects_invalid_inputs(setup_test_env, monkeypatch):
    monkeypatch.setenv("AUDIO_LIBRARY_DIR", str(setup_test_env["tmp_path"]))
    monkeypatch.setenv("MAX_MELODY_DURATION_SECONDS", "2.0")
    lib_guitar = setup_test_env["tmp_path"] / "guitar_acoustic_001-060-075.wav"
    lib_guitar.write_bytes(setup_test_env["wav_guitar"])

    melody_wav = _make_melody_wav_bytes()
    too_long_wav = _make_wav_bytes(freq=261.63, duration_sec=2.6, timbre="guitar")
    silence_buf = io.BytesIO()
    sf.write(silence_buf, np.zeros(16000, dtype=np.float32), 16000, format="WAV")

    with TestClient(app) as client:
        # Sai response_format
        r_fmt = client.post(
            "/convert",
            files={"file": ("melody.wav", melody_wav, "audio/wav")},
            data={"target_family": "guitar", "response_format": "mp3"},
        )
        assert r_fmt.status_code == 400
        assert r_fmt.json()["error_code"] == "INVALID_RESPONSE_FORMAT"

        # Sai target_family
        r_fam = client.post(
            "/convert",
            files={"file": ("melody.wav", melody_wav, "audio/wav")},
            data={"target_family": "violin", "response_format": "json"},
        )
        assert r_fam.status_code == 400
        assert r_fam.json()["error_code"] == "UNSUPPORTED_TARGET_FAMILY"

        # Đuôi tệp không hỗ trợ (vd: .webm từ micro trình duyệt)
        r_ext = client.post(
            "/convert",
            files={"file": ("melody.webm", melody_wav, "audio/webm")},
            data={"target_family": "guitar"},
        )
        assert r_ext.status_code == 400
        assert r_ext.json()["error_code"] == "UNSUPPORTED_FORMAT"

        # Tệp hỏng
        r_corrupt = client.post(
            "/convert",
            files={"file": ("fake.wav", b"not-audio", "audio/wav")},
            data={"target_family": "guitar"},
        )
        assert r_corrupt.status_code == 422
        assert r_corrupt.json()["error_code"] == "INVALID_AUDIO"

        # Vượt giới hạn thời lượng giai điệu
        r_long = client.post(
            "/convert",
            files={"file": ("long.wav", too_long_wav, "audio/wav")},
            data={"target_family": "guitar"},
        )
        assert r_long.status_code == 422
        assert r_long.json()["error_code"] == "AUDIO_TOO_LONG"

        # Im lặng hoàn toàn -> INVALID_AUDIO hoặc NO_MELODY_DETECTED
        r_silent = client.post(
            "/convert",
            files={"file": ("silent.wav", silence_buf.getvalue(), "audio/wav")},
            data={"target_family": "guitar"},
        )
        assert r_silent.status_code == 422
        assert r_silent.json()["error_code"] in {"INVALID_AUDIO", "NO_MELODY_DETECTED"}


def test_convert_respects_rebuilt_index_status(setup_test_env, monkeypatch):
    monkeypatch.setenv("AUDIO_LIBRARY_DIR", str(setup_test_env["tmp_path"]))
    # Đặt file guitar trên đĩa, nhưng rebuild chỉ mục chỉ giữ flute (" Published ")
    lib_guitar = setup_test_env["tmp_path"] / "guitar_acoustic_001-060-075.wav"
    lib_guitar.write_bytes(setup_test_env["wav_guitar"])

    melody_wav = _make_melody_wav_bytes()
    with TestClient(app) as client:
        r_idx = client.post(
            "/index/rebuild",
            json={
                "samples": [
                    {
                        "sample_id": 201,
                        "file_path": str(setup_test_env["p_guitar"]),
                        "instrument_family": "guitar",
                        "pitch": 60,
                        "status": "removed",
                    },
                    {
                        "sample_id": 202,
                        "file_path": str(setup_test_env["p_flute"]),
                        "instrument_family": "flute",
                        "pitch": 72,
                        "status": " Published ",
                    },
                ]
            },
        )
        assert r_idx.status_code == 200
        assert r_idx.json()["indexed_count"] == 1
        assert r_idx.json()["skipped_count"] == 1

        r_blocked = client.post(
            "/convert",
            files={"file": ("melody.wav", melody_wav, "audio/wav")},
            data={"target_family": "guitar"},
        )
        assert r_blocked.status_code == 400
        assert r_blocked.json()["error_code"] == "UNSUPPORTED_TARGET_FAMILY"
