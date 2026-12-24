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
docs/           Đặc tả đề No3
final-api/      API PHP (Model – Controller)
final-frontend/ Ứng dụng Vue 3 dùng chung (xem final-frontend/README.md)
```

## Cài đặt API

1. Tạo database `final_course` (bảng mã `utf8mb4`) trong MySQL.
2. Vào thư mục `final-api`, chép `config.example.php` thành `config.php` rồi sửa thông tin DB theo máy mình:

   ```
   cd final-api
   cp config.example.php config.php
   ```

3. Cài thư viện gửi email (PHPMailer) bằng [Composer](https://getcomposer.org/):

   ```
   composer install
   ```

4. Chạy server:

   ```
   php -S localhost:8000
   ```

API mẫu: `http://localhost:8000/app/controller/announcement.php` (cần có bảng `announcements`).

## Chạy giao diện Vue

Mở terminal thứ hai từ thư mục gốc:

```bash
cd final-frontend
npm ci
npm run dev
```

Vite chạy tại `http://localhost:5173`; API chạy tại `http://localhost:8000`. Dùng `localhost` cho cả hai địa chỉ để trình duyệt gửi cookie session `SameSite=Lax`. Có thể đặt `VITE_API_BASE_URL` trong `final-frontend/.env.local` nếu API chạy ở địa chỉ khác. Hướng dẫn thêm màn hình, dùng API và xử lý lỗi nằm trong [README frontend](final-frontend/README.md).

## Phân quyền trong API (`app/common/auth.php`)

Mọi API nghiệp vụ gọi một trong hai hàm này ở đầu controller (sau `api_init()`):

```php
require_once __DIR__ . '/../common/auth.php';

api_init();
require_user();               // API của user: 401 chưa đăng nhập / bị khóa, 403 nếu là admin
$uid = current_user_id();     // luôn lấy từ session, không đọc từ form / URL
// SELECT ... FROM customers WHERE id = :id AND user_id = :uid

require_admin();              // API của admin: 401 chưa đăng nhập, 403 nếu là user
```

- `require_user()` đọc lại `users.status` mỗi request; khác 1 (bị khóa, bị xóa…) thì hủy session và trả 401.
- `$_SESSION['user']` gồm `id`, `email`, `name`, `avatar`, `role` (= `'user'`), `login_at` (`Y-m-d H:i:s`); `$_SESSION['admin']` gồm `id`, `login_id`, `role` (= `'admin'`), `login_at`. Mỗi session chỉ giữ một vai trò.
- Hàm khác: `start_session()`, `login_session($role, $data)`, `destroy_session()`, `password_rule_error($password)` (quy tắc mật khẩu 8–32 ký tự, có chữ và số; trả câu báo lỗi hoặc `null`).

## Gửi email (`app/common/mail.php`)

```php
require_once __DIR__ . '/../common/mail.php';

if (!send_mail($email, '[Quản lý khách hàng (CRM)] Kích hoạt tài khoản', $body)) {
    // Gửi lỗi: chi tiết đã ghi vào error_log(), chỉ báo câu chung cho người dùng
}
```

- `send_mail(string $to, string $subject, string $body): bool` gửi email văn bản thuần, UTF-8 (tiêu đề và nội dung tiếng Việt). Gửi lỗi thì trả `false`, không ném exception, không in lỗi ra màn hình, không ghi nội dung email vào log.
- `app_config('mail')`, `app_config('app')` đọc một mục trong `config.php` (vd `app_config('app')['frontend_url']` để tạo link trong email).
- Cấu hình ở mục `mail` của `config.php` (mẫu trong `config.example.php`). Với Gmail:
  1. Bật xác minh 2 bước cho tài khoản Google.
  2. Tạo **Mật khẩu ứng dụng** (App Password, 16 ký tự) tại https://myaccount.google.com/apppasswords.
  3. Điền `username`, `from_email` = địa chỉ Gmail, `password` = mật khẩu ứng dụng; giữ `host` `smtp.gmail.com`, `port` 587, `encryption` `tls`.
- Chưa có tài khoản SMTP: đặt `'driver' => 'file'`, mỗi email được lưu thành tệp `.eml` trong `final-api/storage/mail/` (mở bằng trình đọc mail hoặc trình soạn thảo). **Chỉ dùng khi phát triển.**

## API đăng nhập (`app/controller/login.php`)

| Method | Body (JSON) | Kết quả |
|---|---|---|
| `POST` | `{"login_id": "...", "password": "..."}` | Đăng nhập. User nhập email, admin nhập `login_id`. 200 + thông tin session; 422 lỗi validate (`errors.login_id`, `errors.password`); 401 sai tài khoản / mật khẩu; 403 chưa kích hoạt / bị khóa |
| `GET` | | Người đang đăng nhập (`role`, `id`, `name` / `login_id`, `email`, `avatar`, `login_at`) cho header và router Vue; 401 nếu chưa đăng nhập |
| `DELETE` | | Đăng xuất |

