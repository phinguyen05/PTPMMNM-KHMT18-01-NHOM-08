#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

[ -f .env ] || cp .env.example .env

python3 -m venv service-python/.venv
source service-python/.venv/bin/activate
pip install --upgrade pip
pip install -r service-python/requirements.txt

mkdir -p app-php/storage/library app-php/storage/uploads service-python/models
echo "[OK] Hoàn tất cài đặt môi trường Python và thư mục lưu trữ."