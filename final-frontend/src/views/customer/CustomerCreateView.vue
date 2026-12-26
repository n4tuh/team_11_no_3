<script setup>
import { reactive, ref } from 'vue'

const API_BASE = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/$/, '')
const CUSTOMER_URL = `${API_BASE}/app/controller/customer.php`

const emit = defineEmits(['cancel', 'created'])
const step = ref('form')
const saving = ref(false)
const message = ref('')
const errors = reactive({})
const form = reactive({
  code: '',
  name: '',
  customer_type: 1,
  email: '',
  phone: '',
  facebook_url: '',
  note: '',
})

const fields = [
  ['code', 'Mã khách hàng'],
  ['name', 'Tên khách hàng'],
  ['customer_type', 'Phân loại'],
  ['email', 'Email'],
  ['phone', 'Số điện thoại'],
  ['facebook_url', 'Facebook'],
  ['note', 'Ghi chú'],
]

function clearError(field) {
  delete errors[field]
  delete errors.form
  delete errors.contact
  message.value = ''
}

function validate() {
  Object.keys(errors).forEach((field) => delete errors[field])
  const code = form.code.trim()
  const name = form.name.trim()
  const email = form.email.trim()
  const phone = form.phone.trim().replace(/[ .-]/g, '')
  const facebook = form.facebook_url.trim()
  const note = form.note.trim()

  if (code.length > 20) errors.code = 'Không nhập quá 20 ký tự.'
  else if (code && !/^[A-Z0-9-]+$/.test(code)) errors.code = 'Mã chỉ gồm chữ in hoa, số và dấu gạch ngang.'
  if (!name) errors.name = 'Hãy nhập tên khách hàng.'
  else if ([...name].length > 100) errors.name = 'Không nhập quá 100 ký tự.'
  if (![1, 2].includes(Number(form.customer_type))) errors.customer_type = 'Hãy chọn phân loại.'
  if (email.length > 100) errors.email = 'Không nhập quá 100 ký tự.'
  else if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.email = 'Email không đúng định dạng.'
  if (phone && !/^0\d{9,10}$/.test(phone)) errors.phone = 'Số điện thoại phải gồm 10–11 chữ số và bắt đầu bằng 0.'
  if ([...facebook].length > 255) errors.facebook_url = 'Không nhập quá 255 ký tự.'
  else if (facebook && !/^https:\/\/(?:facebook\.com|www\.facebook\.com|fb\.com)\//i.test(facebook))
    errors.facebook_url = 'Link Facebook không hợp lệ.'
  if ([...note].length > 1000) errors.note = 'Không nhập quá 1000 ký tự.'
  if (!email && !phone && !facebook) errors.contact = 'Hãy nhập ít nhất một thông tin liên hệ (email, số điện thoại hoặc Facebook).'

  return Object.keys(errors).length === 0
}

function review() {
  message.value = ''
  if (validate()) step.value = 'confirm'
}

async function submit() {
  if (saving.value) return
  saving.value = true
  message.value = ''
  Object.keys(errors).forEach((field) => delete errors[field])

  try {
    const response = await fetch(CUSTOMER_URL, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        ...form,
        code: form.code.trim(),
        name: form.name.trim(),
        email: form.email.trim(),
        phone: form.phone.trim().replace(/[ .-]/g, ''),
        facebook_url: form.facebook_url.trim(),
        note: form.note.trim(),
      }),
    })
    let body
    try {
      body = await response.json()
    } catch {
      body = { success: false, message: 'Máy chủ trả về dữ liệu không hợp lệ.', errors: {} }
    }
    if (response.status === 401 || response.status === 403) {
      errors.form = 'Phiên đăng nhập không hợp lệ hoặc đã hết hạn. Vui lòng đăng nhập lại.'
      step.value = 'form'
      return
    }
    if (!response.ok || !body.success) {
      Object.assign(errors, body.errors || {})
      if (!Object.keys(body.errors || {}).length) errors.form = body.message || 'Không thể đăng ký khách hàng.'
      step.value = 'form'
      return
    }
    message.value = body.message
    step.value = 'success'
    emit('created', body.data)
  } catch {
    errors.form = 'Không kết nối được máy chủ.'
    step.value = 'form'
  } finally {
    saving.value = false
  }
}

