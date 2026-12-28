import type { LocationQuery } from 'vue-router'

import type { TicketQuery } from '@/services/tickets'
import type { TicketPriority, TicketStatus } from '@/types/api'

export type SavedViewId = 'mine' | 'unassigned' | 'open' | 'all'

export interface SavedView {
  id: SavedViewId
  label: string
  query: Pick<TicketQuery, 'status' | 'assignee'>
}

/** The inbox tabs. Each one is a fixed filter the user can narrow further. */
export const savedViews: SavedView[] = [
  { id: 'mine', label: 'My open', query: { status: 'active', assignee: 'me' } },
  { id: 'unassigned', label: 'Unassigned', query: { status: 'active', assignee: 'none' } },
  { id: 'open', label: 'All open', query: { status: 'active' } },
  { id: 'all', label: 'All', query: {} },
]

export const statusLabels: Record<TicketStatus, string> = {
  open: 'Open',
  pending: 'Pending',
  on_hold: 'On hold',
  solved: 'Solved',
  closed: 'Closed',
}

export const priorityLabels: Record<TicketPriority, string> = {
  low: 'Low',
  normal: 'Normal',
  high: 'High',
  urgent: 'Urgent',
}

export type InboxSort = NonNullable<TicketQuery['sort']>

export const sortLabels: Record<InboxSort, string> = {
  urgency: 'Most urgent first',
  newest: 'Newest first',
  oldest: 'Oldest first',
  updated: 'Recently updated',
}

/** Higher means more pressing; matches the weights the API sorts by. */
export const priorityWeight: Record<TicketPriority, number> = {
  low: 1,
  normal: 2,
  high: 3,
  urgent: 4,
}

/** What the inbox shows, as kept in the URL so a view can be bookmarked or shared. */
export interface InboxState {
  view: SavedViewId
  status: TicketStatus | ''
  priority: TicketPriority | ''
  tag: string
  q: string
  sort: InboxSort
  page: number
}

function first(value: LocationQuery[string] | undefined): string {
  const item = Array.isArray(value) ? value[0] : value
  return typeof item === 'string' ? item : ''
}

function oneOf<T extends string>(value: string, allowed: readonly T[], fallback: T): T {
  return (allowed as readonly string[]).includes(value) ? (value as T) : fallback
}

export function stateFromRoute(query: LocationQuery): InboxState {
  const page = Number.parseInt(first(query.page), 10)

  return {
    view: oneOf(
      first(query.view),
      savedViews.map((view) => view.id),
      'mine',
    ),
    status: oneOf(first(query.status), [...Object.keys(statusLabels), ''] as const, '') as
      TicketStatus | '',
    priority: oneOf(first(query.priority), [...Object.keys(priorityLabels), ''] as const, '') as
      TicketPriority | '',
    tag: first(query.tag).trim().toLowerCase().slice(0, 40),
    q: first(query.q).trim(),
    sort: oneOf(first(query.sort), Object.keys(sortLabels) as InboxSort[], 'urgency'),
    page: Number.isFinite(page) && page > 0 ? page : 1,
  }
}

/** The URL query for a state, leaving out anything at its default. */
export function routeQuery(state: InboxState): Record<string, string> {
  const query: Record<string, string> = {}

  if (state.view !== 'mine') query.view = state.view
  if (state.status) query.status = state.status
  if (state.priority) query.priority = state.priority
  if (state.tag) query.tag = state.tag
  if (state.q) query.q = state.q
  if (state.sort !== 'urgency') query.sort = state.sort
  if (state.page > 1) query.page = String(state.page)

  return query
}

/** The API query for a state. A status picked by hand replaces the view's own status filter. */
export function apiQuery(state: InboxState): TicketQuery {
  const view = savedViews.find((item) => item.id === state.view) ?? savedViews[0]!

  return {
    ...view.query,
    ...(state.status ? { status: state.status } : {}),
    ...(state.priority ? { priority: state.priority } : {}),
    ...(state.tag ? { tag: state.tag } : {}),
    ...(state.q ? { q: state.q } : {}),
    sort: state.sort,
    page: state.page,
    per_page: 25,
  }
}
