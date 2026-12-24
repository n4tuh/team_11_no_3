<script setup>
import { computed } from 'vue'
import { RouterLink, RouterView } from 'vue-router'
import AppHeader from '../components/layout/AppHeader.vue'
import { session } from '../services/session.js'

const links = computed(() => {
  if (session.user && session.user.role === 'admin') {
    return [{ label: 'Quản lý user', to: { name: 'admin-users' } }]
  }
  return [
    { label: 'Khách hàng', to: { name: 'user-customers' } },
    { label: 'Đơn hàng', to: { name: 'user-orders' } },
    { label: 'Báo cáo', to: { name: 'user-reports' } },
    { label: 'Hồ sơ', to: { name: 'user-profile' } },
  ]
})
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
.primary-nav { display: flex; gap: 12px; padding: 12px 20px; background: #fff; }
.primary-nav a { color: #465268; text-decoration: none; }
.primary-nav a.active { color: #174ea6; font-weight: bold; }
.main-content { padding: 16px; }
</style>
