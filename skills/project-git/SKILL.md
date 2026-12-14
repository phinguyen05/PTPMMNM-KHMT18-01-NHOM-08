---
name: project-git
description: Quy trình quản lý nhánh Git (main, develop), chia nhỏ commit theo tầng kiến trúc, tạo Pull Request và đóng gói bản phát hành cho dự án PTPMMNM-KHMT18-01-NHOM-08.
---

# Quy trình làm việc với Git & GitHub

## 1. Cấu trúc nhánh
- `main`: Nhánh phát hành ổn định, luôn chạy được toàn bộ hệ thống và gắn tag phiên bản (ví dụ `v1.0.0-demo`).
- `develop`: Nhánh tích hợp chung cho cả nhóm trước khi hợp nhất vào `main`.
- Nhánh công việc cá nhân đặt tên theo tiền tố chuẩn:
  - `feat/<tên-tính-năng>` (ví dụ: `feat/py-api-endpoints`, `feat/ui-browse-compare`)
  - `fix/<mô-tả-lỗi>` (ví dụ: `fix/integration-checklist`)
  - `chore/<tác-vụ>` hoặc `docs/<tài-liệu>`

## 2. Quy tắc chia nhỏ Commit
- Không gộp toàn bộ thay đổi của nhiều tầng vào một commit duy nhất.
- Tách commit theo từng phạm vi chức năng rõ ràng với tiền tố Conventional Commits:
  - `fix(db): ...` / `feat(db): ...` cho `database/`
  - `feat(python-api): ...` / `perf(python-api): ...` cho `service-python/`
  - `refactor(php): ...` / `feat(php): ...` cho `app-php/src/` và `app-php/public/index.php`
  - `feat(ui): ...` cho `app-php/templates/`, `assets/`, `embed/`
  - `docs(...): ...` cho `README.md`, `docs/`, `skills/`, `scripts/`

## 3. Quy trình Pull Request & Phát hành
- Mỗi Issue tương ứng với một nhánh riêng và mở Pull Request vào `develop` để thành viên khác kiểm tra trước khi merge.
- Khi hợp nhất `develop` vào `main` để chốt bản demo, chọn **Create a merge commit** và giữ nguyên nhánh `develop`.
- Tạo bản phát hành trên GitHub Releases với tag `v1.0.0-demo` trỏ vào nhánh `main`.