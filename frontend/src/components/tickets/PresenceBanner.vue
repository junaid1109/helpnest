<script setup lang="ts">
import { computed } from 'vue'

import type { TicketViewer } from '@/types/api'

const props = defineProps<{ viewers: TicketViewer[] }>()

function names(list: TicketViewer[]) {
  const all = list.map((viewer) => viewer.name)
  return all.length > 1 ? `${all.slice(0, -1).join(', ')} and ${all.at(-1)}` : (all[0] ?? '')
}

const typing = computed(() => props.viewers.filter((viewer) => viewer.composing))
const watching = computed(() => props.viewers.filter((viewer) => !viewer.composing))
</script>

<template>
  <div
    v-if="viewers.length"
    class="flex flex-wrap items-center gap-2 rounded-lg border px-3 py-2 text-sm"
    :class="
      typing.length
        ? 'border-amber-300 bg-amber-50 text-amber-900'
        : 'border-sky-200 bg-sky-50 text-sky-900'
    "
    role="status"
    data-test="presence"
  >
    <span
      class="size-2 rounded-full"
      :class="typing.length ? 'animate-pulse bg-amber-500' : 'bg-sky-500'"
      aria-hidden="true"
    />
    <span v-if="typing.length" data-test="presence-typing">
      {{ names(typing) }} {{ typing.length === 1 ? 'is' : 'are' }} typing a reply. Check before you
      answer.
    </span>
    <span v-if="watching.length" data-test="presence-viewing">
      {{ names(watching) }} {{ watching.length === 1 ? 'is' : 'are' }} also viewing this ticket.
    </span>
  </div>
</template>
