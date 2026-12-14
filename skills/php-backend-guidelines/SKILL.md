---
name: php-backend-guidelines
description: Quy chuẩn viết mã PHP 8.2+, kết nối PDO MySQL, định tuyến REST API và tích hợp PythonServiceClient trong app-php/.
---

# Hướng dẫn Backend PHP (`app-php/`)

## 1. Quy chuẩn mã nguồn
- Bắt buộc khai báo `declare(strict_types=1);` và namespace `App\...` (PSR-4 ánh xạ tới `app-php/src/`).
- Sử dụng **PDO Prepared Statements** (`:param` hoặc `?`) cho toàn bộ truy vấn SQL; không nối chuỗi biến đầu vào trực tiếp vào câu SQL.
- Đọc cấu hình qua `App\Config::get(...)` từ tệp `.env` ở thư mục gốc.

## 2. Luồng xử lý & Chống trùng bản ghi (Retry)
- Mọi yêu cầu đi qua điểm vào duy nhất `app-php/public/index.php` -> `App\Router`.
- Khi gọi `POST /api/analyze`, sinh `query_token` duy nhất và lưu vào bảng `analysis_queries` trước khi gọi sang Python. Khi người dùng bấm **Thử lại**, dùng lại đúng `query_token` để cập nhật đè bản ghi cũ, tuyệt đối không tạo dòng trùng.
- Mọi thao tác thêm mẫu (`POST /api/samples`) hoặc sửa nhãn/trạng thái (`POST /api/samples/{id}`) phải gọi ngay `$this->syncPythonIndex()` để đồng bộ chỉ mục.