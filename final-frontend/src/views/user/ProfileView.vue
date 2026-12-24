<script setup>
// No5 [User] Hồ sơ: xem / sửa tên hiển thị, avatar và đổi mật khẩu của chính user đang đăng nhập.
// API: final-api/app/controller/profile.php (id luôn lấy từ session, không gửi id).
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { api } from '../../services/api.js'
import { sessionStore } from '../../services/auth.js'
import { resolveApiUrl } from '../../utils/avatar.js'

const PROFILE_URL = '/app/controller/profile.php'
const AVATAR_TYPES = ['jpg', 'jpeg', 'png', 'gif']
const AVATAR_MAX_BYTES = 2 * 1024 * 1024

const loading = ref(true)
const loadError = ref('')
const profile = reactive({ email: '', name: '', avatar_url: null })

const info = reactive({ name: '', file: null, preview: null, errors: {}, message: '', saving: false })
const avatarInput = ref(null)

const pw = reactive({
  current_password: '',
  new_password: '',
  new_password_confirm: '',
  errors: {},
  message: '',
  saving: false,
})

function avatarSrc(url) {
  return resolveApiUrl(url)
}

function applyProfile(data, sessionVersion) {
  const accepted = sessionStore.updateProfile({
    id: data.id,
    name: data.name,
    avatar: data.avatar,
    sessionVersion,
  })
  if (!accepted) return false

  profile.email = data.email
  profile.name = data.name
  profile.avatar_url = data.avatar_url
  info.name = data.name
  // Báo cho header (avatar + tên) cập nhật theo.
  window.dispatchEvent(new CustomEvent('user-updated', {
    detail: { ...data, sessionVersion },
  }))
  return true
}

async function load() {
  const sessionVersion = sessionStore.state.version
  loading.value = true
  loadError.value = ''
  try {
    const { body } = await api(PROFILE_URL)
    if (sessionVersion !== sessionStore.state.version) return
    if (body.success) {
      applyProfile(body.data, sessionVersion)
    } else {
      loadError.value = body.message
    }
  } catch (error) {
    loadError.value = error.message || 'Không kết nối được máy chủ.'
  } finally {
    loading.value = false
  }
}

function onFileChange(event) {
  const file = event.target.files[0] || null
  info.file = file
  if (info.preview) URL.revokeObjectURL(info.preview)
  info.preview = file ? URL.createObjectURL(file) : null
  delete info.errors.avatar
}

// Kiểm tra phía trình duyệt cho nhanh; server vẫn kiểm tra lại toàn bộ.
function validateInfo() {
  const errors = {}
  const name = info.name.trim()
  if (name === '') errors.name = 'Hãy nhập tên hiển thị.'
  else if ([...name].length > 50) errors.name = 'Không nhập quá 50 ký tự.'
  if (info.file) {
    const ext = info.file.name.split('.').pop().toLowerCase()
    if (!AVATAR_TYPES.includes(ext)) errors.avatar = 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.'
    else if (info.file.size > AVATAR_MAX_BYTES) errors.avatar = 'Avatar không vượt quá 2MB.'
  }
  return errors
}

async function saveInfo() {
  info.message = ''
  info.errors = validateInfo()
  if (Object.keys(info.errors).length) return

  const form = new FormData()
  form.append('name', info.name.trim())
  if (info.file) form.append('avatar', info.file)

  info.saving = true
  const sessionVersion = sessionStore.state.version
  try {
    const { body } = await api(PROFILE_URL, { method: 'POST', body: form })
    if (sessionVersion !== sessionStore.state.version) return
    if (body.success) {
      applyProfile(body.data, sessionVersion)
      info.message = body.message
      info.file = null
      if (info.preview) URL.revokeObjectURL(info.preview)
      info.preview = null
      if (avatarInput.value) avatarInput.value.value = ''
    } else {
      info.errors = body.errors || {}
      if (!Object.keys(info.errors).length) info.errors = { form: body.message }
    }
  } catch (error) {
    info.errors = { form: error.message || 'Không kết nối được máy chủ.' }
  } finally {
    info.saving = false
  }
}

function validatePassword() {
  const errors = {}
  if (pw.current_password === '') errors.current_password = 'Hãy nhập mật khẩu hiện tại.'
  const len = [...pw.new_password].length
  if (pw.new_password === '') errors.new_password = 'Hãy nhập mật khẩu mới.'
  else if (len < 8 || len > 32) errors.new_password = 'Mật khẩu từ 8 đến 32 ký tự.'
  else if (!/\p{L}/u.test(pw.new_password) || !/\d/.test(pw.new_password))
    errors.new_password = 'Mật khẩu phải có cả chữ và số.'
  else if (pw.new_password === pw.current_password)
    errors.new_password = 'Mật khẩu mới phải khác mật khẩu hiện tại.'
  if (pw.new_password_confirm === '') errors.new_password_confirm = 'Hãy nhập lại mật khẩu mới.'
  else if (pw.new_password_confirm !== pw.new_password)
    errors.new_password_confirm = 'Mật khẩu nhập lại không khớp.'
  return errors
}

async function savePassword() {
  pw.message = ''
  pw.errors = validatePassword()
  if (Object.keys(pw.errors).length) return

  pw.saving = true
  const sessionVersion = sessionStore.state.version
  try {
    const { body } = await api(PROFILE_URL, {
      method: 'PUT',
      query: { action: 'password' },
      headers: { 'Content-Type': 'application/json' },
      body: {
        current_password: pw.current_password,
        new_password: pw.new_password,
        new_password_confirm: pw.new_password_confirm,
      },
    })
    if (sessionVersion !== sessionStore.state.version) return
    if (body.success) {
      pw.message = body.message
      pw.current_password = ''
      pw.new_password = ''
      pw.new_password_confirm = ''
    } else {
      pw.errors = body.errors || {}
      if (!Object.keys(pw.errors).length) pw.errors = { form: body.message }
    }
  } catch (error) {
    pw.errors = { form: error.message || 'Không kết nối được máy chủ.' }
  } finally {
    pw.saving = false
  }
}

