<script setup>
import { RouterLink } from 'vue-router'

defineProps({
  title: { type: String, default: 'Đang cập nhật' },
  message: { type: String, default: 'Màn hình này đang chờ thành viên phụ trách tích hợp.' },
  retry: { type: Boolean, default: false },
})
</script>

<template>
  <section class="page-card">
    <h1>{{ title }}</h1>
    <p>{{ message }}</p>
    <RouterLink v-if="retry" to="/">Thử lại</RouterLink>
  </section>
</template>
