---
name: python-ml-api
description: Quy chuẩn phát triển dịch vụ phân tích âm sắc Python FastAPI, trích xuất 104 đặc trưng Librosa, phân loại ExtraTrees và đồng bộ chỉ mục Cosine Similarity trong service-python/.
---

# Hướng dẫn dịch vụ Python ML & API (`service-python/`)

## 1. Hợp đồng API bắt buộc (`docs/api-contract.md`)
- `GET /health`: Trả về `status`, `model_loaded`, `indexed_samples`, `max_duration_seconds`, `model_version`.
- `POST /analyze`: Nhận `multipart/form-data` (`file`, `top_k`), trả về `predicted_family`, `confidence`, `probabilities`, `similar_samples`.
- `POST /index/rebuild`: Nhận danh sách mẫu `status = "published"` từ PHP và dựng lại ma trận vector tìm kiếm.

## 2. Tiền xử lý & Đặc trưng âm sắc
- Chuẩn hóa mọi tín hiệu đầu vào về **mono, tần số lấy mẫu 16,000 Hz** (`SAMPLE_RATE = 16000`).
- Từ chối tệp vượt quá `MAX_AUDIO_DURATION_SECONDS` (mặc định `5` giây) với mã lỗi `AUDIO_TOO_LONG` (HTTP 400/422) và tệp hỏng với mã `INVALID_AUDIO`.
- Giữ đồng bộ 100% vector **104 chiều** (MFCC, Delta MFCC, Spectral Centroid, Bandwidth, Rolloff, Flatness, Contrast, ZCR) giữa `training/train.py` và `app/audio_preprocess.py`.

## 3. Tối ưu hiệu năng & Kiểm thử
- Trong `POST /index/rebuild`, luôn tái sử dụng vector đã tính thông qua khóa cache `(sample_id, filename, size, mtime_ns)` và chỉ chạy `librosa` cho tệp mới.
- Mọi thay đổi trong `service-python/app/` phải vượt qua bộ kiểm thử `pytest -v` trong `service-python/tests/`.