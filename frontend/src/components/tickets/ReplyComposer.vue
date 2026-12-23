<script setup lang="ts">
import { computed, ref } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { ticketService } from '@/services/tickets'
import type { TicketMessage } from '@/types/api'

const props = defineProps<{ workspace: string; number: number; disabled?: boolean }>()
const emit = defineEmits<{ sent: [message: TicketMessage] }>()

const body = ref('')
const error = ref('')
const sending = ref(false)

const canSend = computed(() => body.value.trim().length > 0 && !sending.value && !props.disabled)

async function send() {
  if (!canSend.value) return

  sending.value = true
  error.value = ''

  try {
    const message = await ticketService.postMessage(props.workspace, props.number, {
      type: 'reply',
      body: body.value.trim(),
    })
    body.value = ''
    emit('sent', message)
  } catch (e) {
    const errors = validationErrors(e)
    error.value = errors.type ?? errors.body ?? errorMessage(e)
  } finally {
    sending.value = false
  }
}

/** Ctrl+Enter or Cmd+Enter sends, so long replies can still use Enter for new lines. */
function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
    event.preventDefault()
    void send()
  }
}
</script>

<template>
  <form class="rounded-xl border border-slate-200 bg-white" @submit.prevent="send">
    <label for="reply-body" class="sr-only">Reply to the customer</label>
    <textarea
      id="reply-body"
      v-model="body"
      rows="4"
      :disabled="disabled"
      :placeholder="
        disabled ? 'This ticket is closed, so it takes no more replies.' : 'Write a reply…'
      "
      class="block w-full resize-y rounded-t-xl border-0 px-4 py-3 text-sm outline-none disabled:bg-slate-50"
      data-test="reply-body"
      @keydown="onKeydown"
    />
    <div class="flex items-center justify-between gap-3 border-t border-slate-100 px-4 py-2">
      <p v-if="error" class="text-xs text-red-600" data-test="reply-error">{{ error }}</p>
      <p v-else class="text-xs text-slate-400">The customer will see this reply.</p>
      <BaseButton type="submit" :loading="sending" :disabled="!canSend" data-test="send-reply">
        Send reply
      </BaseButton>
    </div>
  </form>
</template>
