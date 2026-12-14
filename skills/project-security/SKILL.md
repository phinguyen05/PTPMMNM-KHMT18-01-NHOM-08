---
name: project-security
description: Quy chuẩn kiểm soát tệp âm thanh tải lên, chống truy cập tệp trái phép (Path Traversal) và bảo vệ cấu hình nhạy cảm cho dự án Nhận dạng Nhạc cụ Nốt đơn.
---

# Quy chuẩn An toàn & Bảo mật Dự án

## 1. Kiểm soát tệp âm thanh đầu vào
- **Tầng PHP (`ApiController.php`):** Chỉ chấp nhận các phần mở rộng hợp lệ trong danh sách cho phép (`wav`, `mp3`, `ogg`, `flac`); từ chối ngay tệp lỗi upload hoặc sai định dạng với HTTP `400`.
- **Tầng Python (`audio_preprocess.py`):** Kiểm tra dung lượng không rỗng, giải mã thực tế bằng `soundfile`/`librosa` để chặn tệp giả mạo đuôi (`INVALID_AUDIO`), và giới hạn thời lượng tối đa theo biến `MAX_AUDIO_DURATION_SECONDS` (`5` giây — trả về `AUDIO_TOO_LONG` nếu vượt quá).

## 2. Chống truy cập tệp ngoài thư mục (Path Traversal)
- Khi phục vụ tệp âm thanh từ `/storage/library/` trong `app-php/public/index.php`, bắt buộc lọc tên tệp qua `basename($path)` trước khi ghép đường dẫn vật lý tới `app-php/storage/library/`.
- Không cho phép đường dẫn truyền từ client trỏ ngược ra ngoài thư mục lưu trữ (`../`).

## 3. Bảo vệ CSDL & Dữ liệu nhạy cảm
- Mọi truy vấn MySQL trong `SampleRepository.php` và `QueryRepository.php` phải dùng **PDO Prepared Statements** (`prepare` + `execute`), tuyệt đối không ghép chuỗi trực tiếp biến đầu vào vào câu SQL.
- Không bao giờ commit lên Git các tệp chứa thông tin cấu hình cục bộ hoặc tệp nhị phân lớn:
  - `.env` (chỉ commit `.env.example`)
  - `service-python/models/*.joblib`, `*.npz`
  - `app-php/storage/uploads/*` và dữ liệu thô `data/raw/*`