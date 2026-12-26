-- Development/demo data for a freshly initialized, otherwise empty database only.
-- Import init_fresh_database.sql, schema.sql, then this file, in that order.
-- Do not import this seed file into an existing deployment or populated database.
-- Demo user password: DemoPass123
-- Demo admin password: AdminPass123
-- Password values below are PHP password_hash(..., PASSWORD_DEFAULT) hashes.

SET NAMES utf8mb4;

INSERT INTO admins
  (id, login_id, password, actived_flag, created)
VALUES
  (1, 'admin01', '$2y$10$2fF8uT.1kwLvTQ5y39GaoetCszuWKnOYKVCdYHuyZmmn0UAmmDIg6', 1, '2026-01-01 09:00:00');

INSERT INTO users
  (id, email, password, name, avatar, status, activation_token, created)
VALUES
  (1, 'anh@example.com', '$2y$10$LnAxqZy/MyNkz7TWCc3A9e9kpIJXNbRbjddH5VsPpqDalfORP5fEu', 'Nguyen Tuan Anh', '', 1, '', '2026-01-10 08:30:00'),
  (2, 'linh@example.com', '$2y$10$LnAxqZy/MyNkz7TWCc3A9e9kpIJXNbRbjddH5VsPpqDalfORP5fEu', 'Tran Ngoc Linh', '', 1, '', '2026-02-15 10:15:00');

INSERT INTO customers
  (id, user_id, code, name, customer_type, email, phone, facebook_url, note, next_contact_at, converted_at, created)
VALUES
  (1, 1, 'KH00001', 'Cong ty Minh Phat', 2, 'contact@minhphat.example', '0901234567', 'https://facebook.com/minhphat', 'Quan tam goi tu van CRM.', '2026-12-28 09:30:00', '2026-03-12 14:00:00', '2026-03-01 09:00:00'),
  (2, 1, 'KH00002', 'Nguyen Thu Ha', 1, 'ha.nguyen@example.com', '0912345678', NULL, 'Dang tim hieu goi dich vu.', '2026-12-24 15:00:00', NULL, '2026-04-18 11:20:00'),
  (3, 1, 'KH00003', 'Studio Sao Mai', 2, 'hello@saomai.example', '0987654321', 'https://www.facebook.com/saomai', 'Khach hang thiet ke website.', NULL, '2026-05-20 10:30:00', '2026-05-02 16:45:00'),
  (4, 2, 'KH00001', 'Cua hang Hoa Lan', 2, 'lan@example.com', '0934567890', 'https://fb.com/hoalan', 'Khach mua goi quan ly ban hang.', '2026-12-27 13:00:00', '2026-07-06 09:15:00', '2026-06-20 13:10:00'),
  (5, 2, 'KH00002', 'Pham Quoc Bao', 1, NULL, '0976543210', NULL, 'Can lien he gio hanh chinh.', '2026-12-25 10:00:00', NULL, '2026-08-08 08:45:00'),
  (6, 2, 'KH00003', 'Trung tam Anh ngu Blue Sky', 2, 'office@bluesky.example', '0961122334', 'https://facebook.com/blueskyenglish', 'Dang su dung goi ho tro hang thang.', NULL, '2026-09-18 15:30:00', '2026-09-01 14:30:00');

INSERT INTO customers
  (id, user_id, code, name, customer_type, email, phone, facebook_url, note, next_contact_at, converted_at, created)
