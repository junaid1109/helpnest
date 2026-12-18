import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { TOKEN_KEY } from '@/lib/http'
import { authService } from '@/services/auth'
import { useAuthStore } from '@/stores/auth'
import type { User, Workspace } from '@/types/api'

vi.mock('@/services/auth', () => ({
  authService: {
    login: vi.fn<typeof authService.login>(),
    register: vi.fn<typeof authService.register>(),
    me: vi.fn<typeof authService.me>(),
    logout: vi.fn<typeof authService.logout>(),
  },
}))

const user: User = {
  id: 1,
  name: 'Ayesha',
  email: 'ayesha@example.com',
  email_verified_at: null,
  created_at: '2026-01-01T00:00:00Z',
}

const workspace: Workspace = {
  id: 7,
  name: 'Acme Support',
  slug: 'acme-support',
  plan: 'free',
  timezone: 'UTC',
  settings: {},
  role: 'owner',
  created_at: '2026-01-01T00:00:00Z',
}

describe('auth store', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.mocked(authService.me).mockResolvedValue({ user, workspaces: [workspace] })
  })

  it('stores the token and loads the profile after login', async () => {
    vi.mocked(authService.login).mockResolvedValue({ user, token: 'abc' })
    const store = useAuthStore()

    await store.login({ email: user.email, password: 'secret' })

    expect(store.isAuthenticated).toBe(true)
    expect(localStorage.getItem(TOKEN_KEY)).toBe('abc')
    expect(store.user?.email).toBe(user.email)
    expect(store.defaultWorkspace?.slug).toBe('acme-support')
  })

  it('signs in with a token issued by an invitation sign-up', async () => {
    const store = useAuthStore()

    await store.signInWithToken('from-invite')

    expect(localStorage.getItem(TOKEN_KEY)).toBe('from-invite')
    expect(authService.me).toHaveBeenCalled()
    expect(store.user?.email).toBe(user.email)
  })

  it('clears everything on logout even if the request fails', async () => {
    vi.mocked(authService.logout).mockRejectedValue(new Error('network'))
    localStorage.setItem(TOKEN_KEY, 'abc')
    const store = useAuthStore()

    await expect(store.logout()).rejects.toThrow('network')

    expect(store.isAuthenticated).toBe(false)
    expect(localStorage.getItem(TOKEN_KEY)).toBeNull()
  })

  it('updates an existing workspace in place', () => {
    const store = useAuthStore()
    store.workspaces = [workspace]

    store.upsertWorkspace({ ...workspace, name: 'Renamed' })

    expect(store.workspaces).toHaveLength(1)
    expect(store.workspaces[0]?.name).toBe('Renamed')
  })
})
