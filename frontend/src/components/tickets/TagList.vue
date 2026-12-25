<script setup lang="ts">
import type { Tag } from '@/types/api'

defineProps<{ tags: Tag[] }>()

const colors: Record<string, string> = {
  slate: 'bg-slate-100 text-slate-700',
  red: 'bg-red-100 text-red-700',
  orange: 'bg-orange-100 text-orange-700',
  amber: 'bg-amber-100 text-amber-800',
  green: 'bg-green-100 text-green-700',
  teal: 'bg-teal-100 text-teal-700',
  blue: 'bg-blue-100 text-blue-700',
  indigo: 'bg-indigo-100 text-indigo-700',
  purple: 'bg-purple-100 text-purple-700',
  pink: 'bg-pink-100 text-pink-700',
}
</script>

<template>
  <ul v-if="tags.length" class="flex flex-wrap gap-1" aria-label="Tags">
    <li
      v-for="tag in tags"
      :key="tag.id"
      class="rounded px-1.5 py-0.5 text-[11px] font-medium"
      :class="colors[tag.color] ?? colors.slate"
      data-test="tag"
    >
      {{ tag.name }}
    </li>
  </ul>
</template>
