<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import CannedReplyPicker from '@/components/tickets/CannedReplyPicker.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { addFiles, formatBytes } from '@/lib/attachments'
import { errorMessage, validationErrors } from '@/lib/http'
import { cannedReplyService } from '@/services/cannedReplies'
import { ticketService } from '@/services/tickets'
import type { CannedReply, MessageType, TicketMessage } from '@/types/api'

const props = defineProps<{
  workspace: string
  number: number
  /** Closed tickets take internal notes but no more public replies. */
  repliesLocked?: boolean
}>()
const emit = defineEmits<{ sent: [message: TicketMessage]; composing: [value: boolean] }>()

const mode = ref<MessageType>(props.repliesLocked ? 'note' : 'reply')
const drafts = ref<Record<MessageType, string>>({ reply: '', note: '' })
const error = ref('')
const sending = ref(false)
const files = ref<File[]>([])
const fileProblems = ref<string[]>([])
const fileInput = ref<HTMLInputElement | null>(null)
const textarea = ref<HTMLTextAreaElement | null>(null)
const pickerOpen = ref(false)
const inserting = ref(false)

watch(
  () => props.repliesLocked,
  (locked) => {
    if (locked) mode.value = 'note'
  },
)

const isNote = computed(() => mode.value === 'note')

/** Only a public reply in progress counts as "typing", since that is what could collide. */
const composing = computed(() => !isNote.value && drafts.value.reply.trim().length > 0)
watch(composing, (value) => emit('composing', value))
const body = computed({
  get: () => drafts.value[mode.value],
  set: (value: string) => (drafts.value[mode.value] = value),
})
const canSend = computed(
  () => (body.value.trim().length > 0 || files.value.length > 0) && !sending.value,
)

function pickFiles(event: Event) {
  const input = event.target as HTMLInputElement
  const result = addFiles(files.value, Array.from(input.files ?? []))
  files.value = result.files
  fileProblems.value = result.problems
  input.value = ''
}

function removeFile(index: number) {
  files.value = files.value.filter((_, i) => i !== index)
  fileProblems.value = []
}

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

/** Typing "/refund" alone in the box opens the picker filtered to that shortcut. */
const slashQuery = computed(() => (/^\/[\w-]*$/.test(body.value) ? body.value : ''))

watch(slashQuery, (query) => {
  if (query) pickerOpen.value = true
})

async function insertCanned(reply: CannedReply) {
  inserting.value = true
  error.value = ''

  try {
    const text = await cannedReplyService.render(props.workspace, reply.id, props.number)

    if (slashQuery.value) {
      body.value = text
    } else {
      const el = textarea.value
      const at = el?.selectionStart ?? body.value.length
      const end = el?.selectionEnd ?? at
      body.value = body.value.slice(0, at) + text + body.value.slice(end)
    }

    pickerOpen.value = false
    textarea.value?.focus()
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    inserting.value = false
  }
}

/** Lets the page put the cursor in the box, for example after the "r" shortcut. */
function focusReply() {
  if (!props.repliesLocked) mode.value = 'reply'
  textarea.value?.focus()
}

defineExpose({ focusReply })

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
      ...(files.value.length ? { files: files.value } : {}),
    })
    drafts.value[type] = ''
    files.value = []
    fileProblems.value = []
    emit('sent', message)
  } catch (e) {
    const errors = validationErrors(e)
    const fileError = Object.entries(errors).find(([key]) => key.startsWith('attachments'))?.[1]
    error.value = errors.type ?? errors.body ?? fileError ?? errorMessage(e)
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
    <div v-if="pickerOpen" class="px-4 pt-3">
      <CannedReplyPicker
        :workspace="workspace"
        :query="slashQuery"
        @pick="insertCanned"
        @close="pickerOpen = false"
      />
      <p v-if="inserting" class="mt-1 text-xs text-slate-500">Filling in the reply…</p>
    </div>
    <textarea
      id="message-body"
      ref="textarea"
      v-model="body"
      rows="4"
      :placeholder="copy.placeholder"
      class="block w-full resize-y border-0 bg-transparent px-4 py-3 text-sm outline-none"
      data-test="message-body"
      @keydown="onKeydown"
    />
    <div v-if="files.length || fileProblems.length" class="space-y-1 px-4 pb-2">
      <ul class="flex flex-wrap gap-2" aria-label="Files to attach">
        <li
          v-for="(file, index) in files"
          :key="`${file.name}-${index}`"
          class="flex items-center gap-2 rounded-md border border-slate-200 bg-white px-2 py-1 text-xs"
          data-test="pending-file"
        >
          <span class="max-w-48 truncate">{{ file.name }}</span>
          <span class="text-slate-400">{{ formatBytes(file.size) }}</span>
          <button
            type="button"
            class="text-slate-400 hover:text-red-600"
            :aria-label="`Remove ${file.name}`"
            @click="removeFile(index)"
          >
            ×
          </button>
        </li>
      </ul>
      <p
        v-for="problem in fileProblems"
        :key="problem"
        class="text-xs text-red-600"
        data-test="file-problem"
      >
        {{ problem }}
      </p>
    </div>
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
      <div class="flex items-center gap-2">
        <input
          ref="fileInput"
          type="file"
          multiple
          class="sr-only"
          aria-label="Attach files"
          data-test="file-input"
          @change="pickFiles"
        />
        <BaseButton
          variant="ghost"
          :disabled="sending || inserting"
          :aria-expanded="pickerOpen"
          data-test="open-canned"
          @click="pickerOpen = !pickerOpen"
        >
          Canned reply
        </BaseButton>
        <BaseButton
          variant="ghost"
          :disabled="sending"
          data-test="attach"
          @click="fileInput?.click()"
        >
          Attach
        </BaseButton>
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
    </div>
  </form>
</template>
