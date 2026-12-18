import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { TOKEN_KEY } from '@/lib/http'
import { authService, type LoginPayload, type RegisterPayload } from '@/services/auth'
import type { User, Workspace } from '@/types/api'

export const useAuthStore = defineStore('auth', () => {
  const token = ref<string | null>(localStorage.getItem(TOKEN_KEY))
  const user = ref<User | null>(null)
  const workspaces = ref<Workspace[]>([])
  const loaded = ref(false)

  const isAuthenticated = computed(() => token.value !== null)
  const defaultWorkspace = computed(() => workspaces.value[0] ?? null)

  function setToken(value: string | null) {
    token.value = value

    if (value) {
      localStorage.setItem(TOKEN_KEY, value)
    } else {
      localStorage.removeItem(TOKEN_KEY)
    }
  }

  async function fetchMe() {
    const data = await authService.me()
    user.value = data.user
    workspaces.value = data.workspaces
    loaded.value = true
  }

  async function login(payload: LoginPayload) {
    const data = await authService.login(payload)
    setToken(data.token)
    await fetchMe()
  }

  async function register(payload: RegisterPayload) {
    const data = await authService.register(payload)
    setToken(data.token)
    await fetchMe()
    return data.workspace
  }

  /** Sign in with a token issued elsewhere, for example when signing up from an invitation. */
  async function signInWithToken(value: string) {
    setToken(value)
    await fetchMe()
  }

  async function logout() {
    try {
      if (token.value) {
        await authService.logout()
      }
    } finally {
      reset()
    }
  }

  function reset() {
    setToken(null)
    user.value = null
    workspaces.value = []
    loaded.value = false
  }

  function setUser(value: User) {
    user.value = value
  }

  function upsertWorkspace(workspace: Workspace) {
    const index = workspaces.value.findIndex((item) => item.id === workspace.id)

    if (index === -1) {
      workspaces.value.push(workspace)
    } else {
      workspaces.value[index] = { ...workspaces.value[index], ...workspace }
    }
  }

  return {
    token,
    user,
    workspaces,
    loaded,
    isAuthenticated,
    defaultWorkspace,
    fetchMe,
    login,
    register,
    signInWithToken,
    logout,
    reset,
    setUser,
    upsertWorkspace,
  }
})
