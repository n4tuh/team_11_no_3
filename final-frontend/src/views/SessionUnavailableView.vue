<script setup>
import { RouterLink } from 'vue-router'
</script>

<template>
  <main class="page-card retry-card">
    <h1>Chưa kiểm tra được phiên đăng nhập</h1>
    <p class="status-message error">Không kết nối được máy chủ. Hãy kiểm tra kết nối rồi thử lại.</p>
    <RouterLink class="retry-button" to="/">Thử lại</RouterLink>
  </main>
</template>

<style scoped>
.retry-card { max-width: 620px; margin-top: 10vh; }
.retry-button { display: inline-block; padding: 9px 15px; border-radius: 7px; color: #fff; background: #1e5aae; text-decoration: none; }
</style>