VALUES
  (7, 1, 'KH00004', 'Le Hoang Nam', 1, 'nam.le04@example.com', '0900000007', NULL, 'Quan tam phan mem quan ly ban hang.', '2026-12-22 09:00:00', NULL, '2026-01-14 09:00:00'),
  (8, 1, 'KH00005', 'Nha sach Tri Thuc', 2, 'contact.trithuc@example.com', '0900000008', 'https://facebook.com/trithuc.book', 'Da trao doi nhu cau quan ly chuoi cua hang.', NULL, '2026-02-10 10:00:00', '2026-02-02 10:00:00'),
  (9, 1, 'KH00006', 'Vo Ngoc Mai', 1, 'mai.vo06@example.com', '0900000009', NULL, 'Hen tu van sau gio lam viec.', '2026-12-29 16:00:00', NULL, '2026-02-19 14:30:00'),
  (10, 1, 'KH00007', 'Cong ty Van Tai Dong Duong', 2, 'crm@dongduong.example', '0900000010', 'https://facebook.com/dongduong.logistics', 'Khach hang doanh nghiep dang hoat dong.', NULL, '2026-03-05 08:45:00', '2026-02-28 08:45:00'),
  (11, 1, 'KH00008', 'Nguyen Duc Thang', 1, 'thang.nguyen08@example.com', '0900000011', NULL, 'Can gui bang gia va lich demo.', '2026-12-18 13:30:00', NULL, '2026-03-12 11:10:00'),
  (12, 1, 'KH00009', 'Moc Cafe', 2, 'hello@moccafe.example', '0900000012', 'https://facebook.com/moccafe.vn', 'Quan ly hai chi nhanh tai Ha Noi.', NULL, '2026-03-25 15:00:00', '2026-03-20 15:00:00'),
  (13, 1, 'KH00010', 'Pham Thanh Binh', 1, 'binh.pham10@example.com', '0900000013', NULL, 'Lead tu hoi thao doanh nghiep nho.', '2026-12-23 10:00:00', NULL, '2026-04-03 09:20:00'),
  (14, 1, 'KH00011', 'Thoi Trang May Studio', 2, 'studio@mayfashion.example', '0900000014', 'https://facebook.com/mayfashion', 'Da mua goi CRM tieu chuan.', NULL, '2026-04-16 09:30:00', '2026-04-09 09:30:00'),
  (15, 1, 'KH00012', 'Do Thi Lan Anh', 1, 'lananh.do12@example.com', '0900000015', NULL, 'Quan tam chuc nang cham soc khach hang.', '2026-12-21 14:00:00', NULL, '2026-04-26 16:00:00'),
  (16, 1, 'KH00013', 'Phong Kham An Tam', 2, 'tiepnhan@antam.example', '0900000016', 'https://facebook.com/phongkhamantam', 'Can nhac lich hen va nhac tai kham.', NULL, '2026-05-08 11:00:00', '2026-05-01 11:00:00'),
  (17, 1, 'KH00014', 'Bui Minh Quan', 1, 'quan.bui14@example.com', '0900000017', NULL, 'Da nhan tai lieu gioi thieu.', '2026-12-30 09:00:00', NULL, '2026-05-15 08:40:00'),
  (18, 1, 'KH00015', 'Cong ty Noi That La Xanh', 2, 'sales@laxanh.example', '0900000018', 'https://facebook.com/laxanhinterior', 'Khach hang noi that va thiet ke.', NULL, '2026-05-29 13:15:00', '2026-05-22 13:15:00'),
  (19, 1, 'KH00016', 'Nguyen Kim Ngan', 1, 'ngan.nguyen16@example.com', '0900000019', NULL, 'Hen goi lai khi giam doc co mat.', '2026-12-19 15:00:00', NULL, '2026-06-01 10:20:00'),
  (20, 1, 'KH00017', 'Trung Tam Day Nghe Sao Viet', 2, 'info@saoviet.example', '0900000020', 'https://facebook.com/daynghesaoviet', 'Quan ly hoc vien va tu van tuyen sinh.', NULL, '2026-06-14 10:00:00', '2026-06-07 10:00:00'),
  (21, 1, 'KH00018', 'Tran Gia Huy', 1, 'huy.tran18@example.com', '0900000021', NULL, 'Tim giai phap luu thong tin khach hang.', '2026-12-26 08:30:00', NULL, '2026-06-18 14:00:00'),
  (22, 1, 'KH00019', 'Bao Hiem Thanh Cong', 2, 'support@thanhcong.example', '0900000022', 'https://facebook.com/baohiemthanhcong', 'Khach hang su dung quy trinh tu van.', NULL, '2026-07-02 16:30:00', '2026-06-25 16:30:00'),
  (23, 1, 'KH00020', 'Hoang Thu Trang', 1, 'trang.hoang20@example.com', '0900000023', NULL, 'Can tu van phan quyen nhan vien.', '2026-12-31 10:00:00', NULL, '2026-07-10 09:15:00'),
  (24, 1, 'KH00021', 'Cong ty Su Kien Ban Mai', 2, 'booking@banmai.example', '0900000024', 'https://facebook.com/sukienbanmai', 'Quan ly khach hang su kien va hoi nghi.', NULL, '2026-07-23 14:00:00', '2026-07-16 14:00:00'),
  (25, 1, 'KH00022', 'Dang Quoc Viet', 1, 'viet.dang22@example.com', '0900000025', NULL, 'Da xem ban demo qua Zoom.', '2026-12-20 11:00:00', NULL, '2026-08-01 11:00:00'),
  (26, 1, 'KH00023', 'Hop Tac Xa Rau Sach Green', 2, 'lienhe@greensach.example', '0900000026', 'https://facebook.com/greensach', 'Khach hang nong san sach.', NULL, '2026-08-13 09:00:00', '2026-08-06 09:00:00'),
  (27, 1, 'KH00024', 'Vu Phuong Thao', 1, 'thao.vu24@example.com', '0900000027', NULL, 'Quan tam goi danh cho doanh nghiep moi.', '2026-12-28 13:00:00', NULL, '2026-08-21 15:40:00'),
  (28, 1, 'KH00025', 'Nha Hang Song Hong', 2, 'manager@songhong.example', '0900000028', 'https://facebook.com/nhahang.songhong', 'Theo doi khach dat tiec va khach than thiet.', NULL, '2026-09-04 12:00:00', '2026-08-28 12:00:00'),
  (29, 1, 'KH00026', 'Ly Thanh Phuc', 1, 'phuc.ly26@example.com', '0900000029', NULL, 'Can nhac viec ket noi du lieu cu.', '2026-12-17 09:30:00', NULL, '2026-09-10 09:30:00'),
  (30, 1, 'KH00027', 'Cong Ty Du Lich Bien Viet', 2, 'tour@bienviet.example', '0900000030', 'https://facebook.com/dulichbienviet', 'Da chuyen doi thanh khach hang.', NULL, '2026-09-22 10:00:00', '2026-09-15 10:00:00'),
  (31, 1, 'KH00028', 'Nguyen Hoai Thu', 1, 'thu.nguyen28@example.com', '0900000031', NULL, 'Lead can goi lai trong tuan.', '2026-12-24 14:00:00', NULL, '2026-10-03 14:00:00'),
  (32, 1, 'KH00029', 'Cong Ty Ky Thuat Minh Chau', 2, 'contact@minhchau.example', '0900000032', 'https://facebook.com/minhchau.tech', 'Khach hang linh vuc ky thuat.', NULL, '2026-10-16 15:30:00', '2026-10-09 15:30:00'),
  (33, 1, 'KH00030', 'Mai Anh Kiet', 1, 'kiet.mai30@example.com', '0900000033', NULL, 'Can gui them tai lieu tham khao.', '2026-12-29 08:00:00', NULL, '2026-11-01 08:00:00'),
  (34, 2, 'KH00004', 'Hoang Minh Duc', 1, 'duc.hoang04@example.com', '0900000034', NULL, 'Lead tu nguon gioi thieu cua ban hang.', '2026-12-20 09:00:00', NULL, '2026-01-12 09:00:00'),
  (35, 2, 'KH00005', 'Cua Hang May Moc Phuong Nam', 2, 'info@phuongnam.example', '0900000035', 'https://facebook.com/maymocphuongnam', 'Da mua dich vu quan ly khach hang.', NULL, '2026-02-06 10:30:00', '2026-01-30 10:30:00'),
  (36, 2, 'KH00006', 'Nguyen Le Thuy', 1, 'thuy.nguyen06@example.com', '0900000036', NULL, 'Quan tam bao cao doanh thu theo thang.', '2026-12-27 15:00:00', NULL, '2026-02-16 15:00:00'),
  (37, 2, 'KH00007', 'Cong Ty Sua Chua Tien Dat', 2, 'care@tiendat.example', '0900000037', 'https://facebook.com/suachuatien.dat', 'Theo doi yeu cau sua chua va bao tri.', NULL, '2026-03-02 09:15:00', '2026-02-23 09:15:00'),
  (38, 2, 'KH00008', 'Pham Thi Hong', 1, 'hong.pham08@example.com', '0900000038', NULL, 'De nghi lien he qua email buoi sang.', '2026-12-18 08:30:00', NULL, '2026-03-08 08:30:00'),
  (39, 2, 'KH00009', 'Nong San Que Huong', 2, 'hello@quehuong.example', '0900000039', 'https://facebook.com/nongsanquehuong', 'Khach hang ban hang truc tuyen.', NULL, '2026-03-21 13:00:00', '2026-03-14 13:00:00'),
  (40, 2, 'KH00010', 'Doan Van Long', 1, 'long.doan10@example.com', '0900000040', NULL, 'Dang so sanh cac phuong an CRM.', '2026-12-23 11:00:00', NULL, '2026-03-30 11:00:00'),
  (41, 2, 'KH00011', 'Truong Mam Non Hoa Mi', 2, 'vanphong@hoami.example', '0900000041', 'https://facebook.com/mamnonhoami', 'Quan ly phu huynh va tu van ghi danh.', NULL, '2026-04-12 10:00:00', '2026-04-05 10:00:00'),
  (42, 2, 'KH00012', 'Nguyen Phuong Linh', 1, 'linh.nguyen12@example.com', '0900000042', NULL, 'Can hen trao doi voi quan ly.', '2026-12-30 16:00:00', NULL, '2026-04-20 16:00:00'),
  (43, 2, 'KH00013', 'Cong Ty In An Phuoc Loc', 2, 'donhang@phuocloc.example', '0900000043', 'https://facebook.com/inanphuocloc', 'Khach hang dich vu in va thiet ke.', NULL, '2026-05-03 14:30:00', '2026-04-26 14:30:00'),
  (44, 2, 'KH00014', 'Le Van Khoa', 1, 'khoa.le14@example.com', '0900000044', NULL, 'Quan tam luu lich su cham soc.', '2026-12-21 09:00:00', NULL, '2026-05-11 09:00:00'),
  (45, 2, 'KH00015', 'Cua Hang Xe Dap Thanh Nien', 2, 'shop@thanhnien.example', '0900000045', 'https://facebook.com/xedapthanhnien', 'Da mua goi quan ly cua hang.', NULL, '2026-05-25 10:00:00', '2026-05-18 10:00:00'),
  (46, 2, 'KH00016', 'Vo Thu Ha', 1, 'ha.vo16@example.com', '0900000046', NULL, 'Can tu van cach nhap khach hang.', '2026-12-26 13:30:00', NULL, '2026-06-02 13:30:00'),
  (47, 2, 'KH00017', 'Cong Ty Duoc Pham Hoa Binh', 2, 'hotro@hoabinhpharma.example', '0900000047', 'https://facebook.com/duocphamhoabinh', 'Theo doi dai ly va nha thuoc.', NULL, '2026-06-15 08:30:00', '2026-06-08 08:30:00'),
  (48, 2, 'KH00018', 'Nguyen Tien Dat', 1, 'dat.nguyen18@example.com', '0900000048', NULL, 'Lead tu trang dang ky tu van.', '2026-12-19 14:00:00', NULL, '2026-06-22 14:00:00'),
  (49, 2, 'KH00019', 'Trung Tam Ngoai Ngu Horizon', 2, 'hello@horizon.example', '0900000049', 'https://facebook.com/horizon.language', 'Quan ly hoc vien va lich khai giang.', NULL, '2026-07-05 09:45:00', '2026-06-28 09:45:00'),
  (50, 2, 'KH00020', 'Pham Ngoc Yen', 1, 'yen.pham20@example.com', '0900000050', NULL, 'Can goi lai sau khi tham khao.', '2026-12-31 09:00:00', NULL, '2026-07-13 09:00:00'),
  (51, 2, 'KH00021', 'Nha Khoa Kim Cuong', 2, 'care@kimcuongdental.example', '0900000051', 'https://facebook.com/nhakhoakimcuong', 'Khach hang phong kham nha khoa.', NULL, '2026-07-26 16:00:00', '2026-07-19 16:00:00'),
  (52, 2, 'KH00022', 'Tran Hoai Phuong', 1, 'phuong.tran22@example.com', '0900000052', NULL, 'Quan tam ket noi voi kenh Facebook.', '2026-12-22 10:30:00', NULL, '2026-08-03 10:30:00'),
  (53, 2, 'KH00023', 'Cong Ty Bao Ve Dai Tin', 2, 'office@daitin.example', '0900000053', 'https://facebook.com/baovedaitin', 'Can theo doi hop dong va gia han.', NULL, '2026-08-16 11:00:00', '2026-08-09 11:00:00'),
  (54, 2, 'KH00024', 'Bui Quang Hieu', 1, 'hieu.bui24@example.com', '0900000054', NULL, 'De nghi gui bang gia qua email.', '2026-12-28 15:30:00', NULL, '2026-08-24 15:30:00'),
  (55, 2, 'KH00025', 'Cong Ty Nong Nghiep Tay Nguyen', 2, 'lienhe@taynguyenagri.example', '0900000055', 'https://facebook.com/nongnghieptaynguyen', 'Khach hang phan phoi nong san.', NULL, '2026-09-06 09:00:00', '2026-08-30 09:00:00'),
  (56, 2, 'KH00026', 'Nguyen Bao Tram', 1, 'tram.nguyen26@example.com', '0900000056', NULL, 'Can hoi them ve bao mat du lieu.', '2026-12-17 10:00:00', NULL, '2026-09-12 10:00:00'),
  (57, 2, 'KH00027', 'Khach San Vuon Pho', 2, 'booking@vuonpho.example', '0900000057', 'https://facebook.com/khachsanvuonpho', 'Quan ly dat phong va khach doan.', NULL, '2026-09-25 13:30:00', '2026-09-18 13:30:00'),
  (58, 2, 'KH00028', 'Hoang Gia Bao', 1, 'bao.hoang28@example.com', '0900000058', NULL, 'Lead can xem lai vao cuoi thang.', '2026-12-24 09:00:00', NULL, '2026-10-06 09:00:00'),
  (59, 2, 'KH00029', 'Cong Ty Truyen Thong NetViet', 2, 'contact@netvietmedia.example', '0900000059', 'https://facebook.com/netvietmedia', 'Khach hang su dung dich vu marketing.', NULL, '2026-10-19 15:00:00', '2026-10-12 15:00:00'),
  (60, 2, 'KH00030', 'Dang Thi My Duyen', 1, 'duyen.dang30@example.com', '0900000060', NULL, 'Can hen demo truc tiep.', '2026-12-29 14:30:00', NULL, '2026-11-04 14:30:00');

