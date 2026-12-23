<script setup lang="ts">
import type { TicketMessage } from '@/types/api'

defineProps<{ messages: TicketMessage[] }>()

function when(date: string) {
  return new Date(date).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
}
</script>

<template>
  <ol class="space-y-4" aria-label="Conversation">
    <li
      v-for="message in messages"
      :key="message.id"
      class="rounded-xl border p-4"
      :class="
        message.type === 'note'
          ? 'border-amber-200 border-l-4 border-l-amber-400 bg-amber-50'
          : message.author.type === 'customer'
            ? 'border-slate-200 bg-white'
            : 'border-brand-100 bg-brand-50/40'
      "
      :data-test="`message-${message.type}`"
    >
      <header class="mb-2 flex items-center justify-between gap-3 text-xs text-slate-500">
        <span>
          <span class="font-medium text-slate-800">{{ message.author.name }}</span>
          <span
            v-if="message.type === 'note'"
            class="ml-1 rounded bg-amber-200/70 px-1.5 py-0.5 font-medium text-amber-800"
          >
            Internal note
          </span>
          <span v-else-if="message.author.type === 'customer'"> · customer</span>
        </span>
        <time :datetime="message.created_at">{{ when(message.created_at) }}</time>
      </header>
      <p class="text-sm whitespace-pre-line text-slate-700">{{ message.body }}</p>
    </li>
    <li v-if="messages.length === 0" class="text-sm text-slate-500" data-test="no-messages">
      No messages yet.
    </li>
  </ol>
</template>