function typeName(value) {
  return Number(value) === 2 ? 'Khách hàng' : 'Lead'
}
</script>

<template>
  <main class="customer-create">
    <header class="heading">
      <div>
        <p class="eyebrow">KHÁCH HÀNG</p>
        <h1>{{ step === 'success' ? 'Đăng ký hoàn tất' : 'Thêm khách hàng' }}</h1>
      </div>
      <button v-if="step !== 'success'" class="button button-quiet" type="button" @click="emit('cancel')">Hủy</button>
    </header>

    <section v-if="step === 'success'" class="success-panel" role="status">
      <span class="success-mark" aria-hidden="true">✓</span>
      <h2>{{ message || 'Đăng ký khách hàng thành công.' }}</h2>
      <p>Khách hàng {{ form.name.trim() }} đã được thêm vào danh sách.</p>
      <button class="button button-primary" type="button" @click="emit('cancel')">Về danh sách khách hàng</button>
    </section>

    <section v-else class="form-panel">
      <p v-if="step === 'confirm'" class="step-note">Xác nhận thông tin khách hàng trước khi lưu.</p>
      <p v-if="errors.form" class="form-error" role="alert">{{ errors.form }}</p>
      <p v-if="errors.contact" class="form-error" role="alert">{{ errors.contact }}</p>

      <form v-if="step === 'form'" class="customer-form" novalidate @submit.prevent="review">
        <div class="field-grid">
          <label class="field">
            <span>Mã khách hàng <small>(để trống để tự sinh)</small></span>
            <input v-model="form.code" maxlength="20" autocomplete="off" @input="clearError('code')" />
            <small v-if="errors.code" class="field-error">{{ errors.code }}</small>
          </label>
          <label class="field">
            <span>Tên khách hàng <b>*</b></span>
            <input v-model="form.name" maxlength="100" autocomplete="name" @input="clearError('name')" />
            <small v-if="errors.name" class="field-error">{{ errors.name }}</small>
          </label>
          <fieldset class="field classification">
            <legend>Phân loại <b>*</b></legend>
            <label><input v-model.number="form.customer_type" type="radio" :value="1" @change="clearError('customer_type')" /> Lead</label>
            <label><input v-model.number="form.customer_type" type="radio" :value="2" @change="clearError('customer_type')" /> Khách hàng</label>
            <small v-if="errors.customer_type" class="field-error">{{ errors.customer_type }}</small>
          </fieldset>
          <label class="field">
            <span>Email</span>
            <input v-model="form.email" type="email" maxlength="100" autocomplete="email" @input="clearError('email')" />
            <small v-if="errors.email" class="field-error">{{ errors.email }}</small>
          </label>
          <label class="field">
            <span>Số điện thoại</span>
            <input v-model="form.phone" type="tel" maxlength="20" autocomplete="tel" @input="clearError('phone')" />
            <small v-if="errors.phone" class="field-error">{{ errors.phone }}</small>
          </label>
          <label class="field">
            <span>Facebook</span>
            <input v-model="form.facebook_url" type="url" maxlength="255" placeholder="https://facebook.com/..." @input="clearError('facebook_url')" />
            <small v-if="errors.facebook_url" class="field-error">{{ errors.facebook_url }}</small>
          </label>
          <label class="field field-wide">
            <span>Ghi chú</span>
            <textarea v-model="form.note" rows="4" maxlength="1000" @input="clearError('note')"></textarea>
            <small v-if="errors.note" class="field-error">{{ errors.note }}</small>
          </label>
        </div>
        <p v-if="!form.email.trim() && !form.phone.trim() && !form.facebook_url.trim()" class="contact-hint">
          Cần nhập ít nhất một thông tin liên hệ.
        </p>
        <div class="form-actions">
          <button class="button button-quiet" type="button" @click="emit('cancel')">Hủy</button>
          <button class="button button-primary" type="submit">Xác nhận thông tin</button>
        </div>
      </form>

      <section v-else class="confirmation">
        <dl>
          <div v-for="[field, label] in fields" :key="field">
            <dt>{{ label }}</dt>
            <dd>{{ field === 'customer_type' ? typeName(form[field]) : (form[field].trim() || '—') }}</dd>
          </div>
        </dl>
        <p v-if="errors.form" class="form-error" role="alert">{{ errors.form }}</p>
        <p v-for="(error, field) in errors" :key="field" class="form-error" role="alert">{{ error }}</p>
        <div class="form-actions">
          <button class="button button-quiet" type="button" :disabled="saving" @click="step = 'form'">Sửa lại</button>
          <button class="button button-primary" type="button" :disabled="saving" @click="submit">
            {{ saving ? 'Đang lưu…' : 'Đăng ký khách hàng' }}
          </button>
        </div>
      </section>
    </section>
  </main>
