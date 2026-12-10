# Hợp đồng giao tiếp API (PHP <-> Python Service)

- **Base URL:** `[http://127.0.0.1:8000](http://127.0.0.1:8000)`
- **Timeout khuyến nghị phía PHP:** `15` giây (`PYTHON_TIMEOUT_SECONDS=15`)
- **Giới hạn thời lượng âm thanh mặc định:** `5` giây (`MAX_AUDIO_DURATION_SECONDS=5`)

---

## 1. Kiểm tra trạng thái dịch vụ (`GET /health`)

- **Request:** `GET /health`
- **Response `200 OK`:**
```json
{
  "status": "ok",
  "model_loaded": true,
  "indexed_samples": 120,
  "max_duration_seconds": 5.0,
  "model_version": "nsynth-timbre-v1"
}
```

---

## 2. Nhận dạng họ nhạc cụ & tìm mẫu âm sắc gần nhất (`POST /analyze`)

- **Request:** `POST /analyze` (`Content-Type: multipart/form-data`)
  - `file` (bắt buộc): Tệp âm thanh nốt đơn (`.wav`, `.mp3`, `.ogg`, `.flac`), tối đa `5` giây.
  - `top_k` (tùy chọn, mặc định `5`): Số lượng mẫu tương tự nhất cần trả về.

- **Response `200 OK`:**
```json
{
  "predicted_family": "guitar",
  "confidence": 0.9142,
  "probabilities": {
    "guitar": 0.9142,
    "flute": 0.0310,
    "keyboard": 0.0250,
    "string": 0.0178,
    "brass": 0.0120
  },
  "duration_seconds": 3.85,
  "similar_samples": [
    {
      "sample_id": 14,
      "instrument_family": "guitar",
      "pitch": 60,
      "similarity_score": 0.9631
    },
    {
      "sample_id": 27,
      "instrument_family": "guitar",
      "pitch": 64,
      "similarity_score": 0.9410
    }
  ]
}
```

- **Response lỗi (`400 Bad Request` / `422 Unprocessable Entity` / `503 Service Unavailable`):**
```json
{
  "error_code": "AUDIO_TOO_LONG",
  "message": "Thời lượng âm thanh (6.40s) vượt quá giới hạn cho phép (5.0s)."
}
```
  - `UNSUPPORTED_FORMAT` (`400`): Đuôi tệp không thuộc `.wav`, `.mp3`, `.ogg`, `.flac`.
  - `INVALID_AUDIO` (`422`): Tệp rỗng, bị hỏng, im lặng hoàn toàn hoặc đổi đuôi giả mạo.
  - `AUDIO_TOO_LONG` (`422`): Thời lượng vượt quá `MAX_AUDIO_DURATION_SECONDS`.
  - `MODEL_NOT_READY` (`503`): Dịch vụ Python chưa có tệp mô hình trong `service-python/models/`.

---

## 3. Đồng bộ lại chỉ mục tìm kiếm (`POST /index/rebuild`)

- **Mục đích:** Khi quản trị viên thêm, sửa nhãn, công bố hoặc gỡ mẫu trên PHP, PHP gửi danh sách mẫu đang `published` để Python dựng lại chỉ mục tìm kiếm ngay lập tức (loại bỏ hoàn toàn mẫu đã gỡ).
- **Request:** `POST /index/rebuild` (`Content-Type: application/json`)
```json
{
  "samples": [
    {
      "sample_id": 14,
      "file_path": "../app-php/storage/library/guitar_acoustic_001.wav",
      "instrument_family": "guitar",
      "pitch": 60,
      "status": "published"
    }
  ]
}
```
- **Response `200 OK`:**
```json
{
  "status": "rebuilt",
  "indexed_count": 1,
  "skipped_count": 0
}
```

---

## 4. Quy ước tệp mô hình dùng chung (`service-python/models/`)

Script huấn luyện (`service-python/training/train.py`) xuất ra 3 tệp sau để API nạp tự động:
- `classifier.joblib`: Mô hình phân loại họ nhạc cụ (hỗ trợ `predict_proba`).
- `scaler.joblib`: Bộ chuẩn hóa đặc trưng (`StandardScaler`) khớp trên tập train.
- `model_info.json`: Metadata phiên bản mô hình, ví dụ `{"model_version": "nsynth-timbre-v1", "families": ["brass", "flute", "guitar", "keyboard", "string"]}`.