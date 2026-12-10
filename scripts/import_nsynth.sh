#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

set -a
[ -f .env ] && source .env
set +a

mysql -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "${DB_USER:-root}" -p"${DB_PASS:-}" < database/migrations/001_init.sql
mysql -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "${DB_USER:-root}" -p"${DB_PASS:-}" "${DB_NAME:-instrument_sound_finder}" < database/seed/001_nsynth_seed.sql
echo "[OK] Đã khởi tạo database và nạp 200 mẫu NSynth."