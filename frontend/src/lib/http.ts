import axios, { AxiosError } from 'axios'

import type { ValidationErrors } from '@/types/api'

export const TOKEN_KEY = 'helpnest.token'

export const http = axios.create({
  baseURL: import.meta.env.VITE_API_URL ?? '/api/v1',
  headers: { Accept: 'application/json' },
})

http.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_KEY)

  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }

  return config
})

let unauthorizedHandler: (() => void) | null = null

export function onUnauthorized(handler: () => void): void {
  unauthorizedHandler = handler
}

http.interceptors.response.use(
  (response) => response,
  (error: AxiosError) => {
    if (error.response?.status === 401) {
      unauthorizedHandler?.()
    }

    return Promise.reject(error)
  },
)

/**
 * Flatten a Laravel 422 response into `{ field: firstMessage }`.
 */
export function validationErrors(error: unknown): Record<string, string> {
  if (!axios.isAxiosError(error) || error.response?.status !== 422) {
    return {}
  }

  const data = error.response.data as ValidationErrors

  return Object.fromEntries(
    Object.entries(data.errors ?? {}).map(([field, messages]) => [field, messages[0] ?? '']),
  )
}

export function errorMessage(error: unknown, fallback = 'Something went wrong. Please try again.') {
  if (axios.isAxiosError(error)) {
    return (error.response?.data as { message?: string } | undefined)?.message ?? fallback
  }

  return fallback
}
