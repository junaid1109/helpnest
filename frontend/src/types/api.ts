export type WorkspaceRole = 'owner' | 'admin' | 'agent'

export interface User {
  id: number
  name: string
  email: string
  email_verified_at: string | null
  created_at: string
}

export interface Workspace {
  id: number
  name: string
  slug: string
  plan: string
  timezone: string
  settings: Record<string, unknown>
  role?: WorkspaceRole
  members_count?: number
  owner?: User
  created_at: string
}

export interface Member {
  id: number
  name: string
  email: string
  role: WorkspaceRole
  joined_at: string
}

export interface ValidationErrors {
  message: string
  errors: Record<string, string[]>
}
