<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import BaseButton from '@/components/ui/BaseButton.vue'
import { errorMessage, validationErrors } from '@/lib/http'
import { ticketService } from '@/services/tickets'
import type { MessageType, TicketMessage } from '@/types/api'

const props = defineProps<{
  workspace: string
  number: number
  /** Closed tickets take internal notes but no more public replies. */
  repliesLocked?: boolean
}>()
const emit = defineEmits<{ sent: [message: TicketMessage] }>()

const mode = ref<MessageType>(props.repliesLocked ? 'note' : 'reply')
const drafts = ref<Record<MessageType, string>>({ reply: '', note: '' })
const error = ref('')
const sending = ref(false)

watch(
  () => props.repliesLocked,
  (locked) => {
    if (locked) mode.value = 'note'
  },
)

const isNote = computed(() => mode.value === 'note')
const body = computed({
  get: () => drafts.value[mode.value],
  set: (value: string) => (drafts.value[mode.value] = value),
})
const canSend = computed(() => body.value.trim().length > 0 && !sending.value)

const copy = computed(() =>
  isNote.value
    ? {
        label: 'Add an internal note',
        placeholder: 'Write a note for your team…',
        hint: 'Only your team sees internal notes.',
        button: 'Add note',
      }
    : {
        label: 'Reply to the customer',
        placeholder: 'Write a reply…',
        hint: 'The customer will see this reply.',
        button: 'Send reply',
      },
)

function switchTo(next: MessageType) {
  if (next === 'reply' && props.repliesLocked) return
  mode.value = next
  error.value = ''
}

async function send() {
  if (!canSend.value) return

  sending.value = true
  error.value = ''
  const type = mode.value

  try {
    const message = await ticketService.postMessage(props.workspace, props.number, {
      type,
      body: drafts.value[type].trim(),
    })
    drafts.value[type] = ''
    emit('sent', message)
  } catch (e) {
    const errors = validationErrors(e)
    error.value = errors.type ?? errors.body ?? errorMessage(e)
  } finally {
    sending.value = false
  }
}

/** Ctrl+Enter or Cmd+Enter sends, so long messages can still use Enter for new lines. */
function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
    event.preventDefault()
    void send()
  }
}
</script>

<template>
  <form
    class="rounded-xl border transition-colors"
    :class="isNote ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-white'"
    :data-mode="mode"
    data-test="composer"
    @submit.prevent="send"
  >
    <div
      class="flex gap-1 border-b px-2 pt-2"
      :class="isNote ? 'border-amber-200' : 'border-slate-100'"
      role="tablist"
    >
      <button
        type="button"
        role="tab"
        class="rounded-t-md px-3 py-1.5 text-xs font-medium disabled:cursor-not-allowed disabled:opacity-50"
        :class="
          !isNote ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500 hover:text-slate-800'
        "
        :aria-selected="!isNote"
        :disabled="repliesLocked"
        :title="repliesLocked ? 'This ticket is closed, so it takes no more replies.' : undefined"
        data-test="tab-reply"
        @click="switchTo('reply')"
      >
        Public reply
      </button>
      <button
        type="button"
        role="tab"
        class="rounded-t-md px-3 py-1.5 text-xs font-medium"
        :class="isNote ? 'bg-amber-100 text-amber-800' : 'text-slate-500 hover:text-slate-800'"
        :aria-selected="isNote"
        data-test="tab-note"
        @click="switchTo('note')"
      >
        Internal note
      </button>
    </div>
    <label for="message-body" class="sr-only">{{ copy.label }}</label>
    <textarea
      id="message-body"
      v-model="body"
      rows="4"
      :placeholder="copy.placeholder"
      class="block w-full resize-y border-0 bg-transparent px-4 py-3 text-sm outline-none"
      data-test="message-body"
      @keydown="onKeydown"
    />
    <div
      class="flex items-center justify-between gap-3 border-t px-4 py-2"
      :class="isNote ? 'border-amber-200' : 'border-slate-100'"
    >
      <p v-if="error" class="text-xs text-red-600" data-test="composer-error">{{ error }}</p>
      <p
        v-else
        class="text-xs"
        :class="isNote ? 'text-amber-700' : 'text-slate-400'"
        data-test="hint"
      >
        {{ copy.hint }}
      </p>
      <BaseButton
        type="submit"
        :variant="isNote ? 'secondary' : 'primary'"
        :loading="sending"
        :disabled="!canSend"
        data-test="send"
      >
        {{ copy.button }}
      </BaseButton>
    </div>
  </form>
</template>
