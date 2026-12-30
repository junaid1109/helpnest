import { describe, expect, it } from 'vitest'

import { DUE_SOON_MS, shortDuration, slaClock, slaLabel } from '@/lib/sla'
import type { Ticket, TicketSla } from '@/types/api'

const now = new Date('2026-12-30T12:00:00Z')

function ticket(sla: Partial<TicketSla>, extra: Partial<Ticket> = {}) {
  return {
    status: 'open' as const,
    first_responded_at: null,
    sla: {
      first_response_due_at: '2026-12-30T15:00:00Z',
      resolution_due_at: '2026-12-31T12:00:00Z',
      paused: false,
      first_response_breached: false,
      resolution_breached: false,
      ...sla,
    },
    ...extra,
  }
}

describe('slaClock', () => {
  it('follows the first reply until somebody answers', () => {
    const clock = slaClock(ticket({}), now)!

    expect(clock.target).toBe('first_response')
    expect(clock.tone).toBe('on_track')
    expect(clock.remaining).toBe(3 * 3600_000)
  })

  it('moves on to the resolution once the first reply has gone out', () => {
    const clock = slaClock(ticket({}, { first_responded_at: '2026-12-30T11:00:00Z' }), now)!

    expect(clock.target).toBe('resolution')
    expect(clock.due.toISOString()).toBe('2026-12-31T12:00:00.000Z')
  })

  it('warns in the last hour and turns red once overdue', () => {
    const soon = new Date(new Date('2026-12-30T15:00:00Z').getTime() - DUE_SOON_MS)
    expect(slaClock(ticket({}), soon)!.tone).toBe('due_soon')
    expect(slaClock(ticket({}), new Date('2026-12-30T15:00:00Z'))!.tone).toBe('breached')
    expect(slaClock(ticket({ first_response_breached: true }), now)!.tone).toBe('breached')
  })

  it('shows a stopped resolution clock as paused, but never a missed one', () => {
    const replied = { status: 'pending' as const, first_responded_at: '2026-12-30T11:00:00Z' }

    expect(slaClock(ticket({ paused: true }, replied), now)!.tone).toBe('paused')
    expect(slaClock(ticket({ paused: true, resolution_breached: true }, replied), now)!.tone).toBe(
      'breached',
    )
    // The first reply clock never stops.
    expect(slaClock(ticket({ paused: true }, { status: 'pending' }), now)!.tone).toBe('on_track')
  })

  it('has nothing to show for finished tickets or tickets without targets', () => {
    expect(slaClock(ticket({}, { status: 'solved' }), now)).toBeNull()
    expect(slaClock(ticket({}, { status: 'closed' }), now)).toBeNull()
    expect(slaClock({ status: 'open', first_responded_at: null }, now)).toBeNull()
    expect(
      slaClock(ticket({ first_response_due_at: null, resolution_due_at: null }), now),
    ).toBeNull()
  })
})

describe('labels', () => {
  it('writes spans the short way', () => {
    expect(shortDuration(30_000)).toBe('<1m')
    expect(shortDuration(45 * 60_000)).toBe('45m')
    expect(shortDuration(3 * 3600_000 + 20 * 60_000)).toBe('3h 20m')
    expect(shortDuration(2 * 3600_000)).toBe('2h')
    expect(shortDuration(-(2 * 86_400_000 + 4 * 3600_000))).toBe('2d 4h')
  })

  it('says what is due and when', () => {
    expect(slaLabel(slaClock(ticket({}), now)!)).toBe('Reply in 3h')
    expect(slaLabel(slaClock(ticket({}), new Date('2026-12-30T17:30:00Z'))!)).toBe(
      'Reply overdue 2h 30m',
    )
    const replied = { status: 'pending' as const, first_responded_at: '2026-12-30T11:00:00Z' }
    expect(slaLabel(slaClock(ticket({ paused: true }, replied), now)!)).toBe('SLA paused')
    expect(slaLabel(slaClock(ticket({}, { first_responded_at: 'x' }), now)!)).toBe('Resolve in 1d')
  })
})
