import { describe, expect, it } from 'vitest'

import { since } from '@/lib/time'

describe('since', () => {
  const now = new Date('2027-01-01T12:00:00Z').getTime()

  it('says how long ago, the short way', () => {
    expect(since('2027-01-01T12:00:00Z', now)).toBe('1m ago')
    expect(since('2027-01-01T11:20:00Z', now)).toBe('40m ago')
    expect(since('2027-01-01T09:00:00Z', now)).toBe('3h ago')
    expect(since('2026-12-29T12:00:00Z', now)).toBe('3d ago')
  })
})
