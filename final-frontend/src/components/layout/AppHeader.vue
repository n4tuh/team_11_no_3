<script setup>
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { sessionStore } from '../../services/auth.js'
import { sessionStoreKey } from '../../services/session-key.js'
import { avatarUrl } from '../../utils/avatar.js'

const store = inject(sessionStoreKey, sessionStore)
const router = useRouter()
const root = ref(null)
const open = ref(false)
const busy = ref(false)
const logoutError = ref('')
const avatarFailed = ref(false)

const user = computed(() => store.state.user)
const displayName = computed(() => user.value?.role === 'admin'
  ? user.value.login_id
  : user.value?.name)
const imageUrl = computed(() => avatarUrl(user.value))
const loginAt = computed(() => user.value?.login_at?.slice(0, 16) || '')

watch([() => user.value?.id, imageUrl], () => { avatarFailed.value = false })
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
  window.addEventListener('user-updated', onUserUpdated)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', closeOnOutside)
  document.removeEventListener('keydown', onKeydown)
  window.removeEventListener('user-updated', onUserUpdated)
})

function onUserUpdated(event) {
  store.updateProfile(event.detail)
}

async function signOut() {
  if (busy.value) return
  busy.value = true
  logoutError.value = ''
  try {
    const result = await store.logout()
    if (!result.ok) {
      logoutError.value = result.body?.message || 'Chưa thể đăng xuất. Hãy thử lại.'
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
    <RouterLink class="brand" :to="{ name: user?.role === 'admin' ? 'admin-home' : 'user-home' }">CRM Team 11</RouterLink>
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
        <RouterLink v-if="user?.role === 'user'" :to="{ name: 'user-profile' }" role="menuitem">My Profile</RouterLink>
        <button type="button" role="menuitem" :disabled="busy" @click="signOut">
          {{ busy ? 'Đang đăng xuất…' : 'Logout' }}
        </button>
        <p v-if="logoutError" class="logout-error" role="alert">{{ logoutError }}</p>
      </div>
    </div>
  </header>
</template>

<style scoped>
.app-header { min-height: 64px; display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 10px 24px; background: #fff; border-bottom: 1px solid #e4e9f0; }
.brand { color: #174ea6; font-size: 18px; font-weight: 750; text-decoration: none; }
.account-menu { position: relative; }
.account-trigger { display: flex; align-items: center; gap: 9px; padding: 5px 8px; border: 1px solid transparent; border-radius: 9px; background: transparent; color: inherit; cursor: pointer; }
.account-trigger:hover, .account-trigger:focus-visible { border-color: #dce4f0; background: #f8faff; }
.account-avatar { display: block; flex: 0 0 32px; width: 32px; height: 32px; border-radius: 50%; object-fit: cover; }
.default-avatar { overflow: hidden; background: #e4e7ec; }
.default-avatar svg { width: 100%; height: 100%; fill: #aeb6c2; }
.account-name { max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
.chevron { color: #6e7785; }
.dropdown { position: absolute; z-index: 10; top: calc(100% + 8px); right: 0; min-width: 210px; padding: 8px; border: 1px solid #dce2ea; border-radius: 10px; background: #fff; box-shadow: 0 14px 35px rgb(23 39 61 / 16%); }
.dropdown a, .dropdown button { display: block; width: 100%; padding: 10px; border: 0; border-radius: 6px; background: transparent; color: #202733; text-align: left; text-decoration: none; cursor: pointer; }
.dropdown a:hover, .dropdown button:hover:not(:disabled) { background: #f1f5fb; }
.dropdown button:disabled { opacity: .55; cursor: wait; }
.login-time { margin: 4px 10px 8px; color: #687487; font-size: 13px; }
.logout-error { margin: 7px 10px; color: #9b2828; font-size: 13px; }
@media (max-width: 520px) { .app-header { padding-inline: 12px; } .brand { font-size: 16px; } .account-name { max-width: 125px; } }
</style>
