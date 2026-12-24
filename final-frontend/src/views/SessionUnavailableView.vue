<script setup>
import { computed, inject, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { sessionStore } from '../services/auth.js'
import { sessionStoreKey } from '../services/session-key.js'

const store = inject(sessionStoreKey, sessionStore)
const route = useRoute()
const router = useRouter()
const busy = ref(false)
const error = ref('')
const message = computed(() => store.state.error?.message || 'Máy chủ chưa phản hồi. Hãy kiểm tra kết nối rồi thử lại.')

function safeNextPath(value) {
  if (typeof value !== 'string' || !value.startsWith('/') || value.startsWith('//') || value.includes('\\')) {
    return null
  }
  try {
    return new URL(value, window.location.origin).origin === window.location.origin ? value : null
  } catch {
    return null
  }
}

async function retry() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    const user = await store.ensureSession()
    if (!user) {
      const next = safeNextPath(route.query.next)
      await router.replace({ name: 'login', query: next ? { redirect: next } : {} })
      return
    }
    const next = safeNextPath(route.query.next)
    const target = next || (user.role === 'admin'
      ? { name: 'admin-home' }
      : { name: 'user-home' })
    await router.replace(target)
  } catch (cause) {
    error.value = cause.message || 'Không thể kiểm tra phiên đăng nhập.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="page-card retry-card">
    <h1>Chưa kiểm tra được phiên đăng nhập</h1>
    <p class="status-message error">{{ error || message }}</p>
    <button type="button" :disabled="busy" @click="retry">{{ busy ? 'Đang thử…' : 'Thử lại' }}</button>
  </main>
</template>

<style scoped>
.retry-card { max-width: 620px; margin-top: 10vh; }
button { padding: 9px 15px; border: 0; border-radius: 7px; color: #fff; background: #1e5aae; cursor: pointer; }
button:disabled { opacity: .65; cursor: wait; }
</style>
