<script setup lang="ts">
import { computed } from 'vue'

import { slaClock, slaLabel, type SlaTone } from '@/lib/sla'
import type { Ticket } from '@/types/api'

const props = defineProps<{
  ticket: Pick<Ticket, 'status' | 'first_responded_at' | 'sla'>
  now: Date
}>()

const clock = computed(() => slaClock(props.ticket, props.now))

const styles: Record<SlaTone, string> = {
  on_track: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
  due_soon: 'bg-amber-50 text-amber-800 ring-amber-300',
  breached: 'bg-red-50 text-red-700 ring-red-300',
  paused: 'bg-slate-100 text-slate-600 ring-slate-200',
}

const title = computed(() =>
  clock.value
    ? `${clock.value.target === 'first_response' ? 'First reply' : 'Resolution'} due ${clock.value.due.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })}`
    : undefined,
)
</script>

<template>
  <span
    v-if="clock"
    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset"
    :class="styles[clock.tone]"
    :title="title"
    :data-tone="clock.tone"
    data-test="sla-badge"
  >
    <svg
      viewBox="0 0 16 16"
      class="size-3"
      fill="none"
      stroke="currentColor"
      stroke-width="1.6"
      aria-hidden="true"
    >
      <circle cx="8" cy="8" r="6.2" />
      <path d="M8 4.6V8l2.2 1.6" stroke-linecap="round" />
    </svg>
    {{ slaLabel(clock) }}
  </span>
  <span v-else class="text-xs text-slate-400" data-test="sla-none">—</span>
</template>
