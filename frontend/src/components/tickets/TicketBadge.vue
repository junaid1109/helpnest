<script setup lang="ts">
import { computed } from 'vue'

import { priorityLabels, priorityWeight, statusLabels } from '@/lib/ticketViews'
import type { TicketPriority, TicketStatus } from '@/types/api'

const props = defineProps<
  { kind: 'status'; value: TicketStatus } | { kind: 'priority'; value: TicketPriority }
>()

const styles: Record<string, string> = {
  open: 'bg-blue-50 text-blue-700 ring-blue-200',
  pending: 'bg-amber-50 text-amber-700 ring-amber-200',
  on_hold: 'bg-slate-100 text-slate-600 ring-slate-200',
  solved: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
  closed: 'bg-slate-50 text-slate-500 ring-slate-200',
  low: 'bg-slate-50 text-slate-500 ring-slate-200',
  normal: 'bg-sky-50 text-sky-700 ring-sky-200',
  high: 'bg-orange-50 text-orange-700 ring-orange-200',
  urgent: 'bg-red-50 text-red-700 ring-red-200',
}

const label = computed(() =>
  props.kind === 'status' ? statusLabels[props.value] : priorityLabels[props.value],
)
</script>

<template>
  <span
    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
    :class="styles[value]"
    :data-kind="kind"
  >
    <span
      v-if="kind === 'priority'"
      class="inline-flex gap-px"
      aria-hidden="true"
      data-test="priority-bars"
    >
      <span
        v-for="bar in 4"
        :key="bar"
        class="h-2 w-0.5 rounded-sm"
        :class="
          bar <= priorityWeight[value as TicketPriority] ? 'bg-current' : 'bg-current opacity-25'
        "
      />
    </span>
    {{ label }}
  </span>
</template>
