# Hợp đồng giao tiếp API (PHP <-> Python Service v2)

- **Base URL:** `http://127.0.0.1:8000`
- **Timeout khuyến nghị phía PHP:** `15` giây (`PYTHON_TIMEOUT_SECONDS=15`; khuyến nghị `30` giây cho `/convert`)
- **Giới hạn thời lượng nốt đơn (`/analyze`):** `5` giây (`MAX_AUDIO_DURATION_SECONDS=5`)
- **Giới hạn thời lượng giai điệu (`/convert`):** `30` giây (`MAX_MELODY_DURATION_SECONDS=30`)
- **Định dạng âm thanh hỗ trợ (`/analyze`, `/convert`):** Chỉ chấp nhận `.wav`, `.mp3`, `.ogg`, `.flac`. Lưu ý cho UI (Duy): nếu trình duyệt thu âm micro ra `.webm`, cần chuyển sang `.wav` trước khi gửi lên API (hoặc thống nhất mở rộng hỗ trợ `.webm` ở cả hợp đồng lẫn dịch vụ Python).

---

## 1. Kiểm tra trạng thái dịch vụ (`GET /health`)

- **Request:** `GET /health`
- **Response `200 OK`:**
```json
{
  "status": "ok",
  "model_loaded": true,
  "indexed_samples": 300,
  "max_duration_seconds": 5.0,
  "max_melody_duration_seconds": 30.0,
  "model_version": "nsynth-timbre-v2",
  "feature_dim": 140,
  "supported_families": ["bass", "brass", "guitar", "keyboard", "organ", "string"]
}
```

---

## 2. Nhận dạng họ nhạc cụ & tìm mẫu âm sắc gần nhất (`POST /analyze`)

- **Request:** `POST /analyze` (`Content-Type: multipart/form-data`)
  - `file` (bắt buộc): Tệp âm thanh nốt đơn (`.wav`, `.mp3`, `.ogg`, `.flac`), tối đa `5` giây. Hỗ trợ cả tệp thu trực tiếp từ micro ngoài môi trường (tự động lọc thông cao 55Hz, khử nhiễu phổ tự thích nghi và cắt vùng hoạt động VAD).
  - `top_k` (tùy chọn, mặc định `5`, giới hạn `1`–`50`): Số lượng mẫu tương tự nhất cần trả về (ngoài khoảng `[1, 50]` FastAPI trả `422 Unprocessable Entity`).

- **Response `200 OK`:**
```json
{
  "predicted_family": "guitar",
  "confidence": 0.9230,
  "probabilities": {
    "guitar": 0.9230,
    "keyboard": 0.0310,
    "string": 0.0210,
    "organ": 0.0150,
    "brass": 0.0060,
    "bass": 0.0040
  },
  "duration_seconds": 3.85,
  "detected_pitch": 60,
  "detected_note_name": "C4",
  "estimated_snr_db": 24.5,
  "denoised_applied": false,
  "low_confidence": false,
  "audio_quality_warning": null,
  "similar_samples": [
    {
      "sample_id": 114,
      "instrument_family": "guitar",
      "pitch": 60,
      "similarity_score": 0.9631
    }
  ]
}
```

  - **Lưu ý hiển thị cho PHP & UI (Phúc, Duy):** `low_confidence` được đặt thành `true` khi `confidence < 0.45` (`LOW_CONFIDENCE_THRESHOLD = 0.45`). Nếu `low_confidence` là `true` và chưa có cảnh báo chất lượng âm thanh khác, `audio_quality_warning` sẽ tự điền thông báo độ tin cậy thấp để giao diện hiển thị.

- **Response lỗi (`400` / `422` / `503`):**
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

## 3. Chuyển giai điệu sang họ nhạc cụ khác (`POST /convert`)

- **Mục đích:** Tách giai điệu (chuỗi nốt MIDI) từ đoạn âm thanh/bài hát đầu vào bằng **pYIN + Onset Detection**, sau đó tổng hợp lại cùng giai điệu đó bằng âm sắc của `target_family` từ kho mẫu NSynth.
- **Request:** `POST /convert` (`Content-Type: multipart/form-data`)
  - `file` (bắt buộc): Tệp âm thanh giai điệu (`.wav`, `.mp3`, `.ogg`, `.flac`), tối đa `30` giây.
  - `target_family` (bắt buộc): Họ nhạc cụ đích (`bass`, `brass`, `guitar`, `keyboard`, `organ`, `string`).
  - `response_format` (tùy chọn): `"json"` (mặc định, trả metadata + `audio_base64`) hoặc `"wav"` (trả trực tiếp binary `audio/wav`). Giá trị khác trả `400 INVALID_RESPONSE_FORMAT`.

- **Response `200 OK` (`response_format=json`, `Content-Type: application/json`):**
```json
{
  "target_family": "brass",
  "sample_rate": 16000,
  "input_duration_seconds": 3.8,
  "output_duration_seconds": 4.05,
  "note_count": 7,
  "notes": [
    {"start_sec": 0.0, "duration_sec": 0.416, "midi_pitch": 60, "note_name": "C4", "velocity": 0.85}
  ],
  "synthesis_stats": {
    "available_library_pitches": 35,
    "exact_pitch_hits": 7,
    "pitch_shifted_notes": 0
  },
  "audio_mime_type": "audio/wav",
  "audio_base64": "UklGR..."
}
```

- **Response `200 OK` (`response_format=wav`, `Content-Type: audio/wav`):**
  - Body: dữ liệu nhị phân tệp `.wav` (16kHz).
  - Headers trả kèm:
    - `Content-Disposition: attachment; filename="converted_<target_family>.wav"`
    - `X-Note-Count: <số nốt đã tách>`
    - `X-Target-Family: <target_family>`

- **Response lỗi (`400` / `422`):** (cùng cấu trúc JSON `{"error_code": "...", "message": "..."}` như `/analyze`)
  - `INVALID_RESPONSE_FORMAT` (`400`): `response_format` không phải `"json"` hoặc `"wav"`.
  - `UNSUPPORTED_FORMAT` (`400`): Đuôi tệp không thuộc `.wav`, `.mp3`, `.ogg`, `.flac`.
  - `UNSUPPORTED_TARGET_FAMILY` (`400`): Không có mẫu thư viện nào thuộc `target_family`.
  - `INVALID_AUDIO` (`422`): Tệp rỗng, bị hỏng, im lặng hoàn toàn hoặc đổi đuôi giả mạo.
  - `AUDIO_TOO_LONG` (`422`): Thời lượng vượt quá `MAX_MELODY_DURATION_SECONDS` (`30` giây).
  - `NO_MELODY_DETECTED` (`422`): Không phát hiện được chuỗi nốt giai điệu rõ ràng.

---

## 4. Đồng bộ lại chỉ mục tìm kiếm (`POST /index/rebuild`)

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

## 5. Quy ước tệp mô hình dùng chung (`service-python/models/`)

Script huấn luyện (`service-python/training/train.py`) xuất ra 5 tệp sau để API nạp tự động:
- `classifier.joblib`: Mô hình phân loại 6 họ nhạc cụ (hỗ trợ `predict_proba`).
- `scaler.joblib`: Bộ chuẩn hóa đặc trưng (`StandardScaler`, 140 chiều) khớp trên tập train (sạch + giả lập micro).
- `model_info.json`: Metadata phiên bản mô hình (`nsynth-timbre-v2`), danh sách 6 họ và kết quả CV.
- `library_index.npz`: Ma trận đặc trưng 140 chiều của 300 mẫu thư viện (key `vectors`).
- `library_metadata.json`: Metadata của 300 mẫu `published`.
