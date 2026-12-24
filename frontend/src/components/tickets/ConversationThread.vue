<script setup lang="ts">
import { ref } from 'vue'

import { formatBytes } from '@/lib/attachments'
import { errorMessage } from '@/lib/http'
import { ticketService } from '@/services/tickets'
import type { MessageAttachment, TicketMessage } from '@/types/api'

const props = defineProps<{ messages: TicketMessage[]; workspace: string; number: number }>()

const downloadError = ref('')

async function download(attachment: MessageAttachment) {
  downloadError.value = ''
  try {
    await ticketService.downloadAttachment(props.workspace, props.number, attachment)
  } catch (e) {
    downloadError.value = errorMessage(e)
  }
}

function when(date: string) {
  return new Date(date).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
}
</script>

<template>
  <p v-if="downloadError" class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
    {{ downloadError }}
  </p>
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
      <p v-if="message.body" class="text-sm whitespace-pre-line text-slate-700">
        {{ message.body }}
      </p>
      <ul v-if="message.attachments?.length" class="mt-3 flex flex-wrap gap-2">
        <li v-for="attachment in message.attachments" :key="attachment.id">
          <button
            type="button"
            class="flex items-center gap-2 rounded-md border border-slate-200 bg-white px-2 py-1 text-xs hover:border-brand-300"
            data-test="attachment"
            @click="download(attachment)"
          >
            <span class="font-medium text-slate-700">{{ attachment.name }}</span>
            <span class="text-slate-400">{{ formatBytes(attachment.size) }}</span>
          </button>
        </li>
      </ul>
    </li>
    <li v-if="messages.length === 0" class="text-sm text-slate-500" data-test="no-messages">
      No messages yet.
    </li>
  </ol>
</template>
