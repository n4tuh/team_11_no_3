## Issue

Closes #

## Đã làm gì

-

## Cách kiểm tra

1.

## Tự kiểm tra trước khi nhờ review

- [ ] Nhánh tạo từ `main` mới nhất, PR chỉ chứa thay đổi của issue này
- [ ] Validate phía server, thông báo lỗi đúng đặc tả
- [ ] (Màn hình user) API gọi `auth.php`, `user_id` lấy từ session, truy vấn theo ID có `AND user_id = :uid`
- [ ] Đã thử bằng user thứ 2: không xem / sửa / xóa được dữ liệu của user khác
- [ ] Đã cập nhật file SQL nếu thêm / đổi cột
- [ ] Không có `config.php`, mật khẩu, `node_modules/` trong PR
- [ ] Đã chọn người review (Hùng → Tuấn Anh review · Tuấn Anh → Hải review · Hải → Hùng review)

## Ảnh màn hình (nếu có giao diện)
