# Thư viện Agent Skills — Dự án Nhận dạng Nhạc cụ Nốt đơn (Nhóm 08)

Thư mục này lưu trữ bộ tài liệu hướng dẫn có cấu trúc (`SKILL.md`) dành cho các công cụ AI hỗ trợ lập trình và kiểm thử trên kho mã nguồn `PTPMMNM-KHMT18-01-NHOM-08`.

## Danh sách Skills

| Tên Skill | Thư mục | Phạm vi áp dụng |
| :--- | :--- | :--- |
| `project-git` | `skills/project-git/` | Quy trình nhánh `main`/`develop`, chia nhỏ commit, tạo PR và tag release |
| `php-backend-guidelines` | `skills/php-backend-guidelines/` | Kiến trúc `app-php/`, PSR-4, PDO MySQL, định tuyến API và cơ chế Retry chống trùng |
| `python-ml-api` | `skills/python-ml-api/` | Dịch vụ `service-python/` (FastAPI, Librosa 104 đặc trưng, ExtraTrees, cache vector) |
| `db-nsynth-data` | `skills/db-nsynth-data/` | Lược đồ `database/`, 4 họ nhạc cụ NSynth, chia tập theo mã nhạc cụ và bản quyền `CC BY 4.0` |
| `ui-accessibility-review` | `skills/ui-accessibility-review/` | Tiêu chuẩn giao diện `app-php/templates/`, điều khiển bàn phím, xử lý lỗi audio và widget nhúng |
| `project-security` | `skills/project-security/` | Xác thực tệp âm thanh đầu vào, chặn duyệt thư mục trái phép và quản lý biến môi trường |

## Cách sử dụng
- Khi yêu cầu AI tạo tính năng mới, sửa lỗi hoặc review Pull Request, chỉ định rõ skill tương ứng (ví dụ: *"Áp dụng `python-ml-api` để cập nhật endpoint `/index/rebuild`"*).