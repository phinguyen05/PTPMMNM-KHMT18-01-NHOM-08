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
FEATURE_DIM = 140
DEFAULT_MODELS_DIR = SERVICE_DIR / "models"
DEFAULT_LIBRARY_DIR = ROOT_DIR / "app-php" / "storage" / "library"
NOTE_NAMES = ["C", "C#", "D", "D#", "E", "F", "F#", "G", "G#", "A", "A#", "B"]


def midi_to_note_name(pitch: int) -> str:
    octave = (pitch // 12) - 1
    return f"{NOTE_NAMES[pitch % 12]}{octave}"


def get_max_audio_duration() -> float:
    return float(os.getenv("MAX_AUDIO_DURATION_SECONDS", "5.0"))


def get_max_melody_duration() -> float:
    return float(os.getenv("MAX_MELODY_DURATION_SECONDS", "30.0"))


def get_models_dir() -> Path:
    custom = os.getenv("PYTHON_MODELS_DIR")
    return Path(custom) if custom else DEFAULT_MODELS_DIR


def get_library_dir() -> Path:
    custom = os.getenv("AUDIO_LIBRARY_DIR")
    return Path(custom) if custom else DEFAULT_LIBRARY_DIR
