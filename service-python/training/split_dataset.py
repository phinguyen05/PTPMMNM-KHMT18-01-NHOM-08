from collections import defaultdict
import csv
import json
from pathlib import Path
import random
import shutil
from typing import Dict, List, Tuple

# --- Đường dẫn thư mục trong dự án ---
ROOT_DIR = Path(__file__).resolve().parent.parent.parent
RAW_DIR = ROOT_DIR / "data" / "raw"
SAMPLE_DIR = ROOT_DIR / "data" / "sample"
LIBRARY_DIR = ROOT_DIR / "app-php" / "storage" / "library"
SEED_SQL_PATH = ROOT_DIR / "database" / "seed" / "001_nsynth_seed.sql"

# --- Cấu hình tập con 6 họ nhạc cụ đơn nguồn thuần nhất & thông tin ghi công ---
# Giữ thuần nhất 1 loại nguồn âm (acoustic hoặc electronic) trên mỗi họ giúp phân tách âm sắc rõ ràng
# và bảo đảm mỗi họ đều có >= 3 nhạc cụ trong nsynth-valid + nsynth-test để Group Split không rò rỉ dữ liệu
TARGET_FAMILY_SOURCES: Dict[str, Tuple[str, ...]] = {
    "bass": ("electronic",),
    "brass": ("acoustic",),
    "guitar": ("acoustic",),
    "keyboard": ("electronic",),
    "organ": ("electronic",),
    "string": ("acoustic",),
}
SOURCE_NAME = "Google Magenta NSynth"
LICENSE_INFO = "CC BY 4.0 (https://creativecommons.org/licenses/by/4.0/)"

RANDOM_SEED = 42
MIN_MIDI_PITCH = 36
MAX_MIDI_PITCH = 84
MAX_TRAIN_PER_FAMILY = 240
MAX_LIBRARY_PER_FAMILY = 50
MAX_TEST_PER_FAMILY = 80
TEST_INSTRUMENT_RATIO = 0.22

NOTE_NAMES = ["C", "C#", "D", "D#", "E", "F", "F#", "G", "G#", "A", "A#", "B"]


