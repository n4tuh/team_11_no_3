# Quy trình làm việc nhóm

Áp dụng cho cả 3 thành viên Team 11. Nguyên tắc: **mỗi việc là một issue, mỗi issue một nhánh, mỗi nhánh vào `main` qua một Pull Request có người review**.

## Tóm tắt

```
Issue (được giao) → nhánh feature/... → commit → Pull Request "Closes #số" → review chéo → merge → issue tự đóng
```

| Thành viên | GitHub | Vai trò | Nhãn | Review phần của |
|---|---|---|---|---|
| Nguyễn Thanh Hùng | `n4tuh` | A — Tài khoản & phân quyền (nhóm trưởng) | `A – Tài khoản` | Hải |
| Phan Vũ Tuấn Anh | `PhanLab` | B — Khách hàng & nhắc việc | `B – Khách hàng` | Hùng |
| Phạm Duy Hải | `Duyhai2005` | C — Chăm sóc, đơn hàng & báo cáo | `C – Đơn hàng & báo cáo` | Tuấn Anh |

Nói cách khác: PR của Hùng do Tuấn Anh review, PR của Tuấn Anh do Hải review, PR của Hải do Hùng review.

## Issue

- Tất cả việc đã có sẵn trong tab [Issues](https://github.com/n4tuh/team_11_no_3/issues). Mỗi issue có: mô tả, link tới đúng đoạn đặc tả, danh sách việc cần làm, tiêu chí hoàn thành, phụ thuộc, người review, nhánh gợi ý và mốc.
- Xem việc của mình: [Issues giao cho tôi](https://github.com/n4tuh/team_11_no_3/issues/assigned/@me).
- Lọc theo mốc: [T2](https://github.com/n4tuh/team_11_no_3/milestone/1) · [T4](https://github.com/n4tuh/team_11_no_3/milestone/2) · [T5](https://github.com/n4tuh/team_11_no_3/milestone/3).
- Làm đến đâu tick ô trong mục **Việc cần làm** đến đó, để cả nhóm thấy tiến độ.
- Gặp vấn đề hoặc cần người khác làm trước: comment vào issue và nhắc tên (`@tên-github`), đừng chỉ nhắn riêng.
- Phát hiện lỗi hoặc việc mới: tạo issue mới bằng mẫu **Chức năng / việc cần làm** hoặc **Báo lỗi**, gắn nhãn vai trò và mốc.

### Nhãn

| Nhãn | Ý nghĩa |
|---|---|
| `A – Tài khoản`, `B – Khách hàng`, `C – Đơn hàng & báo cáo` | Mảng phụ trách |
| `việc chung` | Việc của cả nhóm hoặc file dùng chung |
| `bắt buộc` / `nâng cao` | Chức năng BB / NC. **Chỉ làm NC khi các BB của mình đã merge** |
| `ưu tiên cao` | Người khác đang chờ việc này, làm trước |
| `kiểm thử` | Kiểm thử, review chéo, chống IDOR |
| `hồ sơ nộp` | Tài liệu, hồ sơ nộp, báo cáo cuối kỳ |
| `bug` | Lỗi |

### Thứ tự nên làm (việc chặn người khác)

1. #13 SQL + dữ liệu mẫu (Tuấn Anh), #3 `auth.php` (Hùng), #23 khung `final-frontend` (Hải) — **làm ngay đầu T2**.
2. #5 `mail.php` (Hùng) và #24 `upload.php` (Hải) — **xong đầu T4** vì Đăng ký / Quản lý user / Hồ sơ cần.
3. No9 Chi tiết khách hàng làm chung: #18 (Tuấn Anh) và #29 (Hải) — thống nhất vị trí khối và tên component trước khi code.

## Nhánh

- **Không commit thẳng lên `main`.** `main` luôn phải chạy được.
- Tạo nhánh mới từ `main` mới nhất cho mỗi issue, tên theo dạng `feature/<việc>` (chữ thường, không dấu, nối bằng gạch ngang). Tên gợi ý có sẵn trong từng issue.
  - Chức năng: `feature/dang-nhap`, `feature/khach-hang-dang-ky`
  - Sửa lỗi: `fix/<lỗi>`, ví dụ `fix/dong-tong-don-hang`
  - Tài liệu: `docs/<nội-dung>`

```bash
git switch main
git pull
git switch -c feature/dang-nhap
# ... code, commit ...
git push -u origin feature/dang-nhap
```

- Làm lâu nhiều ngày: thỉnh thoảng cập nhật nhánh từ `main` để tránh xung đột lớn:

```bash
git switch main && git pull
git switch feature/dang-nhap
git merge main
```

## Commit

- Viết tiếng Việt, ngắn gọn, bắt đầu bằng động từ: `Thêm API đăng nhập`, `Sửa lỗi tính dòng tổng đơn hàng`.
- Có thể ghi số issue ở cuối: `Thêm kiểm tra trùng email (#16)`.
- Mỗi commit một thay đổi có nghĩa; không gộp nhiều chức năng vào một commit.
- **Không commit** `config.php`, mật khẩu, `node_modules/`, ảnh người dùng tải lên (đã có trong `.gitignore`). Repo này công khai.

## Pull Request

1. Push nhánh rồi mở Pull Request vào `main` (GitHub sẽ hiện nút **Compare & pull request**).
2. Điền theo mẫu có sẵn. **Bắt buộc ghi `Closes #số-issue`** để issue tự đóng khi merge.
3. Ở cột bên phải: **Reviewers** chọn người review theo bảng trên, **Assignees** chọn chính mình.
4. Người review đọc code, chạy thử trên máy, rồi chọn **Approve** hoặc **Request changes** kèm góp ý.
5. Sửa theo góp ý bằng commit mới trên cùng nhánh (PR tự cập nhật).
6. Được duyệt thì người mở PR bấm **Squash and merge**, sau đó xóa nhánh.
7. PR nhỏ, review nhanh: cố gắng mỗi PR chỉ một issue, review trong vòng 1 ngày.

Gặp xung đột (conflict): cập nhật nhánh từ `main` như mục Nhánh, sửa xung đột, commit, push lại. Không chắc thì nhờ Hùng.

## Định nghĩa xong

Một issue chỉ được coi là xong khi PR của nó đã merge và đạt đủ:

- [ ] Đúng các mục **Việc cần làm** và **Tiêu chí hoàn thành** trong issue.
- [ ] Validate **phía server** (PHP), thông báo lỗi đúng câu chữ trong đặc tả; giao diện chỉ là lớp thêm.
- [ ] Màn hình của user: API gọi `auth.php`, `user_id` lấy từ session, mọi truy vấn theo ID có `AND user_id = :uid`.
- [ ] Đã thử bằng user thứ 2: đổi ID trên URL / request không xem, sửa, xóa được dữ liệu của user khác (chống IDOR).
- [ ] Dùng prepared statement cho mọi câu SQL; không ghép chuỗi từ dữ liệu người dùng.
- [ ] Thao tác ghi nhiều bảng (sinh mã, chuyển Lead → Khách hàng, xóa khách hàng + lịch sử…) nằm trong transaction.
- [ ] Chạy được từ DB tạo bằng file SQL mẫu mới nhất; nếu thêm / đổi cột thì đã cập nhật file SQL.
- [ ] Không còn `var_dump`, `console.log` thừa; không có mật khẩu trong code.
- [ ] Người review đã Approve.

## Theo dõi tiến độ

- Bảng **GitHub Projects** của nhóm (tab [Projects](https://github.com/n4tuh/team_11_no_3/projects)) có 3 cột **Todo / In Progress / Done**.
- Bắt đầu làm issue nào thì kéo sang **In Progress**; PR merge thì issue tự đóng và tự sang **Done**.
- Cuối mỗi tuần, nhóm trưởng xem milestone T2 / T4 / T5 để biết còn thiếu gì.