onMounted(load)
onBeforeUnmount(() => {
  if (info.preview) URL.revokeObjectURL(info.preview)
})
</script>

<template>
  <div class="profile">
    <p v-if="loading">Đang tải…</p>
    <p v-else-if="loadError" class="err">{{ loadError }}</p>

    <template v-else>
      <section class="blk">
        <h3>THÔNG TIN TÀI KHOẢN</h3>
        <form novalidate @submit.prevent="saveInfo">
          <div class="fr">
            <label for="pf-email">Email</label>
            <div class="ctl"><input id="pf-email" type="text" :value="profile.email" readonly /></div>
          </div>
          <div class="fr">
            <label for="pf-name">Tên hiển thị</label>
            <div class="ctl">
              <input id="pf-name" v-model="info.name" type="text" maxlength="100" />
              <p v-if="info.errors.name" class="err">{{ info.errors.name }}</p>
            </div>
          </div>
          <div class="fr">
            <label for="pf-avatar">Avatar</label>
            <div class="ctl">
              <img v-if="info.preview || profile.avatar_url" class="av-lg" :src="info.preview || avatarSrc(profile.avatar_url)" alt="Avatar" />
              <span v-else class="av-lg av-default" aria-label="Chưa có ảnh">
                <svg viewBox="0 0 40 40" aria-hidden="true"><rect width="40" height="40" fill="#C9CED6" /><circle cx="20" cy="15.5" r="7.5" fill="#fff" fill-opacity=".85" /><path d="M5 40c1.2-9 7.6-13.5 15-13.5S33.8 31 35 40z" fill="#fff" fill-opacity=".85" /></svg>
              </span>
              <input id="pf-avatar" ref="avatarInput" type="file" accept=".jpg,.jpeg,.png,.gif" @change="onFileChange" />
              <p v-if="info.errors.avatar" class="err">{{ info.errors.avatar }}</p>
            </div>
          </div>
          <p v-if="info.errors.form" class="err">{{ info.errors.form }}</p>
          <p v-if="info.message" class="ok">{{ info.message }}</p>
          <div class="btns"><button type="submit" class="btn pri" :disabled="info.saving">Cập nhật</button></div>
        </form>
      </section>

      <section class="blk">
        <h3>ĐỔI MẬT KHẨU</h3>
        <form novalidate @submit.prevent="savePassword">
          <div class="fr">
            <label for="pw-current">Mật khẩu hiện tại</label>
            <div class="ctl">
              <input id="pw-current" v-model="pw.current_password" type="password" autocomplete="current-password" />
              <p v-if="pw.errors.current_password" class="err">{{ pw.errors.current_password }}</p>
            </div>
          </div>
          <div class="fr">
            <label for="pw-new">Mật khẩu mới</label>
            <div class="ctl">
              <input id="pw-new" v-model="pw.new_password" type="password" autocomplete="new-password" />
              <p v-if="pw.errors.new_password" class="err">{{ pw.errors.new_password }}</p>
            </div>
          </div>
          <div class="fr">
            <label for="pw-confirm">Nhập lại mật khẩu mới</label>
            <div class="ctl">
              <input id="pw-confirm" v-model="pw.new_password_confirm" type="password" autocomplete="new-password" />
              <p v-if="pw.errors.new_password_confirm" class="err">{{ pw.errors.new_password_confirm }}</p>
            </div>
          </div>
          <p v-if="pw.errors.form" class="err">{{ pw.errors.form }}</p>
          <p v-if="pw.message" class="ok">{{ pw.message }}</p>
          <div class="btns"><button type="submit" class="btn pri" :disabled="pw.saving">Đổi mật khẩu</button></div>
        </form>
      </section>
    </template>
  </div>
</template>

<style scoped>
.profile { max-width: 720px; }
.blk { border: 1px solid #dfe3e8; border-radius: 6px; padding: 16px 20px; margin-bottom: 20px; background: #fff; }
.blk h3 { margin: 0 0 14px; font-size: 15px; }
.fr { display: flex; gap: 12px; margin-bottom: 12px; align-items: flex-start; }
.fr > label { width: 170px; flex-shrink: 0; padding-top: 6px; font-weight: 600; }
.ctl { flex: 1; display: flex; flex-direction: column; gap: 6px; }
.ctl input[type='text'], .ctl input[type='password'] { padding: 6px 8px; border: 1px solid #c4cad3; border-radius: 4px; }
.ctl input[readonly] { background: #f3f4f6; color: #555; }
.av-lg { width: 80px; height: 80px; border-radius: 50%; object-fit: cover; display: block; overflow: hidden; }
.av-default svg { width: 100%; height: 100%; }
.btns { margin-top: 8px; }
.btn { padding: 7px 18px; border: 1px solid #c4cad3; border-radius: 4px; background: #fff; cursor: pointer; }
.btn.pri { background: #2563eb; border-color: #2563eb; color: #fff; }
.btn:disabled { opacity: .6; cursor: default; }
.err { color: #c62828; margin: 0; font-size: 13px; }
.ok { color: #2e7d32; margin: 0 0 8px; }
</style>
