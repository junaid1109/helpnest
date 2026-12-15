import { http } from '@/lib/http'
import type { User, Workspace } from '@/types/api'

export interface RegisterPayload {
  name: string
  email: string
  password: string
  password_confirmation: string
  workspace_name: string
}

export interface LoginPayload {
  email: string
  password: string
}

export const authService = {
  async register(payload: RegisterPayload) {
    const { data } = await http.post<{ user: User; workspace: Workspace; token: string }>(
      '/auth/register',
      { ...payload, device_name: 'web' },
    )
    return data
  },

  async login(payload: LoginPayload) {
    const { data } = await http.post<{ user: User; token: string }>('/auth/login', {
      ...payload,
      device_name: 'web',
    })
    return data
  },

  async me() {
    const { data } = await http.get<{ user: User; workspaces: Workspace[] }>('/auth/me')
    return data
  },

  async logout() {
    await http.post('/auth/logout')
  },
}