INSERT INTO customer_activities
  (id, user_id, customer_id, activity_type, activity_at, content, next_contact_at, created)
VALUES
  (1, 1, 1, 1, '2026-12-26 09:00:00', 'Goi dien xac nhan nhu cau va hen gui bao gia.', '2026-12-28 09:30:00', '2026-12-26 09:00:00'),
  (2, 1, 2, 3, '2026-12-20 15:00:00', 'Gui thong tin goi dich vu qua tin nhan.', '2026-12-24 15:00:00', '2026-12-20 15:00:00'),
  (3, 1, 3, 2, '2026-11-10 10:30:00', 'Gap khach hang de chot yeu cau website.', NULL, '2026-11-10 10:30:00'),
  (4, 2, 4, 4, '2026-12-26 11:00:00', 'Gui hoa don va xac nhan lich thanh toan.', '2026-12-27 13:00:00', '2026-12-26 11:00:00'),
  (5, 2, 5, 1, '2026-12-19 10:00:00', 'Goi dien nhung chua ket noi duoc.', '2026-12-25 10:00:00', '2026-12-19 10:00:00'),
  (6, 2, 6, 5, '2026-12-15 14:00:00', 'Trao doi lich gia han goi ho tro.', NULL, '2026-12-15 14:00:00');

INSERT INTO orders
  (id, user_id, customer_id, order_code, order_date, product_name, quantity, unit_price, total_amount, payment_status, paid_amount, note, created)
