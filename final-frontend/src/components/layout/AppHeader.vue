<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { logout } from '../../services/auth.js'
import { session } from '../../services/session.js'
import { avatarUrl } from '../../utils/avatar.js'

const router = useRouter()
const root = ref(null)
const open = ref(false)
const busy = ref(false)
const logoutError = ref('')
const avatarFailed = ref(false)

const user = computed(() => session.user)
const displayName = computed(() => {
  if (!user.value) return ''
  if (user.value.role === 'admin') return user.value.login_id
  return user.value.name
})
const imageUrl = computed(() => avatarUrl(user.value))
const loginAt = computed(() => {
  if (!user.value || !user.value.login_at) return ''
  return user.value.login_at.slice(0, 16)
})

watch(imageUrl, () => { avatarFailed.value = false })
watch(() => router.currentRoute.value.fullPath, () => { open.value = false })

function closeOnOutside(event) {
  if (root.value && !root.value.contains(event.target)) open.value = false
}

function onKeydown(event) {
  if (event.key === 'Escape') open.value = false
}

onMounted(() => {
  document.addEventListener('pointerdown', closeOnOutside)
  document.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', closeOnOutside)
  document.removeEventListener('keydown', onKeydown)
})

async function signOut() {
  if (busy.value) return
  busy.value = true
  logoutError.value = ''
  try {
    const result = await logout()
    if (!result.ok) {
      logoutError.value = result.body.message
      return
    }
    open.value = false
    await router.replace({ name: 'login' })
  } catch (error) {
    logoutError.value = error.message || 'Không kết nối được máy chủ.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <header class="app-header">
    <RouterLink class="brand" to="/">CRM Team 11</RouterLink>
    <div ref="root" class="account-menu">
      <button
        class="account-trigger"
        type="button"
        aria-haspopup="menu"
        :aria-expanded="open"
        @click="open = !open"
      >
        <img
          v-if="imageUrl && !avatarFailed"
          :src="imageUrl"
          :alt="`Avatar ${displayName || ''}`"
          class="account-avatar"
          @error="avatarFailed = true"
        />
        <span v-else class="account-avatar default-avatar" aria-label="Avatar mặc định">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4.1" /><path d="M3.5 21c0-4.4 3.8-7.5 8.5-7.5s8.5 3.1 8.5 7.5z" /></svg>
        </span>
        <span class="account-name">{{ displayName || 'Tài khoản' }}</span>
        <span class="chevron" aria-hidden="true">▾</span>
      </button>

      <div v-if="open" class="dropdown" role="menu">
        <p class="login-time">Đăng nhập: {{ loginAt || '—' }}</p>
        <RouterLink v-if="user && user.role === 'user'" :to="{ name: 'user-profile' }" role="menuitem">My Profile</RouterLink>
        <button type="button" role="menuitem" :disabled="busy" @click="signOut">
          {{ busy ? 'Đang đăng xuất…' : 'Logout' }}
        </button>
        <p v-if="logoutError" class="logout-error" role="alert">{{ logoutError }}</p>
      </div>
    </div>
  </header>
</template>

<style scoped>
.app-header { display: flex; align-items: center; justify-content: space-between; padding: 10px 20px; background: #fff; border-bottom: 1px solid #ddd; }
.brand { color: #174ea6; font-weight: bold; text-decoration: none; }
.account-menu { position: relative; }
.account-trigger { display: flex; align-items: center; gap: 8px; border: 0; background: none; cursor: pointer; }
.account-avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; }
.default-avatar { background: #e4e7ec; }
.default-avatar svg { width: 100%; height: 100%; fill: #aeb6c2; }
.account-name { max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
.dropdown { position: absolute; z-index: 1; top: 100%; right: 0; min-width: 180px; padding: 8px; background: #fff; border: 1px solid #ddd; }
.dropdown a, .dropdown button { display: block; width: 100%; padding: 8px; border: 0; background: none; text-align: left; cursor: pointer; }
.login-time, .logout-error { margin: 8px; }
.logout-error { color: #b00; }
</style>
