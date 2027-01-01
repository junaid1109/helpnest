import { http } from '@/lib/http'
import type { AppNotification } from '@/types/api'

export interface NotificationPage {
  data: AppNotification[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
    unread_count: number
  }
}

export const notificationService = {
  async list(params: { unread?: boolean; per_page?: number } = {}) {
    const { data } = await http.get<NotificationPage>('/notifications', {
      params: { ...params, unread: params.unread ? 1 : undefined },
    })
    return data
  },

  async unreadCount() {
    const { data } = await http.get<{ unread_count: number }>('/notifications/unread-count')
    return data.unread_count
  },

  async read(id: string) {
    const { data } = await http.post<AppNotification>(`/notifications/${id}/read`)
    return data
  },

  async readAll() {
    await http.post('/notifications/read-all')
  },
}
