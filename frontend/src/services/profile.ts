import { http } from '@/lib/http'
import type { User } from '@/types/api'

export interface ProfilePayload {
  name: string
  email: string
  current_password?: string
}

export interface PasswordPayload {
  current_password: string
  password: string
  password_confirmation: string
}

export const profileService = {
  async update(payload: ProfilePayload) {
    const { data } = await http.patch<User>('/profile', payload)
    return data
  },

  /** Changes the password and signs out every other device. */
  async changePassword(payload: PasswordPayload) {
    const { data } = await http.put<{ message: string; other_sessions_revoked: number }>(
      '/profile/password',
      payload,
    )
    return data
  },
}