def midi_to_note_name(pitch: int) -> str:
    """Đổi số cao độ MIDI (ví dụ 60) sang tên nốt chuẩn (ví dụ 'C4')."""
    octave = (pitch // 12) - 1
    note = NOTE_NAMES[pitch % 12]
    return f"{note}{octave}"


def escape_sql_string(text: str) -> str:
    """Thoát dấu nháy đơn để sinh câu lệnh SQL an toàn."""
    return text.replace("\\", "\\\\").replace("'", "''")


def load_raw_records() -> List[dict]:
    """
    Bước 1: Đọc toàn bộ metadata từ `nsynth-valid` và `nsynth-test`,
    chỉ giữ các mẫu thuộc 7 họ mục tiêu trong dải cao độ MIDI 36..84.
    """
    records_by_key: Dict[str, dict] = {}

    for split_folder in ("nsynth-valid", "nsynth-test"):
        meta_path = RAW_DIR / split_folder / "examples.json"
        if not meta_path.exists():
            continue

        raw_metadata = json.loads(meta_path.read_text(encoding="utf-8"))
        for note_key, info in raw_metadata.items():
            if note_key in records_by_key:
                continue

            family = info.get("instrument_family_str")
            source_type = info.get("instrument_source_str")
            allowed_sources = TARGET_FAMILY_SOURCES.get(family)
            if not allowed_sources or source_type not in allowed_sources:
                continue

            pitch = int(info.get("pitch", 60))
            if not (MIN_MIDI_PITCH <= pitch <= MAX_MIDI_PITCH):
                continue

            wav_path = RAW_DIR / split_folder / "audio" / f"{note_key}.wav"
            if not wav_path.exists():
                continue

            records_by_key[note_key] = {
                "note_key": note_key,
                "raw_rel_path": f"data/raw/{split_folder}/audio/{note_key}.wav",
                "instrument_family": family,
                "instrument_source": source_type,
                "pitch": pitch,
                "note_name": midi_to_note_name(pitch),
                "instrument_code": str(info["instrument_str"]),
                "velocity": int(info.get("velocity", 75)),
                "source_name": SOURCE_NAME,
                "license_info": LICENSE_INFO,
            }

    return [records_by_key[k] for k in sorted(records_by_key)]


def split_by_instrument(records: List[dict], rng: random.Random) -> Tuple[List[dict], List[dict], dict]:
    """
    Bước 2: Tách dữ liệu theo từng mã nhạc cụ (Group Split).
    Nhạc cụ đã chọn vào tập Test sẽ hoàn toàn không xuất hiện trong tập Train.
    """
    grouped: Dict[str, Dict[str, List[dict]]] = defaultdict(lambda: defaultdict(list))
    for record in records:
        grouped[record["instrument_family"]][record["instrument_code"]].append(record)

    train_pool: List[dict] = []
    test_pool: List[dict] = []
    split_audit: dict = {}

    for family in TARGET_FAMILY_SOURCES:
        inst_map = grouped[family]
        all_codes = sorted(inst_map.keys())
        num_test_insts = max(1, min(len(all_codes) - 2, round(len(all_codes) * TEST_INSTRUMENT_RATIO)))

        # Ưu tiên chọn 1 nhạc cụ có nốt Đô (C4 - MIDI 60) và nhiều cao độ vào tập test
        c4_candidates = []
        for code in all_codes:
            pitches = {r["pitch"] for r in inst_map[code]}
            if 60 in pitches and len(pitches) >= 8:
                c4_candidates.append(code)
        rng.shuffle(c4_candidates)

        test_codes = c4_candidates[:1]
        remaining_codes = [c for c in all_codes if c not in test_codes]
        rng.shuffle(remaining_codes)
        while len(test_codes) < num_test_insts and remaining_codes:
            test_codes.append(remaining_codes.pop(0))

        test_codes = sorted(test_codes)
        train_codes = sorted(c for c in all_codes if c not in test_codes)

        split_audit[family] = {
            "train_instruments": train_codes,
            "test_instruments": test_codes,
        }
        for code in train_codes:
            train_pool.extend(inst_map[code])
        for code in test_codes:
            test_pool.extend(inst_map[code])

    return train_pool, test_pool, split_audit


def sample_balanced_records(records: List[dict], limit_per_family: int, rng: random.Random) -> List[dict]:
    """
    Lấy đều tối đa `limit_per_family` mẫu cho mỗi họ nhạc cụ,
    xoay vòng giữa các nhạc cụ và ưu tiên đa dạng cao độ.
    """
    grouped: Dict[str, Dict[str, List[dict]]] = defaultdict(lambda: defaultdict(list))
    for record in records:
        grouped[record["instrument_family"]][record["instrument_code"]].append(record)

    selected: List[dict] = []

    for family in TARGET_FAMILY_SOURCES:
        queues: Dict[str, List[dict]] = {}
        for code in sorted(grouped[family].keys()):
            items = list(grouped[family][code])
            rng.shuffle(items)

            # Đưa các cao độ khác nhau lên đầu hàng đợi trước khi lặp cao độ
            seen_pitches = set()
            unique_pitch_items = []
            extra_items = []
            for item in items:
                if item["pitch"] not in seen_pitches:
                    seen_pitches.add(item["pitch"])
                    unique_pitch_items.append(item)
                else:
                    extra_items.append(item)
            queues[code] = unique_pitch_items + extra_items

        picked_for_family = []
        active_codes = sorted(queues.keys())
        turn = 0
        while len(picked_for_family) < limit_per_family and active_codes:
            code = active_codes[turn % len(active_codes)]
            if queues[code]:
                picked_for_family.append(queues[code].pop(0))
                turn += 1
            else:
                active_codes.remove(code)

        selected.extend(picked_for_family)

    return sorted(selected, key=lambda r: (r["instrument_family"], r["pitch"], r["note_key"]))


def select_demo_cases(test_pool: List[dict]) -> Dict[str, List[dict]]:
    """
    Tuyển chọn 4 tệp mẫu kiểm chứng demo từ tập nhạc cụ chưa có trong tập train:
      - Cặp 1: Cùng nốt Đô (C4 - MIDI 60) trên 2 nhạc cụ thuộc 2 họ khác nhau.
      - Cặp 2: 2 cao độ khác nhau (~1 quãng tám, ví dụ C4 và C5) trên cùng 1 nhạc cụ.
    """
    c4_by_family: Dict[str, dict] = {}
    sorted_by_vel = sorted(test_pool, key=lambda r: (abs(r["velocity"] - 75), r["note_key"]))
    for record in sorted_by_vel:
        if record["pitch"] == 60 and record["instrument_family"] not in c4_by_family:
            c4_by_family[record["instrument_family"]] = record

    preferred_families = ("guitar", "organ", "keyboard", "brass", "reed", "string", "bass")
    pair_same_pitch = [c4_by_family[fam] for fam in preferred_families if fam in c4_by_family][:2]

    notes_by_inst: Dict[str, Dict[int, dict]] = defaultdict(dict)
    for record in sorted_by_vel:
        notes_by_inst[record["instrument_code"]].setdefault(record["pitch"], record)

    pair_diff_pitch: List[dict] = []
    best_score = -1
    for code in sorted(notes_by_inst.keys()):
        pitches = sorted(notes_by_inst[code].keys())
        for i, low_pitch in enumerate(pitches):
            for high_pitch in pitches[i + 1 :]:
                semitone_gap = high_pitch - low_pitch
                if semitone_gap < 7:
                    continue

                family_bonus = 20 if notes_by_inst[code][low_pitch]["instrument_family"] == "guitar" else 0
                c4_bonus = 25 if low_pitch == 60 else 0
                score = 100 - abs(semitone_gap - 12) + c4_bonus + family_bonus

                if score > best_score:
                    best_score = score
                    pair_diff_pitch = [notes_by_inst[code][low_pitch], notes_by_inst[code][high_pitch]]

    return {
        "case1_same_pitch_diff_family": pair_same_pitch,
        "case2_same_instrument_diff_pitch": pair_diff_pitch,
    }


def clear_generated_files(directory: Path) -> None:
    """Xóa tệp sinh cũ nhưng giữ nguyên `.gitkeep` và cấu trúc thư mục con."""
    directory.mkdir(parents=True, exist_ok=True)
    for item in directory.iterdir():
        if item.name == ".gitkeep":
            continue
        if item.is_dir():
            clear_generated_files(item)
        else:
            item.unlink()


def export_library_and_sql(library_items: List[dict]) -> List[dict]:
    """
    Sao chép các tệp thư viện (350 mẫu = 7 họ x 50 mẫu) sang `data/sample/library/`
    và `app-php/storage/library/`, đồng thời sinh SQL seed cho bảng `audio_samples`.
    """
    sample_library_dir = SAMPLE_DIR / "library"
    sample_library_dir.mkdir(parents=True, exist_ok=True)

    sql_lines = [
        "-- Tập lệnh nạp dữ liệu mẫu NSynth (7 họ nhạc cụ) sinh tự động bởi split_dataset.py",
        f"-- Nguồn: {SOURCE_NAME} | Giấy phép: {LICENSE_INFO}",
        "SET NAMES utf8mb4;",
        "",
    ]

    library_entries: List[dict] = []
    for sample_id, record in enumerate(library_items, start=1):
        filename = f"{record['note_key']}.wav"
        source_file = ROOT_DIR / record["raw_rel_path"]

        shutil.copy2(source_file, sample_library_dir / filename)
        shutil.copy2(source_file, LIBRARY_DIR / filename)

        title = f"{record['instrument_family'].capitalize()} {record['note_name']} ({record['instrument_code']})"
        python_rel_path = f"../app-php/storage/library/{filename}"
        public_url = f"/storage/library/{filename}"

        library_entries.append({
            **record,
            "sample_id": sample_id,
            "title": title,
            "file_path": filename,
            "sample_rel_path": f"data/sample/library/{filename}",
            "status": "published",
        })

        sql_lines.append(
            "INSERT INTO audio_samples "
            "(id, sample_code, instrument_family, instrument_code, pitch, source_name, usage_license, file_path, public_url, status) "
            f"VALUES ({sample_id}, '{escape_sql_string(record['note_key'])}', '{record['instrument_family']}', "
            f"'{escape_sql_string(record['instrument_code'])}', {record['pitch']}, "
            f"'{escape_sql_string(SOURCE_NAME)}', '{escape_sql_string(LICENSE_INFO)}', "
            f"'{escape_sql_string(python_rel_path)}', '{escape_sql_string(public_url)}', 'published') "
            "ON DUPLICATE KEY UPDATE sample_code=VALUES(sample_code), instrument_family=VALUES(instrument_family), "
            "instrument_code=VALUES(instrument_code), pitch=VALUES(pitch), source_name=VALUES(source_name), "
            "usage_license=VALUES(usage_license), file_path=VALUES(file_path), public_url=VALUES(public_url), status=VALUES(status);"
        )

    SEED_SQL_PATH.parent.mkdir(parents=True, exist_ok=True)
    SEED_SQL_PATH.write_text("\n".join(sql_lines) + "\n", encoding="utf-8")
    return library_entries


def export_demo_files(demo_cases: Dict[str, List[dict]]) -> Dict[str, List[dict]]:
    """Sao chép 4 tệp demo vào `data/sample/demo/` và ghi tệp mô tả `demo_manifest.json`."""
    demo_dir = SAMPLE_DIR / "demo"
    demo_dir.mkdir(parents=True, exist_ok=True)
    demo_manifest: Dict[str, List[dict]] = {}

    for case_name, items in demo_cases.items():
        prefix = "case1" if "case1" in case_name else "case2"
        demo_manifest[case_name] = []

        for idx, record in enumerate(items, start=1):
            filename = f"{prefix}_{idx}_{record['instrument_family']}_{record['note_name']}_{record['note_key']}.wav"
            shutil.copy2(ROOT_DIR / record["raw_rel_path"], demo_dir / filename)
            demo_manifest[case_name].append({
                **record,
                "demo_file": f"data/sample/demo/{filename}",
            })

    manifest_path = demo_dir / "demo_manifest.json"
    manifest_path.write_text(json.dumps(demo_manifest, ensure_ascii=False, indent=2), encoding="utf-8")
    return demo_manifest


def export_subset_csv(library_entries: List[dict], train_items: List[dict], test_items: List[dict]) -> None:
    """Xuất bảng CSV tổng hợp toàn bộ siêu dữ liệu để dễ tra cứu hoặc đưa vào báo cáo."""
    csv_path = SAMPLE_DIR / "nsynth_subset.csv"
    header = [
        "split", "sample_id", "note_key", "instrument_family",
        "pitch", "note_name", "instrument_code", "source_name", "license_info",
    ]
    with csv_path.open("w", encoding="utf-8", newline="") as f:
        writer = csv.writer(f)
        writer.writerow(header)
        for split_label, group in [("library", library_entries), ("train", train_items), ("test_unseen", test_items)]:
            for item in group:
                writer.writerow([
                    split_label,
                    item.get("sample_id", ""),
                    item["note_key"],
                    item["instrument_family"],
                    item["pitch"],
                    item["note_name"],
                    item["instrument_code"],
                    SOURCE_NAME,
                    LICENSE_INFO,
                ])


def main() -> int:
    rng = random.Random(RANDOM_SEED)

    all_records = load_raw_records()
    if not all_records:
        print("[Lỗi] Không tìm thấy dữ liệu NSynth trong data/raw/. Hãy chạy: python scripts/download_data.py")
        return 1

    train_pool, test_pool, split_audit = split_by_instrument(all_records, rng)
    train_items = sample_balanced_records(train_pool, MAX_TRAIN_PER_FAMILY, rng)
    library_items = sample_balanced_records(train_items, MAX_LIBRARY_PER_FAMILY, rng)
    test_items = sample_balanced_records(test_pool, MAX_TEST_PER_FAMILY, rng)

    train_instruments = {r["instrument_code"] for r in train_items}
    test_instruments = {r["instrument_code"] for r in test_items}
    overlap = train_instruments & test_instruments
    assert len(overlap) == 0, f"Phát hiện rò rỉ dữ liệu: trùng mã nhạc cụ {overlap}"

    clear_generated_files(SAMPLE_DIR)
    clear_generated_files(LIBRARY_DIR)

    library_entries = export_library_and_sql(library_items)
    demo_manifest = export_demo_files(select_demo_cases(test_pool))
    export_subset_csv(library_entries, train_items, test_items)

    families = list(TARGET_FAMILY_SOURCES.keys())
    metadata = {
        "seed": RANDOM_SEED,
        "source_name": SOURCE_NAME,
        "license_info": LICENSE_INFO,
        "families": families,
        "counts": {
            "train_samples": len(train_items),
            "library_published_samples": len(library_entries),
            "unseen_test_samples": len(test_items),
            "train_instruments": len(train_instruments),
            "unseen_test_instruments": len(test_instruments),
            "overlap_instruments": 0,
        },
        "instrument_split": split_audit,
        "demo": demo_manifest,
        "library": library_entries,
        "train": train_items,
        "test": test_items,
    }
    (SAMPLE_DIR / "metadata.json").write_text(json.dumps(metadata, ensure_ascii=False, indent=2), encoding="utf-8")

    print(f"=== HOÀN TẤT CHUẨN BỊ TẬP CON NSYNTH ({len(families)} HỌ NHẠC CỤ) ===")
    print(f"  {len(families)} họ nhạc cụ        : {', '.join(families)}")
    print(f"  Tập huấn luyện      : {len(train_items)} mẫu ({len(train_instruments)} nhạc cụ)")
    print(f"  Kho thư viện (PHP)  : {len(library_entries)} mẫu -> app-php/storage/library/")
    print(f"  Tập kiểm thử lạ     : {len(test_items)} mẫu ({len(test_instruments)} nhạc cụ, trùng train = 0)")
    print(f"  Tệp SQL seed        : {SEED_SQL_PATH.relative_to(ROOT_DIR)}")
    print("  4 tệp demo bảo vệ   : data/sample/demo/")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
