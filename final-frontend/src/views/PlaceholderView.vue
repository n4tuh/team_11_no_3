<script setup>
defineProps({ title: { type: String, required: true } })
</script>

<template>
  <section class="page-card">
    <h1>{{ title }}</h1>
    <p>Khung điều hướng đã sẵn sàng. Màn hình này sẽ được gắn từ view của thành viên phụ trách.</p>
  </section>
</template>
