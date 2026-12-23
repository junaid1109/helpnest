import { http } from '@/lib/http'
import type { Paginated, Ticket } from '@/types/api'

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
}
