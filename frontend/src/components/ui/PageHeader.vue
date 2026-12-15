<script setup lang="ts">
defineProps<{ title: string; description?: string }>()
</script>

<template>
  <header
    class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-200 bg-white px-8 py-6"
  >
    <div>
      <h1 class="text-xl font-semibold text-slate-900">{{ title }}</h1>
      <p v-if="description" class="mt-1 text-sm text-slate-500">{{ description }}</p>
    </div>
    <slot name="actions" />
  </header>
</template>
