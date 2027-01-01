import { defineStore } from 'pinia'
import { ref } from 'vue'

import { notificationService } from '@/services/notifications'
import type { AppNotification } from '@/types/api'

/** How often the unread count is checked while the app is open. */
export const POLL_MS = 60_000

/** How many recent notifications the bell shows. */
export const RECENT_LIMIT = 15

export const useNotificationStore = defineStore('notifications', () => {
  const unreadCount = ref(0)
  const items = ref<AppNotification[]>([])
  const loading = ref(false)

  async function refreshCount() {
    try {
      unreadCount.value = await notificationService.unreadCount()
    } catch {
      // A missed poll is not worth interrupting anyone for; the next one will catch up.
    }
  }

  async function loadRecent() {
    loading.value = true
    try {
      const page = await notificationService.list({ per_page: RECENT_LIMIT })
      items.value = page.data
      unreadCount.value = page.meta.unread_count
    } finally {
      loading.value = false
    }
  }

  async function markRead(notification: AppNotification) {
    if (notification.read_at) return
    // Show it as read straight away; the request only confirms it.
    notification.read_at = new Date().toISOString()
    unreadCount.value = Math.max(unreadCount.value - 1, 0)
    await notificationService.read(notification.id).catch(() => undefined)
  }

  async function markAllRead() {
    const now = new Date().toISOString()
    items.value.forEach((item) => (item.read_at ??= now))
    unreadCount.value = 0
    await notificationService.readAll()
  }

  function $reset() {
    unreadCount.value = 0
    items.value = []
  }

  return { unreadCount, items, loading, refreshCount, loadRecent, markRead, markAllRead, $reset }
})
