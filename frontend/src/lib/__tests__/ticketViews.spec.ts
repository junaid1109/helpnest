import { describe, expect, it } from 'vitest'

import { apiQuery, routeQuery, stateFromRoute } from '@/lib/ticketViews'

describe('ticket inbox views', () => {
  it('opens on "My open" by default', () => {
    const state = stateFromRoute({})

    expect(state).toEqual({ view: 'mine', status: '', priority: '', q: '', page: 1 })
    expect(apiQuery(state)).toMatchObject({ status: 'active', assignee: 'me', page: 1 })
  })

  it('reads a bookmarked URL and ignores values it does not know', () => {
    const state = stateFromRoute({
      view: 'unassigned',
      status: 'pending',
      priority: 'mega',
      q: '  refund ',
      page: '-3',
    })

    expect(state).toEqual({
      view: 'unassigned',
      status: 'pending',
      priority: '',
      q: 'refund',
      page: 1,
    })
  })

  it('falls back to the default view for an unknown one', () => {
    expect(stateFromRoute({ view: 'everything' }).view).toBe('mine')
  })

  it('lets a chosen status replace the view status but keeps the view assignee', () => {
    const query = apiQuery({
      view: 'unassigned',
      status: 'solved',
      priority: 'high',
      q: '',
      page: 2,
    })

    expect(query).toEqual({
      status: 'solved',
      assignee: 'none',
      priority: 'high',
      sort: 'urgency',
      page: 2,
      per_page: 25,
    })
  })

  it('shows every ticket in the "All" view', () => {
    const query = apiQuery({ view: 'all', status: '', priority: '', q: '', page: 1 })

    expect(query.status).toBeUndefined()
    expect(query.assignee).toBeUndefined()
  })

  it('keeps the URL short by leaving out defaults', () => {
    expect(routeQuery({ view: 'mine', status: '', priority: '', q: '', page: 1 })).toEqual({})
    expect(routeQuery({ view: 'all', status: 'open', priority: '', q: '#42', page: 3 })).toEqual({
      view: 'all',
      status: 'open',
      q: '#42',
      page: '3',
    })
  })
})