VALUES
  (1, 1, 1, 'DH000001', '2026-03-12', 'Goi CRM Tieu chuan', 1, 12000000, 12000000, 3, 12000000, 'Da thanh toan du.', '2026-03-12 14:10:00'),
  (2, 1, 1, 'DH000002', '2026-11-05', 'Dao tao su dung CRM', 2, 2500000, 5000000, 2, 2000000, 'Con lai thanh toan sau buoi dao tao.', '2026-11-05 10:00:00'),
  (3, 1, 3, 'DH000003', '2026-05-20', 'Thiet ke website', 1, 18000000, 18000000, 1, 0, 'Cho xac nhan thanh toan.', '2026-05-20 10:40:00'),
  (4, 1, 3, 'DH000004', '2026-06-02', 'Bo sung trang gioi thieu', 1, 3000000, 3000000, 4, 0, 'Don hang da huy.', '2026-06-02 09:00:00'),
  (5, 2, 4, 'DH000001', '2026-07-06', 'Goi quan ly ban hang', 1, 8500000, 8500000, 3, 8500000, 'Da hoan tat.', '2026-07-06 09:30:00'),
  (6, 2, 4, 'DH000002', '2026-12-01', 'Goi ho tro thang 12', 1, 1800000, 1800000, 2, 900000, 'Con mot nua chua thanh toan.', '2026-12-01 12:00:00'),
  (7, 2, 6, 'DH000003', '2026-09-18', 'Goi CRM Doanh nghiep', 1, 24000000, 24000000, 1, 0, 'Chua thanh toan.', '2026-09-18 15:45:00'),
  (8, 2, 6, 'DH000004', '2026-10-03', 'Tu van quy trinh cham soc', 1, 4000000, 4000000, 4, 0, 'Khach huy yeu cau.', '2026-10-03 16:20:00');