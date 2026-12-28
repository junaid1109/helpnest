import { http } from '@/lib/http'
import type { CannedReply } from '@/types/api'

export const cannedReplyService = {
  async list(slug: string, q = '') {
    const { data } = await http.get<CannedReply[]>(`/workspaces/${slug}/canned-replies`, {
      params: q ? { q } : {},
    })
    return data
  },

  /** The reply's text with its placeholders filled in for one ticket. */
  async render(slug: string, id: number, ticketNumber: number) {
    const { data } = await http.post<{ body: string }>(
      `/workspaces/${slug}/canned-replies/${id}/render`,
      { ticket: ticketNumber },
    )
    return data.body
  },
}
