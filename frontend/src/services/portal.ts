import { http } from '@/lib/http'

export interface PortalInfo {
  name: string
  slug: string
  accepting_tickets: boolean
}

export interface PortalRequest {
  name: string
  email: string
  subject: string
  message: string
  /** Hidden from people; only bots fill it in. */
  website?: string
}

export const portalService = {
  async get(slug: string) {
    const { data } = await http.get<PortalInfo>(`/portal/${slug}`)
    return data
  },

  async submit(slug: string, request: PortalRequest) {
    const { data } = await http.post<{ reference: string; message: string }>(
      `/portal/${slug}/tickets`,
      request,
    )
    return data
  },
}
