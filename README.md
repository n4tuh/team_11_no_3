# Team 11 – Đề No3: Quản lý khách hàng (CRM)

Đồ án cuối kỳ môn Web. Hệ thống CRM theo mô hình SaaS: mỗi user tự quản lý khách hàng, lịch sử chăm sóc, đơn hàng và báo cáo của riêng mình; admin chỉ quản lý user.

Đặc tả: [docs/No3_quan_ly_khach_hang_crm.md](docs/No3_quan_ly_khach_hang_crm.md)

## Môi trường

| Thành phần | Phiên bản |
|---|---|
| PHP | 8.6.x (bật `pdo_mysql`, `mbstring`) |
| Vue.js | 3.5.x |
| Node.js | 26.x LTS |
| Cơ sở dữ liệu | MySQL |

## Cấu trúc

```
docs/        Đặc tả đề No3
final-api/   API PHP (Model – Controller)
```

Giao diện Vue (`final-frontend`) và file SQL tạo bảng chưa có, sẽ bổ sung sau.

## Cài đặt API

1. Tạo database `final_course` (bảng mã `utf8mb4`) trong MySQL.
2. Vào thư mục `final-api`, chép `config.example.php` thành `config.php` rồi sửa thông tin DB theo máy mình:

   ```
   cd final-api
   cp config.example.php config.php
   ```

3. Chạy server:

   ```
   php -S 127.0.0.1:8000
   ```

API mẫu: `http://127.0.0.1:8000/app/controller/announcement.php` (cần có bảng `announcements`).

## Quy ước

- Không commit `config.php` hay bất kỳ mật khẩu nào: repo này công khai.
- `user_id` luôn lấy từ session; mọi truy vấn khách hàng, chăm sóc, đơn hàng đều lọc theo `user_id`.
