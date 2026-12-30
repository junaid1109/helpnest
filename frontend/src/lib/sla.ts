import type { Ticket } from '@/types/api'

/** How close to a due date a ticket starts to show as due soon. */
export const DUE_SOON_MS = 60 * 60 * 1000

export type SlaTarget = 'first_response' | 'resolution'
export type SlaTone = 'on_track' | 'due_soon' | 'breached' | 'paused'

export interface SlaClock {
  target: SlaTarget
  tone: SlaTone
  due: Date
  /** Milliseconds until the due date; negative once it has passed. */
  remaining: number
}

type SlaTicket = Pick<Ticket, 'status' | 'first_responded_at' | 'sla'>

/**
 * The SLA clock that matters most for a ticket right now: the first reply while nobody has
 * answered yet, then the resolution. Solved and closed tickets have nothing left to chase.
 */
export function slaClock(ticket: SlaTicket, now: Date = new Date()): SlaClock | null {
  const sla = ticket.sla
  if (!sla || ticket.status === 'solved' || ticket.status === 'closed') return null

  const waitingForReply = ticket.first_responded_at === null && sla.first_response_due_at !== null
  const target: SlaTarget = waitingForReply ? 'first_response' : 'resolution'
  const dueAt = waitingForReply ? sla.first_response_due_at : sla.resolution_due_at
  if (dueAt === null) return null

  const due = new Date(dueAt)
  const remaining = due.getTime() - now.getTime()
  const breached =
    target === 'first_response' ? sla.first_response_breached : sla.resolution_breached

  let tone: SlaTone
  if (breached || remaining <= 0) tone = 'breached'
  else if (target === 'resolution' && sla.paused) tone = 'paused'
  else if (remaining <= DUE_SOON_MS) tone = 'due_soon'
  else tone = 'on_track'

  return { target, tone, due, remaining }
}

/** A short span such as "45m", "3h 20m" or "2d 4h". Under a minute reads as "<1m". */
export function shortDuration(ms: number): string {
  const minutes = Math.floor(Math.abs(ms) / 60_000)
  if (minutes < 1) return '<1m'
  const days = Math.floor(minutes / 1440)
  const hours = Math.floor((minutes % 1440) / 60)
  const mins = minutes % 60
  if (days > 0) return hours > 0 ? `${days}d ${hours}h` : `${days}d`
  if (hours > 0) return mins > 0 ? `${hours}h ${mins}m` : `${hours}h`
  return `${mins}m`
}

/** What the badge says, for example "Reply in 45m", "Resolve overdue 2h" or "Paused". */
export function slaLabel(clock: SlaClock): string {
  if (clock.tone === 'paused') return 'SLA paused'
  const verb = clock.target === 'first_response' ? 'Reply' : 'Resolve'
  const span = shortDuration(clock.remaining)
  return clock.remaining <= 0 ? `${verb} overdue ${span}` : `${verb} in ${span}`
}
