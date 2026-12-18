import { http } from '@/lib/http'
import type { Invitation, InvitationPreview, User, Workspace, WorkspaceRole } from '@/types/api'

export type InvitableRole = Exclude<WorkspaceRole, 'owner'>

export const invitationService = {
  async list(slug: string) {
    const { data } = await http.get<Invitation[]>(`/workspaces/${slug}/invitations`)
    return data
  },

  /** Sends an invitation, or a fresh link when the address was already invited. */
  async send(slug: string, payload: { email: string; role: InvitableRole }) {
    const { data } = await http.post<Invitation>(`/workspaces/${slug}/invitations`, payload)
    return data
  },

  async revoke(slug: string, invitationId: number) {
    await http.delete(`/workspaces/${slug}/invitations/${invitationId}`)
  },

  async preview(token: string) {
    const { data } = await http.get<InvitationPreview>(`/invitations/${token}`)
    return data
  },

  async accept(token: string) {
    const { data } = await http.post<Workspace>(`/invitations/${token}/accept`)
    return data
  },

  async register(
    token: string,
    payload: { name: string; password: string; password_confirmation: string },
  ) {
    const { data } = await http.post<{ user: User; workspace: Workspace; token: string }>(
      `/invitations/${token}/register`,
      { ...payload, device_name: 'web' },
    )
    return data
  },
}
