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
  /** New tickets go to available members in turn. */
  auto_assign?: boolean
  /** Days a solved ticket waits before it closes; null means never. */
  auto_close_after_days?: number | null
  /** Customers can email this address to open a ticket. */
  inbound_email?: string
  /** Whether the public form at /portal/{slug} takes new tickets. */
  portal_enabled?: boolean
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
  /** Whether the member takes part in auto-assignment right now. */
  available?: boolean
  joined_at: string
}

export interface ValidationErrors {
  message: string
  errors: Record<string, string[]>
}

export interface Invitation {
  id: number
  email: string
  role: Exclude<WorkspaceRole, 'owner'>
  invited_by?: User
  expires_at: string
  created_at: string
}

export interface InvitationPreview {
  email: string
  role: Exclude<WorkspaceRole, 'owner'>
  workspace: { name: string; slug: string }
  invited_by: string | null
  expires_at: string
  has_account: boolean
}

export type TicketStatus = 'open' | 'pending' | 'on_hold' | 'solved' | 'closed'
export type TicketPriority = 'low' | 'normal' | 'high' | 'urgent'
export type TicketChannel = 'web' | 'email' | 'chat' | 'phone' | 'api'

export interface Customer {
  id: number
  name: string
  email: string
  company: string | null
  phone?: string | null
  timezone?: string | null
  last_contacted_at?: string | null
  created_at?: string
  tickets_count?: number
  open_tickets_count?: number
}

export interface Tag {
  id: number
  name: string
  color: string
  tickets_count?: number
}

export interface Ticket {
  id: number
  number: number
  reference: string
  subject: string
  status: TicketStatus
  next_statuses: TicketStatus[]
  priority: TicketPriority
  channel: TicketChannel
  customer?: Customer | null
  tags?: Tag[]
  assignee?: { id: number; name: string } | null
  created_by?: { id: number; name: string } | null
  first_responded_at: string | null
  sla?: TicketSla
  solved_at: string | null
  closed_at: string | null
  created_at: string
  updated_at: string
}

export interface Paginated<T> {
  data: T[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
    from: number | null
    to: number | null
  }
}

export type MessageType = 'reply' | 'note'

export interface MessageAttachment {
  id: number
  name: string
  size: number
  mime_type: string
}

export interface TicketMessage {
  id: number
  type: MessageType
  body: string
  author: { type: 'agent' | 'customer'; id: number | null; name: string }
  attachments: MessageAttachment[]
  created_at: string
}

export interface CannedReply {
  id: number
  title: string
  shortcut: string | null
  body: string
  times_used: number
  created_by?: { id: number; name: string } | null
  updated_at: string
}

export interface TicketViewer {
  id: number
  name: string
  composing: boolean
  since: string
}

export interface TicketSla {
  first_response_due_at: string | null
  resolution_due_at: string | null
  /** True while the resolution clock is stopped (pending, on hold or solved). */
  paused: boolean
  first_response_breached: boolean
  resolution_breached: boolean
}

export type AppNotificationType = 'ticket.assigned' | 'ticket.customer_replied'

export interface AppNotification {
  id: string
  type: AppNotificationType
  data: {
    workspace: { slug: string; name: string }
    ticket: { number: number; reference: string; subject: string }
    message: string
    actor?: string | null
    customer?: string | null
    excerpt?: string
  }
  read_at: string | null
  created_at: string
}
