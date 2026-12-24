import { http } from '@/lib/http'
import type { MessageType, Paginated, Ticket, TicketMessage, TicketStatus } from '@/types/api'

/** Query parameters the tickets API understands. Lists are sent comma separated. */
export interface TicketQuery {
  status?: string
  priority?: string
  assignee?: string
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

  async messages(slug: string, number: number) {
    const { data } = await http.get<TicketMessage[]>(
      `/workspaces/${slug}/tickets/${number}/messages`,
    )
    return data
  },

  async postMessage(slug: string, number: number, payload: { type: MessageType; body: string }) {
    const { data } = await http.post<TicketMessage>(
      `/workspaces/${slug}/tickets/${number}/messages`,
      payload,
    )
    return data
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
}
