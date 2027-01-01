<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { since } from '@/lib/time'
import { POLL_MS, useNotificationStore } from '@/stores/notifications'
import type { AppNotification } from '@/types/api'

const store = useNotificationStore()
const router = useRouter()
const open = ref(false)
const root = ref<HTMLElement | null>(null)

const badge = computed(() => (store.unreadCount > 9 ? '9+' : String(store.unreadCount)))
const label = computed(() =>
  store.unreadCount === 0 ? 'Notifications' : `Notifications, ${store.unreadCount} unread`,
)

let timer: ReturnType<typeof setInterval> | undefined

function onVisible() {
  if (document.visibilityState === 'visible') void store.refreshCount()
}

function onOutside(event: MouseEvent) {
  if (open.value && root.value && !root.value.contains(event.target as Node)) open.value = false
}

onMounted(() => {
  void store.refreshCount()
  timer = setInterval(() => void store.refreshCount(), POLL_MS)
  document.addEventListener('visibilitychange', onVisible)
  document.addEventListener('click', onOutside)
})

onBeforeUnmount(() => {
  clearInterval(timer)
  document.removeEventListener('visibilitychange', onVisible)
  document.removeEventListener('click', onOutside)
})

async function toggle() {
  open.value = !open.value
  if (open.value) await store.loadRecent().catch(() => undefined)
}

async function follow(notification: AppNotification) {
  open.value = false
  await store.markRead(notification)
  await router.push({
    name: 'tickets.show',
    params: {
      workspace: notification.data.workspace.slug,
      number: notification.data.ticket.number,
    },
  })
}
</script>

<template>
  <div ref="root" class="relative" @keydown.escape="open = false">
    <button
      type="button"
      class="relative grid size-9 place-items-center rounded-lg text-slate-300 transition hover:bg-white/5 hover:text-white"
      :aria-label="label"
      :aria-expanded="open"
      data-test="bell"
      @click="toggle"
    >
      <svg
        viewBox="0 0 20 20"
        class="size-5"
        fill="none"
        stroke="currentColor"
        stroke-width="1.6"
        aria-hidden="true"
      >
        <path d="M5 8a5 5 0 0 1 10 0c0 4 1.5 5.5 1.5 5.5h-13S5 12 5 8Z" stroke-linejoin="round" />
        <path d="M8.5 16.5a1.6 1.6 0 0 0 3 0" stroke-linecap="round" />
      </svg>
      <span
        v-if="store.unreadCount > 0"
        class="absolute -top-0.5 -right-0.5 grid min-w-4 place-items-center rounded-full bg-red-500 px-1 text-[10px] leading-4 font-semibold text-white"
        data-test="unread-badge"
      >
        {{ badge }}
      </span>
    </button>

    <div
      v-if="open"
      class="absolute top-11 left-0 z-30 w-80 overflow-hidden rounded-xl border border-slate-200 bg-white text-slate-700 shadow-xl"
      role="dialog"
      aria-label="Notifications"
      data-test="panel"
    >
      <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
        <p class="text-sm font-semibold text-slate-900">Notifications</p>
        <button
          v-if="store.unreadCount > 0"
          type="button"
          class="text-xs text-brand-700 hover:underline"
          data-test="read-all"
          @click="store.markAllRead()"
        >
          Mark all as read
        </button>
      </div>

      <p v-if="store.loading && store.items.length === 0" class="px-4 py-6 text-sm text-slate-500">
        Loading…
      </p>
      <p
        v-else-if="store.items.length === 0"
        class="px-4 py-6 text-sm text-slate-500"
        data-test="empty"
      >
        You're all caught up.
      </p>

      <ul v-else class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
        <li v-for="item in store.items" :key="item.id">
          <button
            type="button"
            class="flex w-full gap-3 px-4 py-3 text-left hover:bg-slate-50"
            :class="{ 'bg-brand-50/50': !item.read_at }"
            data-test="notification"
            @click="follow(item)"
          >
            <span
              class="mt-1.5 size-2 shrink-0 rounded-full"
              :class="item.read_at ? 'bg-transparent' : 'bg-brand-500'"
              :data-unread="!item.read_at"
            />
            <span class="min-w-0 flex-1 space-y-0.5">
              <span class="block text-sm font-medium text-slate-900">{{ item.data.message }}</span>
              <span class="block truncate text-xs text-slate-500">{{
                item.data.ticket.subject
              }}</span>
              <span v-if="item.data.excerpt" class="block truncate text-xs text-slate-400">
                “{{ item.data.excerpt }}”
              </span>
              <span class="block text-xs text-slate-400">
                {{ item.data.workspace.name }} · {{ since(item.created_at) }}
              </span>
            </span>
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>