- `admins.password` lưu bằng `password_hash()` (bcrypt 60 ký tự, vừa cột `varchar(64)`), kiểm tra bằng `password_verify()` giống bảng `users`.
- Cookie session có `SameSite=Lax`: khi chạy Vue ở `http://localhost:5173`, gọi API bằng **cùng tên máy** `localhost` (chạy `php -S localhost:8000`, base URL `http://localhost:8000`) hoặc qua proxy của Vite; trộn `localhost` với `127.0.0.1` thì trình duyệt không gửi cookie.

## Kiểm thử tự động

Cần MySQL / MariaDB. Các test tạo lại bảng trong DB **riêng cho test** (mặc định `final_course_test`, mọi bảng trong đó bị xóa), không đụng DB thật:

```
cd final-api
TEST_DB_USER=root TEST_DB_PASS= php tests/test_auth.php
php tests/test_mail.php        # không cần DB, dùng SMTP giả lập tests/smtp_sink.php
TEST_DB_USER=root TEST_DB_PASS= php tests/test_login.php
```

Biến môi trường: `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_NAME`, `TEST_DB_USER`, `TEST_DB_PASS`. `tests/schema.sql` chỉ có các bảng tài khoản dùng cho test; file SQL chính thức là #13.

## Batch xóa user chưa kích hoạt

`final-api/batch/delete_inactive_users.php` xóa các user `status = 0` đăng ký quá 1 ngày (kèm tệp avatar), ghi 1 dòng mỗi lần chạy vào `final-api/batch/log/delete_inactive_users.log` (`Y-m-d H:i:s  deleted N users` hoặc `... ERROR ...`). Chỉ chạy bằng PHP CLI; gọi qua trình duyệt trả 403. Lỗi DB thì rollback và thoát với mã 1.

Chạy tay: `php final-api/batch/delete_inactive_users.php`

Đặt lịch mỗi giờ, phút 0:

- Linux: `crontab -e` rồi thêm dòng
  ```
  0 * * * * php /duong-dan/final-api/batch/delete_inactive_users.php
  ```
- Windows / XAMPP: Task Scheduler → Create Basic Task → Trigger Daily, sau đó mở Properties → Triggers → Edit, chọn **Repeat task every 1 hour** trong **Indefinitely**; Action **Start a program**: `C:\xampp\php\php.exe`, Arguments: `C:\xampp\htdocs\final-api\batch\delete_inactive_users.php`.

Test: `cd final-api && TEST_DB_USER=root TEST_DB_PASS= php tests/test_batch.php` (dùng DB riêng `final_course_test`).

## Quy ước

- Không commit `config.php` hay bất kỳ mật khẩu nào: repo này công khai.
- `user_id` luôn lấy từ session; mọi truy vấn khách hàng, chăm sóc, đơn hàng đều lọc theo `user_id`.

## Quy trình làm việc

Chi tiết: [CONTRIBUTING.md](CONTRIBUTING.md).

