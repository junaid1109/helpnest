<script setup lang="ts">
import { tagColorClasses as colors } from '@/lib/tagColors'
import type { Tag } from '@/types/api'

defineProps<{ tags: Tag[] }>()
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
