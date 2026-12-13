<script setup>
// [Admin] Quản lý user > tìm kiếm (No2).
// Quyền thật kiểm tra ở API (admin_user.php gọi require_admin()); màn hình này chỉ hiển thị.
// Mặc định localhost:8000 (không dùng 127.0.0.1): cookie SameSite=Lax chỉ được gửi khi Vue (localhost:5173) và API cùng site.
// Khi khung final-frontend (#23) có src/services/api.js thì thay hàm request() bên dưới bằng api.js.
import { onMounted, reactive, ref } from 'vue'

const API_BASE = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/$/, '')
const ENDPOINT = `${API_BASE}/app/controller/admin_user.php`

const STATUS_LABELS = { 0: 'Chưa kích hoạt', 1: 'Hoạt động', 2: 'Bị khóa' }

const filters = reactive({ status: '', q: '', reset_requested: false })
const perPage = ref(10)
const page = ref(1)
const users = ref([])
const pagination = ref({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const loading = ref(false)
const notice = ref(null) // { type: 'success' | 'error', text }
const preview = ref(null) // URL ảnh đang xem lớn
const confirmBox = ref(null) // { text, okLabel, run }
const busy = ref(false)

async function request(method, query = {}, body = null) {
  const url = new URL(ENDPOINT)
  Object.entries(query).forEach(([key, value]) => url.searchParams.set(key, value))
  const response = await fetch(url, {
    method,
    credentials: 'include',
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : null,
  })
  let json = null
  try {
    json = await response.json()
  } catch {
    json = { success: false, message: 'Không đọc được phản hồi từ máy chủ.' }
  }
  if (response.status === 401) {
    window.location.href = '/login'
  }
  return { ok: response.ok && json.success, status: response.status, json }
}

async function load() {
  loading.value = true
  const query = { page: page.value, per_page: perPage.value }
  if (filters.status !== '') query.status = filters.status
  if (filters.q.trim() !== '') query.q = filters.q.trim()
  if (filters.reset_requested) query.reset_requested = 1
  const { ok, json } = await request('GET', query)
  loading.value = false
  if (!ok) {
    notice.value = { type: 'error', text: json.message }
    return
  }
  users.value = json.data.items
  pagination.value = json.data.pagination
  page.value = json.data.pagination.page
}

function search() {
  page.value = 1
  notice.value = null
  load()
}

function goTo(target) {
  if (target < 1 || target > pagination.value.total_pages || target === page.value) return
  page.value = target
  load()
}

function changePerPage() {
  page.value = 1
  load()
}

function avatarUrl(user) {
  return user.avatar ? `${API_BASE}/web/avatar/${encodeURIComponent(user.avatar)}` : ''
}

function formatDate(value) {
  return value ? value.slice(0, 16) : '' // "Y-m-d H:i:s" → "Y-m-d H:i"
}

function ask(text, okLabel, run) {
  confirmBox.value = { text, okLabel, run }
}

async function confirmOk() {
  const box = confirmBox.value
  if (!box || busy.value) return
  busy.value = true
  const { ok, json } = await box.run()
  busy.value = false
  confirmBox.value = null
  notice.value = { type: ok ? 'success' : 'error', text: json.message }
  load() // trạng thái có thể đã đổi (kể cả khi lỗi 409 do admin khác vừa xử lý)
}

function lock(user) {
  ask(`Bạn có chắc chắn muốn khóa tài khoản ${user.email}?`, 'Khóa', () =>
    request('PUT', { id: user.id }, { action: 'lock' }))
}

function unlock(user) {
  ask(`Mở khóa tài khoản ${user.email}?`, 'Mở khóa', () =>
    request('PUT', { id: user.id }, { action: 'unlock' }))
}

function remove(user) {
  ask(`Bạn có chắc chắn muốn xóa tài khoản ${user.email}?`, 'Xóa', () =>
    request('DELETE', { id: user.id }))
}

function resetPassword(user) {
  ask(`Cấp lại mật khẩu cho ${user.email}? Mật khẩu mới sẽ được gửi qua email.`, 'Cấp lại', () =>
    request('PUT', { id: user.id }, { action: 'reset_password' }))
}

function onKeydown(event) {
  if (event.key !== 'Escape') return
  if (preview.value) preview.value = null
  else if (confirmBox.value && !busy.value) confirmBox.value = null
}

onMounted(() => {
  load()
  window.addEventListener('keydown', onKeydown)
})
</script>

<template>
  <section class="user-list">
    <h1>Quản lý user</h1>

    <form class="filters" @submit.prevent="search">
      <label>
        Trạng thái
        <select v-model="filters.status" name="status">
          <option value="">Tất cả</option>
          <option v-for="(label, value) in STATUS_LABELS" :key="value" :value="value">{{ label }}</option>
        </select>
      </label>
      <label>
        Từ khóa
        <input v-model="filters.q" name="q" type="text" maxlength="100" placeholder="Email hoặc tên" />
      </label>
      <label class="checkbox">
        <input v-model="filters.reset_requested" name="reset_requested" type="checkbox" />
        Yêu cầu reset
      </label>
      <button type="submit" :disabled="loading">Tìm kiếm</button>
    </form>

    <p v-if="notice" :class="['notice', notice.type]" role="status">{{ notice.text }}</p>

    <div class="summary">
      <strong>Số user tìm thấy: {{ pagination.total }}</strong>
      <label>
        Hiển thị
        <select v-model.number="perPage" name="per_page" @change="changePerPage">
          <option :value="10">10</option>
          <option :value="20">20</option>
        </select>
        dòng / trang
      </label>
    </div>

    <table>
      <thead>
        <tr>
          <th>STT</th>
          <th>Avatar</th>
          <th>Email</th>
          <th>Tên hiển thị</th>
          <th>Trạng thái</th>
          <th>Ngày đăng ký</th>
          <th>Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <tr v-if="!loading && users.length === 0">
          <td colspan="7" class="empty">Không có user phù hợp.</td>
        </tr>
        <tr v-for="(user, index) in users" :key="user.id">
          <td>{{ (pagination.page - 1) * pagination.per_page + index + 1 }}</td>
          <td>
            <button v-if="user.avatar" type="button" class="avatar-button" :title="`Xem ảnh ${user.email}`" @click="preview = avatarUrl(user)">
              <img :src="avatarUrl(user)" :alt="`Avatar ${user.email}`" class="avatar" />
            </button>
            <span v-else class="avatar default-avatar" aria-label="Ảnh mặc định">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4.2" /><path d="M3.5 21c0-4.4 3.8-7.5 8.5-7.5s8.5 3.1 8.5 7.5z" /></svg>
            </span>
          </td>
          <td>{{ user.email }}</td>
          <td>{{ user.name }}</td>
          <td><span :class="['status', `status-${user.status}`]">{{ STATUS_LABELS[user.status] }}</span></td>
          <td>{{ formatDate(user.created) }}</td>
          <td>
            <div class="actions">
              <button v-if="user.reset_requested === 1" type="button" @click="resetPassword(user)">Reset mật khẩu</button>
              <button v-if="user.status === 1" type="button" @click="lock(user)">Khóa</button>
              <button v-if="user.status === 2" type="button" @click="unlock(user)">Mở khóa</button>
              <button type="button" class="danger" @click="remove(user)">Xóa</button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>

    <nav v-if="pagination.total_pages > 1" class="pager" aria-label="Phân trang">
      <button type="button" :disabled="pagination.page <= 1" @click="goTo(pagination.page - 1)">‹ Trước</button>
      <button
        v-for="n in pagination.total_pages"
        :key="n"
        type="button"
        :class="{ current: n === pagination.page }"
        :aria-current="n === pagination.page ? 'page' : null"
        @click="goTo(n)"
      >{{ n }}</button>
      <button type="button" :disabled="pagination.page >= pagination.total_pages" @click="goTo(pagination.page + 1)">Sau ›</button>
    </nav>

    <!-- Popup XEM ẢNH: nút Đóng, nút ×, bấm ra ngoài cũng đóng -->
    <div v-if="preview" class="overlay" @click.self="preview = null">
      <div class="dialog image-dialog" role="dialog" aria-modal="true" aria-label="Xem ảnh">
        <button type="button" class="close-x" aria-label="Đóng" @click="preview = null">×</button>
        <img :src="preview" alt="Ảnh đại diện cỡ lớn" />
        <div class="dialog-actions"><button type="button" @click="preview = null">Đóng</button></div>
      </div>
    </div>

    <!-- Hộp thoại xác nhận: Cancel đóng, OK mới gọi API -->
    <div v-if="confirmBox" class="overlay" @click.self="!busy && (confirmBox = null)">
      <div class="dialog" role="alertdialog" aria-modal="true">
        <p>{{ confirmBox.text }}</p>
        <div class="dialog-actions">
          <button type="button" :disabled="busy" @click="confirmBox = null">Cancel</button>
          <button type="button" class="primary" :disabled="busy" @click="confirmOk">{{ busy ? 'Đang xử lý…' : 'OK' }}</button>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.user-list { max-width: 1100px; margin: 0 auto; padding: 16px; font-size: 14px; }
.filters { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; margin-bottom: 12px; }
.filters label { display: flex; flex-direction: column; gap: 4px; }
.filters .checkbox { flex-direction: row; align-items: center; padding-bottom: 6px; }
input[type='text'], select { padding: 6px 8px; border: 1px solid #c8c8c8; border-radius: 4px; }
button { padding: 6px 12px; border: 1px solid #c8c8c8; border-radius: 4px; background: #fff; cursor: pointer; }
button:disabled { opacity: 0.5; cursor: default; }
button.primary { background: #1f6feb; border-color: #1f6feb; color: #fff; }
button.danger { color: #c62828; border-color: #e3a5a5; }
.summary { display: flex; justify-content: space-between; align-items: center; margin: 8px 0; }
table { width: 100%; border-collapse: collapse; }
th, td { border-bottom: 1px solid #e5e5e5; padding: 8px; text-align: left; vertical-align: middle; }
th { background: #f6f7f9; }
.empty { text-align: center; color: #777; }
.avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; display: block; }
.avatar-button { display: block; padding: 0; border: 0; background: none; border-radius: 50%; line-height: 0; }
.default-avatar { background: #e4e6eb; display: flex; align-items: flex-end; justify-content: center; overflow: hidden; }
.default-avatar svg { width: 80%; height: 80%; fill: #b0b3b8; }
.status-0 { color: #8a6d00; }
.status-1 { color: #1b7f3b; }
.status-2 { color: #c62828; }
.actions { display: flex; flex-wrap: wrap; gap: 6px; }
.notice { padding: 8px 12px; border-radius: 4px; }
.notice.success { background: #e7f6ec; color: #1b5e20; }
.notice.error { background: #fdecea; color: #b71c1c; }
.pager { display: flex; gap: 4px; justify-content: center; margin-top: 12px; }
.pager .current { background: #1f6feb; border-color: #1f6feb; color: #fff; }
.overlay { position: fixed; inset: 0; background: rgba(0, 0, 0, 0.5); display: flex; align-items: center; justify-content: center; z-index: 100; }
.dialog { position: relative; background: #fff; border-radius: 8px; padding: 20px; min-width: 320px; max-width: 90vw; }
.image-dialog img { display: block; max-width: 80vw; max-height: 75vh; margin: 8px auto; }
.close-x { position: absolute; top: 6px; right: 8px; border: 0; font-size: 22px; line-height: 1; padding: 2px 8px; }
.dialog-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px; }
</style>
