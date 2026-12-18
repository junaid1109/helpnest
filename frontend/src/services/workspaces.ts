import { http } from '@/lib/http'
import type { Member, Workspace, WorkspaceRole } from '@/types/api'

export const workspaceService = {
  async list() {
    const { data } = await http.get<Workspace[]>('/workspaces')
    return data
  },

  async create(payload: { name: string; timezone?: string }) {
    const { data } = await http.post<Workspace>('/workspaces', payload)
    return data
  },

  async show(slug: string) {
    const { data } = await http.get<Workspace>(`/workspaces/${slug}`)
    return data
  },

  async update(slug: string, payload: Partial<Pick<Workspace, 'name' | 'timezone'>>) {
    const { data } = await http.patch<Workspace>(`/workspaces/${slug}`, payload)
    return data
  },

  async members(slug: string) {
    const { data } = await http.get<Member[]>(`/workspaces/${slug}/members`)
    return data
  },

  async updateMember(slug: string, memberId: number, role: Exclude<WorkspaceRole, 'owner'>) {
    const { data } = await http.patch<Member>(`/workspaces/${slug}/members/${memberId}`, { role })
    return data
  },

  async removeMember(slug: string, memberId: number) {
    await http.delete(`/workspaces/${slug}/members/${memberId}`)
  },

  /** Hands the workspace to another member; the caller stays on as an admin. */
  async transferOwnership(slug: string, payload: { user_id: number; password: string }) {
    const { data } = await http.post<Workspace>(`/workspaces/${slug}/transfer-ownership`, payload)
    return data
  },
}
