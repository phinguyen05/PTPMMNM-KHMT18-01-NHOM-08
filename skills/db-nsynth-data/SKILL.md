---
name: db-nsynth-data
description: Quy chuẩn lược đồ MySQL, tập con 4 họ nhạc cụ NSynth, chia tập Group Split theo mã nhạc cụ và ghi công bản quyền CC BY 4.0.
---

# Hướng dẫn CSDL & Dữ liệu NSynth (`database/`, `data/`)

## 1. Lược đồ CSDL (`database/migrations/001_init.sql`)
- Bảng `audio_samples`: Dùng đúng tên cột `sample_code`, `instrument_family`, `instrument_code`, `pitch`, `source_name`, `usage_license`, `file_path` (`../app-php/storage/library/<file>.wav`), `public_url` (`/storage/library/<file>.wav`), `status` (`published` | `unpublished`).
- Bảng `analysis_queries` & `search_feedbacks`: Bảo toàn khóa ngoại `ON DELETE CASCADE` / `ON DELETE SET NULL`.

## 2. Quy tắc dữ liệu & Bản quyền
- Chỉ sử dụng 4 họ nhạc cụ: `brass`, `guitar`, `organ`, `string` (dải cao độ MIDI 36–84).
- Khi huấn luyện lại mô hình, bắt buộc chia tập train/test theo `instrument_code` (Group Split) để không rò rỉ nhạc cụ giữa hai tập.
- Luôn ghi công nguồn **Google Magenta NSynth** kèm giấy phép **CC BY 4.0** trong metadata và tài liệu.