</template>

<style scoped>
.customer-create {
  --ink: #192c32; --muted: #68777a; --line: #dce4e2; --paper: #fff; --wash: #f3f7f5;
  --teal: #136b62; --teal-dark: #0d514b; --error: #9b3827;
  min-height: 100%; padding: 28px clamp(16px, 4vw, 48px) 44px; color: var(--ink); background: var(--wash);
  font-family: "Aptos", "Segoe UI", sans-serif;
}
.heading { max-width: 900px; margin: 0 auto 22px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
.eyebrow { margin: 0 0 6px; color: var(--teal); font-size: 11px; font-weight: 800; letter-spacing: 1.2px; }
h1 { margin: 0; font-size: 27px; }
.form-panel, .success-panel { max-width: 900px; margin: 0 auto; border: 1px solid var(--line); border-radius: 6px; padding: clamp(18px, 3vw, 30px); background: var(--paper); }
.field-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px 22px; }
.field { display: grid; align-content: start; gap: 7px; min-width: 0; }
.field > span, .field legend { color: #435754; font-size: 13px; font-weight: 700; }
.field small { color: var(--muted); font-size: 11px; font-weight: 400; }
.field b { color: #a54c37; }
.field input:not([type='radio']), .field textarea { width: 100%; border: 1px solid #bdcbc7; border-radius: 4px; padding: 9px 10px; background: #fff; color: var(--ink); font: inherit; font-size: 14px; }
.field input:focus-visible, .field textarea:focus-visible, .button:focus-visible { outline: 3px solid #e2a457; outline-offset: 2px; }
.classification { display: flex; flex-wrap: wrap; gap: 12px; margin: 0; border: 0; padding: 0; }
.classification legend { width: 100%; margin-bottom: 1px; }
.classification label { display: flex; align-items: center; gap: 6px; font-size: 14px; }
.field-wide { grid-column: 1 / -1; }
.field-error, .form-error { color: var(--error) !important; font-size: 12px !important; }
.contact-hint, .step-note { color: var(--muted); font-size: 13px; }
.form-actions { display: flex; justify-content: flex-end; gap: 9px; margin-top: 24px; }
.button { min-height: 38px; border: 1px solid transparent; border-radius: 5px; padding: 8px 14px; font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; }
.button:disabled { cursor: not-allowed; opacity: .6; }
.button-primary { background: var(--teal); color: #fff; }
.button-primary:hover:not(:disabled) { background: var(--teal-dark); }
.button-quiet { border-color: #cbd8d4; background: #fff; color: var(--ink); }
.confirmation dl { margin: 0; }
.confirmation dl > div { display: grid; grid-template-columns: minmax(140px, 1fr) 2fr; gap: 16px; padding: 12px 0; border-bottom: 1px solid #e8eeec; }
.confirmation dt { color: var(--muted); font-size: 13px; }
.confirmation dd { margin: 0; overflow-wrap: anywhere; font-size: 14px; font-weight: 600; white-space: pre-wrap; }
.success-panel { padding-block: 54px; text-align: center; }
.success-mark { display: inline-grid; width: 44px; height: 44px; place-items: center; border-radius: 50%; background: #dff1e9; color: #226347; font-size: 24px; font-weight: 800; }
.success-panel h2 { margin: 16px 0 8px; font-size: 20px; }
.success-panel p { margin: 0 0 22px; color: var(--muted); }
@media (max-width: 620px) { .field-grid { grid-template-columns: 1fr; } .field-wide { grid-column: auto; } .confirmation dl > div { grid-template-columns: 1fr; gap: 5px; } .form-actions { flex-wrap: wrap; } }
</style>