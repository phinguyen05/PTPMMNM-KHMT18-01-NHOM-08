---
name: ui-accessibility-review
description: Tiêu chuẩn giao diện responsive, hỗ trợ bàn phím, trạng thái trình phát âm thanh và kiểm thử tích hợp 6 ca cho app-php/templates/ và public/.
---

# Hướng dẫn Giao diện & Kiểm thử UI/UX

## 1. Tiêu chuẩn UI/UX bắt buộc
- **Nút phát âm thanh:** Nhãn nút phải chứa tên mẫu cụ thể (`Phát: <tên mẫu>`) và kích hoạt được bằng bàn phím (`Tab`, `Enter`, `Space`).
- **Thông báo trạng thái bằng chữ:** Luôn cập nhật vùng `role="status"` khi đang phát/đang xử lý và vùng `role="alert"` khi gặp lỗi. Bỏ qua `AbortError` khi người dùng chuyển bài liên tiếp.
- **Trình nghe nhúng (`app-php/public/embed/`):** Hoạt động độc lập qua `<iframe>`, gọi `POST /api/analyze` và phát trực tiếp các mẫu trả về.

## 2. Checklist nghiệm thu tích hợp
1. Quản trị thêm/sửa/gỡ mẫu -> đồng bộ chỉ mục Python tức thì.
2. Trang duyệt lọc đúng theo họ/cao độ, so sánh nối tiếp `A -> B`.
3. Tắt Python -> gửi nốt báo lỗi rõ -> bật lại bấm **Thử lại** thành công, không trùng bản ghi DB.
4. Gửi phản hồi lưu đúng `query_id` và hiển thị ở trang quản trị.