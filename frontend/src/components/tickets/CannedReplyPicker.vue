<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'

import { errorMessage } from '@/lib/http'
import { cannedReplyService } from '@/services/cannedReplies'
import type { CannedReply } from '@/types/api'

const props = defineProps<{ workspace: string; query?: string }>()
const emit = defineEmits<{ pick: [reply: CannedReply]; close: [] }>()

const replies = ref<CannedReply[]>([])
const search = ref(props.query ?? '')
const loading = ref(true)
const error = ref('')
const active = ref(0)
const input = ref<HTMLInputElement | null>(null)

onMounted(async () => {
  try {
    replies.value = await cannedReplyService.list(props.workspace)
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
  await nextTick()
  input.value?.focus()
})

watch(
  () => props.query,
  (query) => (search.value = query ?? ''),
)

/** Filtering happens here, so typing feels instant; the list is small. */
const matches = computed(() => {
  const term = search.value.trim().toLowerCase().replace(/^\//, '')
  if (!term) return replies.value
  return replies.value.filter(
    (reply) => reply.title.toLowerCase().includes(term) || (reply.shortcut ?? '').startsWith(term),
  )
})

watch(matches, () => (active.value = 0))

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'ArrowDown') {
    event.preventDefault()
    active.value = Math.min(active.value + 1, matches.value.length - 1)
  } else if (event.key === 'ArrowUp') {
    event.preventDefault()
    active.value = Math.max(active.value - 1, 0)
  } else if (event.key === 'Enter') {
    event.preventDefault()
    const reply = matches.value[active.value]
    if (reply) emit('pick', reply)
  } else if (event.key === 'Escape') {
    emit('close')
  }
}
</script>

<template>
  <div
    class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-2 shadow-lg"
    role="dialog"
    aria-label="Insert a canned reply"
    data-test="canned-picker"
  >
    <input
      ref="input"
      v-model="search"
      type="search"
      placeholder="Search canned replies or /shortcut"
      class="mb-2 block w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"
      data-test="canned-search"
      @keydown="onKeydown"
    />
    <p v-if="loading" class="px-2 py-3 text-xs text-slate-500">Loading…</p>
    <p v-else-if="error" class="px-2 py-3 text-xs text-red-600">{{ error }}</p>
    <p
      v-else-if="matches.length === 0"
      class="px-2 py-3 text-xs text-slate-500"
      data-test="canned-empty"
    >
      {{ replies.length ? 'Nothing matches.' : 'No canned replies yet.' }}
    </p>
    <ul v-else class="max-h-64 overflow-y-auto" role="listbox">
      <li
        v-for="(reply, index) in matches"
        :key="reply.id"
        role="option"
        :aria-selected="index === active"
      >
        <button
          type="button"
          class="block w-full rounded-lg px-2 py-1.5 text-left"
          :class="index === active ? 'bg-brand-50' : 'hover:bg-slate-50'"
          data-test="canned-option"
          @mouseenter="active = index"
          @click="emit('pick', reply)"
        >
          <span class="flex items-center justify-between gap-2 text-sm font-medium text-slate-800">
            {{ reply.title }}
            <span v-if="reply.shortcut" class="text-xs font-normal text-slate-400"
              >/{{ reply.shortcut }}</span
            >
          </span>
          <span class="line-clamp-1 text-xs text-slate-500">{{ reply.body }}</span>
        </button>
      </li>
    </ul>
  </div>
</template>
