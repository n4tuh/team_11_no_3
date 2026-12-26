<script setup>
import { computed, onMounted, reactive, ref } from 'vue'

const API_BASE = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/$/, '')
const CUSTOMER_URL = `${API_BASE}/app/controller/customer.php`
const emit = defineEmits(['create', 'edit', 'details'])
const searchTerm = ref('')
const filterForm = reactive({ customer_type: [], created_from: '', created_to: '', needs_contact: false })
const actionError = ref('')
const deletingId = ref(null)
const customers = ref([])
const loading = ref(true)
const error = ref('')
const filterError = ref('')
const actionSuccess = ref('')
const page = ref(1)
const perPage = ref(10)
const pagination = reactive({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const visibleCustomers = computed(() => customers.value)
const displayedTotal = computed(() => pagination.total)

function currentFilters() {
  return {
    q: searchTerm.value.trim(),
    customer_type: [...filterForm.customer_type],
    created_from: filterForm.created_from,
    created_to: filterForm.created_to,
    needs_contact: filterForm.needs_contact ? 1 : 0,
  }
}

function validDate(value) {
  if (!value) return true
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false
  if (value < '1000-01-01') return false
  const parsed = new Date(`${value}T00:00:00Z`)
  return !Number.isNaN(parsed.valueOf()) && parsed.toISOString().slice(0, 10) === value
}

function validateDateFilters() {
  filterError.value = ''
  if (!validDate(filterForm.created_from) || !validDate(filterForm.created_to)) {
    filterError.value = 'Ngày tạo không hợp lệ.'
    return false
  }
  if (filterForm.created_from && filterForm.created_to && filterForm.created_from > filterForm.created_to) {
    filterError.value = 'Ngày tạo từ phải trước hoặc bằng Ngày tạo đến.'
    return false
  }
  return true
}

async function load() {
  if (!validateDateFilters()) return
  loading.value = true
  error.value = ''
  const query = new URLSearchParams()
  const filters = currentFilters()
  if (filters.q) query.set('q', filters.q)
  filters.customer_type.forEach((type) => query.append('customer_type[]', String(type)))
  if (filters.created_from) query.set('created_from', filters.created_from)
  if (filters.created_to) query.set('created_to', filters.created_to)
  if (filters.needs_contact) query.set('needs_contact', '1')
  query.set('page', String(page.value))
  query.set('per_page', String(perPage.value))

  try {
    const response = await fetch(`${CUSTOMER_URL}?${query.toString()}`, { credentials: 'include' })
    let body
    try {
      body = await response.json()
    } catch {
      body = { success: false, message: 'Máy chủ trả về dữ liệu không hợp lệ.' }
    }
    if (response.status === 401 || response.status === 403) {
      error.value = 'Phiên đăng nhập không hợp lệ hoặc đã hết hạn. Vui lòng đăng nhập lại.'
      return
    }
    if (!response.ok || !body.success) {
      error.value = body.message || 'Không tải được danh sách khách hàng.'
      return
    }
    customers.value = body.data.items
    Object.assign(pagination, body.data.pagination)
    page.value = body.data.pagination.page
  } catch {
    error.value = 'Không kết nối được máy chủ.'
  } finally {
    loading.value = false
  }
}

function submitSearch() {
  if (!validateDateFilters()) return
  page.value = 1
  actionError.value = ''
  actionSuccess.value = ''
  load()
}

function changePerPage(event) {
  perPage.value = Number(event.target.value)
  page.value = 1
  load()
}

function changePage(targetPage) {
  if (targetPage < 1 || targetPage > pagination.total_pages || targetPage === page.value) return
  page.value = targetPage
  load()
}

function customerTypeLabel(customer) {
  return Number(customer.customer_type) === 2 ? 'Khách hàng' : 'Lead'
}

function formatDate(value) {
  return value ? String(value).slice(0, 10) : '—'
}

function formatMoney(value) {
  const amount = Number(value)
  return amount > 0 ? new Intl.NumberFormat('vi-VN').format(amount) + ' đ' : '—'
}

async function confirmDelete(customer) {
  if (!window.confirm(`Bạn có chắc chắn muốn xóa khách hàng ${customer.code} – ${customer.name}?`)) return
  actionError.value = ''
  deletingId.value = customer.id
  try {
    const response = await fetch(`${CUSTOMER_URL}?id=${encodeURIComponent(customer.id)}`, {
      method: 'DELETE',
      credentials: 'include',
    })
    let body
    try {
      body = await response.json()
    } catch {
      body = { success: false, message: 'Máy chủ trả về dữ liệu không hợp lệ.' }
    }
    if (response.status === 401 || response.status === 403) {
      actionError.value = 'Phiên đăng nhập không hợp lệ hoặc đã hết hạn. Vui lòng đăng nhập lại.'
      return
    }
    if (!response.ok || !body.success) {
      actionError.value = body.message || 'Không thể xóa khách hàng.'
      return
    }
    actionSuccess.value = body.message || 'Đã xóa khách hàng.'
    await load()
  } catch {
    actionError.value = 'Không kết nối được máy chủ.'
  } finally {
    deletingId.value = null
  }
}

function exportCsv() {
  if (!validateDateFilters()) return
  const filters = currentFilters()
  const query = new URLSearchParams()
  query.set('q', filters.q)
  query.set('created_from', filters.created_from)
  query.set('created_to', filters.created_to)
  query.set('needs_contact', String(filters.needs_contact))
  filters.customer_type.forEach((type) => query.append('customer_type[]', String(type)))
  window.location.assign(`${API_BASE}/app/controller/customer_csv.php?${query.toString()}`)
}

onMounted(load)
</script>

<template>
  <main class="customer-list">
    <header class="page-heading">
      <div>
        <p class="eyebrow">HỒ SƠ KINH DOANH</p>
        <h1>Khách hàng</h1>
      </div>
      <button class="button button-primary" type="button" @click="emit('create')">
        <span aria-hidden="true">+</span>
        Thêm khách hàng
      </button>
    </header>

    <form class="filters" role="search" @submit.prevent="submitSearch">
      <label class="search-field">
        Từ khóa
        <input
          v-model="searchTerm"
          name="q"
          type="search"
          maxlength="100"
          placeholder="Mã, tên, email hoặc số điện thoại"
        />
      </label>
      <fieldset class="type-filters">
        <legend>Phân loại</legend>
        <label><input v-model="filterForm.customer_type" type="checkbox" :value="1" /> Lead</label>
        <label><input v-model="filterForm.customer_type" type="checkbox" :value="2" /> Khách hàng</label>
      </fieldset>
      <label>
        Ngày tạo từ
        <input v-model="filterForm.created_from" type="date" name="created_from" />
      </label>
      <label>
        Ngày tạo đến
        <input v-model="filterForm.created_to" type="date" name="created_to" />
      </label>
      <label class="needs-contact">
        <input v-model="filterForm.needs_contact" type="checkbox" name="needs_contact" />
        Cần chăm sóc
      </label>
      <div class="filter-actions">
        <button class="button button-search" type="submit" :disabled="loading">Tìm kiếm</button>
        <button class="button button-export" type="button" :disabled="loading" @click="exportCsv">Xuất CSV</button>
      </div>
    </form>

    <p v-if="filterError" class="state state-error" role="alert">{{ filterError }}</p>
    <p v-if="error || actionError" class="state state-error" role="alert">{{ actionError || error }}</p>
    <p v-if="actionSuccess" class="state state-success" role="status">{{ actionSuccess }}</p>
    <div v-else-if="loading" class="state state-loading" role="status" aria-live="polite">
      <span class="spinner" aria-hidden="true"></span>
      <span>Đang tải danh sách khách hàng…</span>
    </div>

    <template v-else>
      <div class="list-summary">
        <p><strong>{{ displayedTotal }}</strong> khách hàng phù hợp</p>
        <label class="page-size">
          Số dòng
          <select v-model.number="perPage" aria-label="Số dòng mỗi trang" @change="changePerPage">
            <option :value="10">10</option>
            <option :value="20">20</option>
          </select>
        </label>
      </div>

      <div v-if="visibleCustomers.length" class="table-scroll">
        <table>
          <thead>
            <tr>
              <th scope="col">STT</th>
              <th scope="col">Mã</th>
              <th scope="col">Tên khách hàng</th>
              <th scope="col">Phân loại</th>
              <th scope="col">Email</th>
              <th scope="col">Điện thoại</th>
              <th scope="col">Facebook</th>
              <th scope="col">Số đơn</th>
              <th scope="col">Doanh thu</th>
              <th scope="col">Hẹn chăm sóc</th>
              <th scope="col"><span class="visually-hidden">Thao tác</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(customer, index) in visibleCustomers" :key="customer.id">
              <td>{{ (pagination.page - 1) * pagination.per_page + index + 1 }}</td>
              <td class="customer-code">{{ customer.code }}</td>
              <td>
                <button class="name-link" type="button" @click="emit('details', customer)">
                  {{ customer.name }}
                </button>
              </td>
              <td>
                <span :class="['type-tag', Number(customer.customer_type) === 2 ? 'type-client' : 'type-lead']">
                  {{ customerTypeLabel(customer) }}
                </span>
              </td>
              <td>
                <a v-if="customer.email" class="contact-link" :href="`mailto:${customer.email}`">{{ customer.email }}</a>
                <span v-else class="muted">—</span>
              </td>
              <td>
                <a v-if="customer.phone" class="contact-link" :href="`tel:${customer.phone}`">{{ customer.phone }}</a>
                <span v-else class="muted">—</span>
              </td>
              <td>
                <a
                  v-if="customer.facebook_url"
                  class="contact-link facebook-link"
                  :href="customer.facebook_url"
                  target="_blank"
                  rel="noopener noreferrer"
                >Mở trang</a>
                <span v-else class="muted">—</span>
              </td>
              <td>{{ customer.order_count }}</td>
              <td>{{ formatMoney(customer.revenue) }}</td>
              <td>{{ formatDate(customer.next_contact_at) }}</td>
              <td class="row-actions">
                <button class="button button-small" type="button" @click="emit('edit', customer)">Sửa</button>
                <button class="button button-small button-danger" type="button" :disabled="deletingId === customer.id" @click="confirmDelete(customer)">
                  {{ deletingId === customer.id ? 'Đang xóa…' : 'Xóa' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else class="state state-empty" role="status">
        <h2>Chưa có khách hàng phù hợp</h2>
        <p>Thử thay đổi từ khóa hoặc thêm khách hàng mới.</p>
      </div>

      <nav v-if="pagination.total_pages > 1" class="pagination" aria-label="Phân trang khách hàng">
        <button
          class="button button-page"
          type="button"
          :disabled="pagination.page <= 1"
          @click="changePage(pagination.page - 1)"
        >Trước</button>
        <span>Trang <strong>{{ pagination.page }}</strong> / {{ pagination.total_pages }}</span>
        <button
          class="button button-page"
          type="button"
          :disabled="pagination.page >= pagination.total_pages"
          @click="changePage(pagination.page + 1)"
        >Tiếp</button>
      </nav>
    </template>
  </main>
</template>

<style scoped>
.customer-list {
  --ink: #192c32;
  --muted: #68777a;
  --line: #dce4e2;
  --surface: #fff;
  --wash: #f3f7f5;
  --teal: #136b62;
  --teal-dark: #0d514b;
  --coral: #a54c37;
  color: var(--ink);
  min-width: 0;
  padding: 28px clamp(16px, 3vw, 40px) 40px;
  background: var(--wash);
  font-family: "Aptos", "Segoe UI", sans-serif;
}

.page-heading,
.list-summary,
.pagination {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}

.page-heading { margin: 0 auto 24px; max-width: 1440px; }
.eyebrow { margin: 0 0 6px; color: var(--teal); font-size: 11px; font-weight: 800; letter-spacing: 1.2px; }
h1 { margin: 0; font-size: 28px; line-height: 1.15; }

.button {
  min-height: 38px;
  border: 1px solid transparent;
  border-radius: 5px;
  padding: 8px 13px;
  font: inherit;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
  transition: background-color 120ms ease, border-color 120ms ease, color 120ms ease;
}
.button:focus-visible, input:focus-visible, select:focus-visible, .name-link:focus-visible {
  outline: 3px solid #e2a457;
  outline-offset: 2px;
}
.button:disabled { cursor: not-allowed; opacity: .55; }
.button-primary { background: var(--teal); color: #fff; }
.button-primary:hover:not(:disabled) { background: var(--teal-dark); }
.button-primary span { margin-right: 6px; font-size: 18px; line-height: 12px; vertical-align: -1px; }

.filters {
  display: grid;
  grid-template-columns: minmax(220px, 2fr) minmax(180px, 1.2fr) repeat(2, minmax(130px, 1fr)) auto auto;
  align-items: center;
  gap: 12px;
  max-width: 1440px;
  margin: 0 auto 18px;
  padding: 14px 16px;
  border: 1px solid var(--line);
  border-radius: 6px;
  background: var(--surface);
}
.filters > label, .search-field { display: grid; gap: 5px; color: #435754; font-size: 12px; font-weight: 700; }
.filters input[type='search'], .filters input[type='date'], select {
  min-height: 38px;
  border: 1px solid #bdcbc7;
  border-radius: 4px;
  padding: 7px 10px;
  color: var(--ink);
  background: #fff;
  font: inherit;
  font-size: 14px;
}
input[type='search'], input[type='date'] { width: 100%; }
.button-search { background: #e5efed; border-color: #c7d8d4; color: var(--teal-dark); }
.button-search:hover:not(:disabled) { background: #d6e7e3; }
.type-filters { display: flex; flex-wrap: wrap; gap: 4px 12px; margin: 0; border: 0; padding: 0; }
.type-filters legend { margin-bottom: 5px; color: #435754; font-size: 12px; font-weight: 700; }
.type-filters label, .needs-contact { display: flex; align-items: center; gap: 6px; font-size: 13px; white-space: nowrap; }
.filter-actions { display: flex; align-items: center; gap: 6px; }
.button-export { border-color: #d1a878; background: #fff8ee; color: #794d1e; white-space: nowrap; }
.button-export:hover:not(:disabled) { background: #f8ead5; }

.list-summary { max-width: 1440px; margin: 0 auto 10px; color: var(--muted); font-size: 13px; }
.list-summary p { margin: 0; }
.list-summary strong { color: var(--ink); font-size: 16px; }
.page-size { display: flex; align-items: center; gap: 8px; }
.page-size select { min-height: 32px; padding: 4px 24px 4px 8px; }

.table-scroll { max-width: 1440px; margin: 0 auto; overflow-x: auto; border: 1px solid var(--line); border-radius: 6px; background: var(--surface); }
table { width: 100%; min-width: 1160px; border-collapse: collapse; text-align: left; font-size: 13px; }
thead { background: #eaf1ef; color: #3e5554; }
th { padding: 12px 13px; font-size: 11px; font-weight: 800; letter-spacing: .4px; text-transform: uppercase; white-space: nowrap; }
td { padding: 12px 13px; border-top: 1px solid #e8eeec; vertical-align: middle; }
tbody tr:hover { background: #f8fbf9; }
.customer-code { color: var(--teal-dark); font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-weight: 700; white-space: nowrap; }
.name-link { border: 0; padding: 0; background: transparent; color: var(--ink); font: inherit; font-weight: 700; text-align: left; cursor: pointer; }
.name-link:hover { color: var(--teal); text-decoration: underline; text-underline-offset: 3px; }
.type-tag { display: inline-flex; min-height: 23px; align-items: center; border-radius: 3px; padding: 3px 8px; font-size: 12px; font-weight: 700; white-space: nowrap; }
.type-lead { background: #fff0da; color: #855014; }
.type-client { background: #dff1e9; color: #226347; }
.contact-link { color: #245f85; text-decoration: none; overflow-wrap: anywhere; }
.contact-link:hover { text-decoration: underline; }
.facebook-link { color: #9a4a35; }
.muted { color: #879391; }
.row-actions { text-align: right; white-space: nowrap; }
.button-small, .button-page { min-height: 31px; border-color: #cbd8d4; background: #fff; color: var(--ink); padding: 5px 10px; }
.button-small:hover, .button-page:hover:not(:disabled) { border-color: var(--teal); color: var(--teal-dark); }
.button-danger { margin-left: 5px; border-color: #e2bdb3; color: #9b3827; }
.button-danger:hover { border-color: #b75440; color: #872c1d; }

.state { max-width: 1440px; margin: 0 auto; border-radius: 6px; padding: 22px; }
.state-error { border: 1px solid #e8b6a8; background: #fff1ed; color: #8b3825; }
.state-success { border: 1px solid #b8d9c8; background: #eaf6ef; color: #246144; }
.state-loading { display: flex; align-items: center; gap: 11px; color: var(--muted); }
.spinner { width: 17px; height: 17px; border: 2px solid #c9d8d4; border-top-color: var(--teal); border-radius: 50%; animation: spin .8s linear infinite; }
.state-empty { border: 1px dashed #bdcbc7; background: rgba(255, 255, 255, .55); text-align: center; }
.state-empty h2 { margin: 2px 0 7px; font-size: 17px; }
.state-empty p { margin: 0; color: var(--muted); font-size: 14px; }
.pagination { justify-content: center; margin: 18px auto 0; color: var(--muted); font-size: 13px; }
.pagination strong { color: var(--ink); }
.visually-hidden { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }

@keyframes spin { to { transform: rotate(360deg); } }

@media (max-width: 620px) {
  .customer-list { padding-top: 20px; }
  .page-heading { align-items: flex-start; }
  h1 { font-size: 24px; }
  .button-primary { padding-inline: 10px; }
  .filters { grid-template-columns: 1fr 1fr; }
  .search-field, .type-filters, .needs-contact, .filter-actions { grid-column: 1 / -1; }
  .list-summary { align-items: flex-start; }
}

@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; }
}
</style>