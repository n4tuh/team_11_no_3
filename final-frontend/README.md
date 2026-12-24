# CRM Team 11 — Frontend

Ứng dụng Vue 3.5 dùng chung cho các màn hình user và admin. Node 26.x LTS là chuẩn nhóm ghi trong README gốc; Node 24.15+ cũng được hỗ trợ bởi các dependency hiện tại. Phiên bản hiện có tại máy triển khai là Node 24.17.0.

## Cài và chạy

PHP API phải chạy tại `http://localhost:8000`. Từ terminal khác:

```bash
cd final-frontend
npm ci
npm run dev
```

Vite chạy tại `http://localhost:5173`. Dùng `localhost` cho cả API và giao diện để cookie session `SameSite=Lax` được gửi đúng. Vite giữ cố định cổng 5173; nếu cổng đã bận, dừng tiến trình khác dùng cổng đó thay vì đổi sang một địa chỉ ngoài danh sách CORS của API.

Base URL mặc định là `http://localhost:8000`. Nếu môi trường khác cần đổi, sao chép `.env.example` thành `.env.local`, chỉnh `VITE_API_BASE_URL`, rồi khởi động lại Vite:

```env
VITE_API_BASE_URL=http://localhost:8000
```

## Router và nơi thêm view

Routes hiện có:

| Route | Role | Mục đích |
|---|---|---|
| `/login` | Public | Điểm gắn màn hình đăng nhập của Hùng. |
| `/admin` | admin | Home admin, hiện là placeholder. |
| `/admin/users` | admin | Quản lý user. |
| `/user` | user | Home user, hiện là placeholder. |
| `/user/profile` | user | Hồ sơ user. |
| `/user/customers`, `/user/orders`, `/user/reports` | user | Điểm gắn view của nhóm. |

Thêm file view trong `src/views/<role>/`, import vào `src/router/index.js`, rồi thêm route con dưới `/admin` hoặc `/user`. Route cha đặt `requiresAuth` và `role`; guard chỉ định tuyến. PHP vẫn là nơi quyết định quyền thật. Route con theo role không tồn tại cũng giữ guard trước khi hiện trang không tìm thấy.

Vite dev tự trả `index.html` cho URL sâu. Nếu deploy production bằng web server, cấu hình các URL của ứng dụng không khớp file/tài nguyên tĩnh trả về `index.html` để Vue Router xử lý.

Route `/login` trong `src/router/index.js` là điểm gắn UI đăng nhập. Hùng có thể thay `PlaceholderView` bằng view đăng nhập, dùng hàm `login()` và `homeRouteForRole(role)`:

```js
import { useRouter } from 'vue-router'
import { login } from '../../services/auth.js'
import { homeRouteForRole } from '../../router/index.js'

const router = useRouter()

// Đặt trong hàm submit của form; các giá trị và ref lấy từ form đăng nhập.
try {
  const result = await login({ login_id, password })
  if (result.ok) {
    await router.replace(homeRouteForRole(result.body.data.role))
  } else {
    errors.value = result.body.errors
    message.value = result.body.message
  }
} catch (error) {
  message.value = error.message
}
```

POST đăng nhập trả 401 khi sai thông tin và 403 khi tài khoản chưa kích hoạt/bị khóa; giữ các message này trên form. Lỗi 422 nằm trong `body.errors` theo tên trường.

`src/services/session.js` chứa trạng thái reactive dùng chung: `user` là tài khoản hiện tại, `loaded` cho biết đã kiểm tra phiên hay chưa. Header đọc trực tiếp `session.user`, nên cập nhật tên/avatar không cần phát event hoặc truyền store qua component.

## Gọi API

Dùng `api()` từ `src/services/api.js`. Hàm tự lấy base URL, gửi cookie session và trả cùng một định dạng `{ ok, status, body }`. `body` giữ envelope của PHP: `{ success, code, message, data, errors }`.

```js
import { api } from '../services/api.js'

const { ok, status, body } = await api('/app/controller/admin_user.php', {
  method: 'GET',
  query: { page: 1, per_page: 10 },
})

if (!ok) {
  notice.value = body.message
  fieldErrors.value = body.errors
}
```

Với JSON, truyền object vào `body`; hàm tự serialize và đặt Content-Type:

```js
await api('/app/controller/profile.php', {
  method: 'PUT',
  query: { action: 'password' },
  body: { current_password, new_password, new_password_confirm },
})
```

Với upload, truyền `FormData` trực tiếp. Không tự đặt multipart Content-Type vì trình duyệt cần thêm boundary:

```js
const form = new FormData()
form.append('name', name)
form.append('avatar', file)
await api('/app/controller/profile.php', { method: 'POST', body: form })
```

- 401 từ request nghiệp vụ đã đăng nhập xóa phiên phía giao diện và tải trang `/login`; request đăng nhập và kiểm tra session đầu trang tắt điều hướng tự động.
- 403 và 422 giữ message/errors trong `body` để view quyết định cách hiển thị.
- Lỗi mạng hoặc JSON sai định dạng ném `Error` thông thường; có `status` (0 khi chưa nhận HTTP response) và `body` khi đọc được. Bọc request trong `try/catch` và luôn dọn cờ `loading`/`saving` trong `finally`.
- Không đọc cookie bằng JavaScript. Xác minh session bằng GET `/app/controller/login.php` sau khi đăng nhập thành công.
- API nghiệp vụ vẫn phải kiểm tra role và session trong PHP. Không lấy role từ localStorage.

## Thành phần chính

- `src/services/api.js`: URL, cookie, JSON/FormData và envelope lỗi.
- `src/services/session.js`: trạng thái phiên reactive dùng chung.
- `src/services/auth.js`: các hàm `ensureSession()`, `login()`, `logout()` và `updateProfile()`.
- `src/router/index.js`: routes, role guard và `homeRouteForRole()`.
- `src/layouts/AppLayout.vue`: layout và menu theo vai trò.
- `src/components/layout/AppHeader.vue`: avatar, tên, dropdown và Logout.
- `src/views/admin/UserListView.vue`, `src/views/user/ProfileView.vue`: view sẵn có, gọi API qua helper dùng chung.

## Kiểm tra

```bash
npm test
npm run build
npm run dev
```

Phân trang, xác nhận và popup ảnh hiện vẫn nằm trong UserListView; tách thành component dùng chung sẽ xem xét sau khi khung chính ổn định.
