import { http } from '@/lib/http'
import type {
  MessageAttachment,
  MessageType,
  Paginated,
  Ticket,
  TicketMessage,
  TicketStatus,
  TicketViewer,
} from '@/types/api'

/** Query parameters the tickets API understands. Lists are sent comma separated. */
export interface TicketQuery {
  status?: string
  priority?: string
  assignee?: string
  tag?: string
  customer?: number
  q?: string
  sort?: 'urgency' | 'newest' | 'oldest' | 'updated'
  page?: number
  per_page?: number
}

export type BulkAction =
  | { action: 'assign'; assignee_id: number | 'me' | null }
  | { action: 'status'; status: TicketStatus }
  | { action: 'close' }

export interface BulkResult {
  updated: number[]
  skipped: { number: number; reason: string }[]
}

export const ticketService = {
  async list(slug: string, query: TicketQuery = {}) {
    const params = Object.fromEntries(
      Object.entries(query).filter(([, value]) => value !== undefined && value !== ''),
    )
    const { data } = await http.get<Paginated<Ticket>>(`/workspaces/${slug}/tickets`, { params })
    return data
  },

  async get(slug: string, number: number) {
    const { data } = await http.get<Ticket>(`/workspaces/${slug}/tickets/${number}`)
    return data
  },

  async update(
    slug: string,
    number: number,
    payload: Partial<Pick<Ticket, 'subject' | 'priority' | 'channel'>>,
  ) {
    const { data } = await http.patch<Ticket>(`/workspaces/${slug}/tickets/${number}`, payload)
    return data
  },

  async messages(slug: string, number: number) {
    const { data } = await http.get<TicketMessage[]>(
      `/workspaces/${slug}/tickets/${number}/messages`,
    )
    return data
  },

  async postMessage(
    slug: string,
    number: number,
    payload: { type: MessageType; body: string; files?: File[] },
  ) {
    const url = `/workspaces/${slug}/tickets/${number}/messages`
    const files = payload.files ?? []

    if (files.length === 0) {
      const { data } = await http.post<TicketMessage>(url, {
        type: payload.type,
        body: payload.body,
      })
      return data
    }

    const form = new FormData()
    form.append('type', payload.type)
    if (payload.body) form.append('body', payload.body)
    files.forEach((file) => form.append('attachments[]', file))

    const { data } = await http.post<TicketMessage>(url, form)
    return data
  },

  /** Attachments need the API token, so they are fetched as a blob rather than linked to. */
  async downloadAttachment(slug: string, number: number, attachment: MessageAttachment) {
    const { data } = await http.get<Blob>(
      `/workspaces/${slug}/tickets/${number}/attachments/${attachment.id}`,
      { responseType: 'blob' },
    )
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = attachment.name
    link.click()
    URL.revokeObjectURL(url)
  },

  async setStatus(slug: string, number: number, status: TicketStatus) {
    const { data } = await http.put<Ticket>(`/workspaces/${slug}/tickets/${number}/status`, {
      status,
    })
    return data
  },

  /** Pass a member id, "me", or null to unassign. */
  async assign(slug: string, number: number, assigneeId: number | 'me' | null) {
    const { data } = await http.put<Ticket>(`/workspaces/${slug}/tickets/${number}/assignee`, {
      assignee_id: assigneeId,
    })
    return data
  },

  /** Run one action over several tickets; tickets that cannot take it come back as skipped. */
  async bulk(slug: string, numbers: number[], action: BulkAction) {
    const { data } = await http.post<BulkResult>(`/workspaces/${slug}/tickets/bulk`, {
      numbers,
      ...action,
    })
    return data
  },

  /** Tell the team you have this ticket open, and get back who else does. */
  async heartbeat(slug: string, number: number, composing: boolean) {
    const { data } = await http.post<{ viewers: TicketViewer[] }>(
      `/workspaces/${slug}/tickets/${number}/presence`,
      { composing },
    )
    return data.viewers
  },

  async leave(slug: string, number: number) {
    await http.delete(`/workspaces/${slug}/tickets/${number}/presence`)
  },
}
