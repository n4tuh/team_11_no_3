<script setup>
import { computed, inject } from 'vue'
import { RouterLink, RouterView } from 'vue-router'
import AppHeader from '../components/layout/AppHeader.vue'
import { sessionStore } from '../services/auth.js'
import { sessionStoreKey } from '../services/session-key.js'

const store = inject(sessionStoreKey, sessionStore)
const links = computed(() => store.state.user?.role === 'admin'
  ? [{ label: 'Quản lý user', to: { name: 'admin-users' } }]
  : [
      { label: 'Khách hàng', to: { name: 'user-customers' } },
      { label: 'Đơn hàng', to: { name: 'user-orders' } },
      { label: 'Báo cáo', to: { name: 'user-reports' } },
    ])
</script>

<template>
  <div class="app-shell">
    <AppHeader />
    <nav class="primary-nav" aria-label="Điều hướng chính">
      <RouterLink
        v-for="link in links"
        :key="link.label"
        :to="link.to"
        active-class="active"
      >
        {{ link.label }}
      </RouterLink>
    </nav>
    <main class="main-content">
      <RouterView />
    </main>
  </div>
</template>

<style scoped>
.app-shell { min-height: 100vh; }
.primary-nav { display: flex; flex-wrap: wrap; gap: 8px; padding: 10px 24px; background: #fff; border-bottom: 1px solid #e4e9f0; }
.primary-nav a { padding: 8px 12px; border-radius: 7px; text-decoration: none; color: #465268; }
.primary-nav a:hover, .primary-nav a.active { color: #174ea6; background: #edf4ff; }
.main-content { padding: 1px 16px 32px; }
</style>
