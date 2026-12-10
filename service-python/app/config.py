import os
from pathlib import Path

SERVICE_DIR = Path(__file__).resolve().parent.parent
ROOT_DIR = SERVICE_DIR.parent


def _load_root_dotenv() -> None:
    env_file = ROOT_DIR / ".env"
    if not env_file.exists():
        return
    for raw_line in env_file.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        os.environ.setdefault(key.strip(), value.strip().strip('"').strip("'"))


_load_root_dotenv()

ALLOWED_EXTENSIONS = {".wav", ".mp3", ".ogg", ".flac"}
TARGET_SAMPLE_RATE = 16000
FEATURE_DIM = 104
DEFAULT_MODELS_DIR = SERVICE_DIR / "models"


def get_max_audio_duration() -> float:
    return float(os.getenv("MAX_AUDIO_DURATION_SECONDS", "5.0"))


def get_models_dir() -> Path:
    custom = os.getenv("PYTHON_MODELS_DIR")
    return Path(custom) if custom else DEFAULT_MODELS_DIR