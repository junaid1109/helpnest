<script setup lang="ts">
import { ref } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import { errorMessage } from '@/lib/http'
import { statusLabels } from '@/lib/ticketViews'
import { type BulkAction, type BulkResult, ticketService } from '@/services/tickets'
import type { TicketStatus } from '@/types/api'

const props = defineProps<{ workspace: string; numbers: number[] }>()
const emit = defineEmits<{ done: [result: BulkResult]; clear: [] }>()

const busy = ref(false)
const error = ref('')

async function run(action: BulkAction) {
  busy.value = true
  error.value = ''

  try {
    emit('done', await ticketService.bulk(props.workspace, props.numbers, action))
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

function close() {
  const count = props.numbers.length
  if (
    window.confirm(
      `Close ${count} ticket${count === 1 ? '' : 's'}? Closed tickets take no more replies.`,
    )
  ) {
    void run({ action: 'close' })
  }
}

function changeStatus(event: Event) {
  const select = event.target as HTMLSelectElement
  const status = select.value as TicketStatus | ''
  select.value = ''
  if (status) void run({ action: 'status', status })
}
</script>

<template>
  <div
    class="flex flex-wrap items-center gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-2 text-sm"
    role="toolbar"
    aria-label="Bulk actions"
    data-test="bulk-bar"
  >
    <span class="font-medium text-brand-800" data-test="bulk-count">
      {{ numbers.length }} selected
    </span>
    <BaseButton
      variant="secondary"
      :disabled="busy"
      data-test="bulk-mine"
      @click="run({ action: 'assign', assignee_id: 'me' })"
    >
      Assign to me
    </BaseButton>
    <BaseButton
      variant="secondary"
      :disabled="busy"
      data-test="bulk-unassign"
      @click="run({ action: 'assign', assignee_id: null })"
    >
      Unassign
    </BaseButton>
    <label class="sr-only" for="bulk-status">Change status</label>
    <select
      id="bulk-status"
      class="rounded-lg border border-slate-300 bg-white px-2 py-1.5"
      :disabled="busy"
      data-test="bulk-status"
      @change="changeStatus"
    >
      <option value="">Change status…</option>
      <option v-for="(label, value) in statusLabels" :key="value" :value="value">
        {{ label }}
      </option>
    </select>
    <BaseButton variant="danger" :disabled="busy" data-test="bulk-close" @click="close"
      >Close</BaseButton
    >
    <button
      type="button"
      class="ml-auto text-xs text-slate-500 hover:text-slate-800"
      @click="emit('clear')"
    >
      Clear selection
    </button>
    <p v-if="error" class="w-full text-xs text-red-600" data-test="bulk-error">{{ error }}</p>
  </div>
</template>