1. Mỗi chức năng là một [issue](https://github.com/n4tuh/team_11_no_3/issues) đã giao sẵn cho người phụ trách, có nhãn vai trò A / B / C và mốc T2 / T4 / T5.
2. Mỗi issue làm trên một nhánh riêng tạo từ `main` (`feature/<việc>`), không commit thẳng lên `main`.
3. Xong thì mở Pull Request vào `main`, ghi `Closes #số-issue`, nhờ người review chéo duyệt rồi mới merge.
4. Theo dõi tiến độ trên bảng [GitHub Projects](https://github.com/n4tuh/team_11_no_3/projects) và các [milestone](https://github.com/n4tuh/team_11_no_3/milestones).

## Phân công

Chia theo **nhóm chức năng**: mỗi người làm trọn một mảng từ DB → PHP (`final-api`) → giao diện Vue (`final-frontend`).
Điểm khối lượng: Dễ = 1 · Vừa = 2 · Khó = 3. **BB** = Bắt buộc, **NC** = Nâng cao (chỉ làm sau khi BB của mình đã xong và đã ghép vào nhánh chung).

### Tổng hợp

| Thành viên | GitHub | Vai trò | Bắt buộc | Nâng cao | Tổng | File dùng chung phụ trách |
|---|---|---|---|---|---|---|
| **Nguyễn Thanh Hùng** | `n4tuh` | A — Tài khoản & phân quyền (nhóm trưởng) | 10 | 1 | 11 | `auth.php`, `mail.php` |
| **Phan Vũ Tuấn Anh** | `PhanLab` | B — Khách hàng & nhắc việc | 9 | 4 | 13 | File SQL tạo bảng + dữ liệu mẫu |
| **Phạm Duy Hải** | `Duyhai2005` | C — Chăm sóc, đơn hàng & báo cáo | 9 | 2 | 11 | `src/services/api.js`, header Vue (avatar + menu) + router, `upload.php` |
| | | **Cả nhóm** | **28** | **7** | **35** | |

Phần Bắt buộc lệch nhau tối đa 1 điểm. So với bảng gợi ý trong `assigne_list.md`, mục **Nhắc việc trên trang chủ (user)** chuyển từ C sang B để cân phần Bắt buộc (gợi ý gốc là 10 / 8 / 10). Phần việc chung được chia cho cả 3 người để không ai chỉ làm màn hình.

---

### 1. Nguyễn Thanh Hùng — A: Tài khoản & phân quyền

| Màn hình / việc | BB | NC | Mốc nộp |
|---|---|---|---|
| No1 Login + Home (đăng nhập gộp admin / user, 2 trang chủ, khối quên mật khẩu) | 3 | | T2: đăng nhập/đăng xuất, quyền, khung trang chủ; T4: quên mật khẩu |
| No2 [Admin] Quản lý user (tìm kiếm, khóa / mở khóa / xóa / reset mật khẩu + email) | 2 | | T4 |
| No3 [User] Đăng ký + email kích hoạt (nhập → xác nhận → hoàn tất) | 2 | | T4 |
| No4 [User] Kích hoạt email (token 1 lần, hạn 24 giờ) | 1 | | T4 |
| No5 [User] Hồ sơ (tên, avatar, đổi mật khẩu) | 2 | | T5 |
| *BATCH xóa user chưa kích hoạt (cron)* | | 1 | NC: T5 (tùy chọn) |
| **Cộng** | **10** | **1** | |

Việc chung:
- `auth.php`: kiểm tra quyền admin / user, lấy `user_id` từ session, đọc lại `status` mỗi request (bị khóa thì hủy session). **Phải xong sớm nhất (T2)** vì mọi màn hình nghiệp vụ đều cần.
- `mail.php`: hàm gửi email thật (kích hoạt, reset mật khẩu). Xong trước T4.
- Ghép code các nhánh, quản lý repo.

### 2. Phan Vũ Tuấn Anh — B: Khách hàng & nhắc việc

| Màn hình / việc | BB | NC | Mốc nộp |
|---|---|---|---|
| No6 [User] Khách hàng > tìm kiếm (lọc lead / cần chăm sóc, số đơn + doanh thu) — **NC:** Export CSV | 2 | 1 | BB: T2 danh sách/tìm kiếm cơ bản; T4 đủ bộ lọc và số liệu; NC: T5 |
| No7 [User] Khách hàng > Đăng ký (mã tự sinh theo user trong transaction, kiểm tra trùng email / sđt trong phạm vi user) | 2 | | T4 |
| No8 [User] Khách hàng > Sửa (đổi phân loại lead / khách hàng) | 2 | | T4 |
| No9 [User] Khách hàng > Chi tiết: trang + thông tin, thẻ số liệu, bảng đơn hàng của khách | 2 | | T4 |
| Nhắc việc trên trang chủ (user): khách cần chăm sóc (`next_contact_at`), đơn còn nợ | 1 | | T5 |
| *No10 [User] Khách hàng > Import CSV (kiểm tra từng dòng, trùng trong tệp / DB, transaction)* | | 3 | NC: T5 (tùy chọn) |
| **Cộng** | **9** | **4** | |

Việc chung:
- File SQL tạo đủ 5 bảng (`admins`, `users`, `customers`, `customer_activities`, `orders`) + dữ liệu mẫu: **ít nhất 2 user**, mỗi user vài chục khách hàng và đơn hàng trải trên 12 tháng, đủ 4 trạng thái thanh toán, có lead / khách hàng, có hẹn chăm sóc quá hạn. **Nộp trong 1–2 buổi làm chung đầu tiên** để Hùng và Hải test độc lập.

### 3. Phạm Duy Hải — C: Chăm sóc, đơn hàng & báo cáo

| Màn hình / việc | BB | NC | Mốc nộp |
|---|---|---|---|
| No9 [User] Khách hàng > Chi tiết: khối lịch sử chăm sóc (thêm / xóa, cập nhật `customers.next_contact_at`) — **NC:** popup | 1 | 1 | BB: T4; NC: T5 |
| No11 [User] Đơn hàng > tìm kiếm (dòng tổng: doanh thu, đã thu, còn phải thu) | 2 | | T2 danh sách/tìm kiếm cơ bản; T4 đủ bộ lọc và dòng tổng |
| No12 [User] Đơn hàng > Đăng ký (mã DH + 6 số, thành tiền server tính, trạng thái thanh toán, tự chuyển lead → khách hàng) | 2 | | T4 |
| No13 [User] Đơn hàng > Sửa | 2 | | T4 |
| No14 [User] Báo cáo (thẻ số liệu, bảng theo tháng — tháng trống trả 0, top 5 khách hàng; API JSON) — **NC:** 4 biểu đồ Chart.js | 2 | 1 | BB: T5; NC: T5 |
| **Cộng** | **9** | **2** | |

Việc chung:
- `src/services/api.js`: lớp gọi API phía Vue (base URL, gửi cookie session, xử lý lỗi JSON chung).
- Header Vue (avatar + menu con) và router khung cho 2 vai trò.
- `upload.php`: hàm upload ảnh (Hùng dùng cho avatar).

---

### Việc làm chung (1–2 buổi đầu, cả nhóm)

- Cài môi trường: PHP 8.6.x, Vue 3.5.x, Node.js 26.x LTS, MySQL; chạy được `final-api` theo README.
- Dùng bộ khung `final-api` có sẵn (`db.php`, `api.php`, `common.php`, API mẫu `announcement`), **không viết lại**.
- Tạo `final-frontend` (Vue 3) chung một lần, mỗi người thêm view của mình vào.
- Thống nhất tên trường, tên API và quy ước: `user_id` luôn lấy từ session, mọi truy vấn khách hàng / chăm sóc / đơn hàng đều lọc theo `user_id`.
- Mỗi người làm trên nhánh riêng, ghép vào nhánh chung qua Pull Request.

### Phụ thuộc giữa các thành viên

- **Hùng → mọi người:** đăng nhập + `auth.php` ở T2; `mail.php` ở T4.
- **Tuấn Anh → Hải:** bảng `customers` + dữ liệu mẫu trước (Hải cần cho đơn hàng, chăm sóc, báo cáo).
- **No9 Chi tiết khách hàng làm chung:** Tuấn Anh làm trang + thông tin + đơn hàng, Hải gắn khối lịch sử chăm sóc vào. Thống nhất trước vị trí khối và tên component.
- **Nhắc việc trang chủ:** nằm trên trang chủ của Hùng, do Tuấn Anh làm (dùng `customers.next_contact_at` và `orders`).
- **Hải → Tuấn Anh:** hàm chuyển lead → khách hàng khi tạo / sửa đơn dùng chung với màn hình Sửa khách hàng; thống nhất cách cập nhật `converted_at`.

### Tiến độ

| Mốc | Hùng | Tuấn Anh | Hải |
|---|---|---|---|
| **T2** (cuối tuần 2, ~20%) | Đăng nhập/đăng xuất, quyền phía server, khung 2 trang chủ, `auth.php` | SQL + dữ liệu mẫu, Khách hàng > tìm kiếm cơ bản | `api.js`, header + router Vue, Đơn hàng > tìm kiếm cơ bản |
| **T4** (cuối tuần 4, +55%) | Quản lý user, đăng ký + kích hoạt, quên/reset mật khẩu, email thật | Khách hàng: đủ bộ lọc, đăng ký, sửa, chi tiết | Đơn hàng: đủ lọc + dòng tổng, đăng ký, sửa; lịch sử chăm sóc |
| **T5** (cuối tuần 5, ~25%) | Hồ sơ; NC: batch | Nhắc việc trang chủ; NC: Export / Import CSV | Báo cáo; NC: biểu đồ, popup |

Hồ sơ nộp T5 (chia đều): Hùng — hướng dẫn cài/chạy + tài khoản demo; Tuấn Anh — SQL/dữ liệu mẫu cuối + checklist BB/NC; Hải — kết quả kiểm thử. Báo cáo cuối kỳ mỗi người viết phần mình, Hùng tổng hợp.

### Review chéo

- Hùng review phần của Hải · Tuấn Anh review phần của Hùng · Hải review phần của Tuấn Anh.
- Bắt buộc với No3 (chống IDOR): đăng nhập user thứ 2, sửa ID trên URL / request (chi tiết, sửa, xóa khách hàng / đơn hàng, API chăm sóc, báo cáo) — phải không xem / sửa / xóa được dữ liệu của user khác.

### Nghiệm thu T5

Luồng khách hàng → đơn hàng → chăm sóc → báo cáo / nhắc việc; dùng 2 user đổi ID để thử tách dữ liệu và đối chiếu thành tiền, đã thu, còn nợ, báo cáo với SQL mẫu.
