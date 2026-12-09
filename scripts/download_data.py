from pathlib import Path
import sys
import tarfile
import urllib.request

ROOT_DIR = Path(__file__).resolve().parent.parent
RAW_DIR = ROOT_DIR / "data" / "raw"

DATASETS = [
    {
        "name": "nsynth-test",
        "filename": "nsynth-test.jsonwav.tar.gz",
        "url": "http://download.magenta.tensorflow.org/datasets/nsynth/nsynth-test.jsonwav.tar.gz",
    },
    {
        "name": "nsynth-valid",
        "filename": "nsynth-valid.jsonwav.tar.gz",
        "url": "http://download.magenta.tensorflow.org/datasets/nsynth/nsynth-valid.jsonwav.tar.gz",
    },
]


def download_file(url: str, dest: Path) -> None:
    tmp_path = dest.with_suffix(dest.suffix + ".part")

    def show_progress(block_num: int, block_size: int, total_size: int) -> None:
        downloaded = block_num * block_size
        mb_done = downloaded / (1024 * 1024)
        if total_size > 0:
            pct = min(100.0, downloaded * 100.0 / total_size)
            mb_total = total_size / (1024 * 1024)
            sys.stdout.write(f"\r  Tien do: {pct:5.1f}% ({mb_done:6.1f} / {mb_total:6.1f} MB)")
        else:
            sys.stdout.write(f"\r  Da tai : {mb_done:6.1f} MB")
        sys.stdout.flush()

    print(f"[Tai ve] {dest.name}")
    try:
        urllib.request.urlretrieve(url, tmp_path, reporthook=show_progress)
        print()
        tmp_path.replace(dest)
    except Exception:
        print()
        if tmp_path.exists():
            tmp_path.unlink()
        raise


def extract_archive(archive_path: Path, target_dir: Path) -> None:
    print(f"[Giai nen] {archive_path.name} -> {target_dir}")
    with tarfile.open(archive_path, "r:gz") as tar:
        tar.extractall(path=target_dir)


def main() -> None:
    RAW_DIR.mkdir(parents=True, exist_ok=True)

    for ds in DATASETS:
        extracted_dir = RAW_DIR / ds["name"]
        archive_path = RAW_DIR / ds["filename"]

        if (extracted_dir / "examples.json").exists():
            print(f"[Bo qua] Da co san: {extracted_dir}")
            continue

        if not archive_path.exists():
            download_file(ds["url"], archive_path)
        else:
            print(f"[Da co] Tim thay file nen: {archive_path}")

        extract_archive(archive_path, RAW_DIR)
        print(f"[Xong] {ds['name']}\n")

    print("Hoan tat! Du lieu NSynth da san sang trong thu muc data/raw/.")


if __name__ == "__main__":
    main()
