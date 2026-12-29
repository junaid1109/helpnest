import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { tagService } from '@/services/tags'
import { ticketService } from '@/services/tickets'
import type { Paginated, Ticket } from '@/types/api'
import TicketsInboxView from '@/views/tickets/TicketsInboxView.vue'

vi.mock('@/services/tags', () => ({
  tagService: { list: vi.fn<typeof tagService.list>() },
}))

vi.mock('@/services/tickets', () => ({
  ticketService: {
    list: vi.fn<typeof ticketService.list>(),
    bulk: vi.fn<typeof ticketService.bulk>(),
  },
}))

function ticket(overrides: Partial<Ticket> = {}): Ticket {
  return {
    id: 1,
    number: 1,
    reference: '#1',
    subject: 'Checkout page is blank',
    status: 'open',
    next_statuses: ['pending', 'on_hold', 'solved'],
    priority: 'urgent',
    channel: 'email',
    customer: { id: 3, name: 'Usman Tariq', email: 'usman@northwind.test', company: null },
    tags: [{ id: 1, name: 'vip', color: 'purple' }],
    assignee: null,
    first_responded_at: null,
    solved_at: null,
    closed_at: null,
    created_at: new Date().toISOString(),
    updated_at: new Date().toISOString(),
    ...overrides,
  }
}

function page(data: Ticket[], meta: Partial<Paginated<Ticket>['meta']> = {}): Paginated<Ticket> {
  return {
    data,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 25,
      total: data.length,
      from: data.length ? 1 : null,
      to: data.length || null,
      ...meta,
    },
  }
}

async function mountAt(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/w/:workspace/tickets', name: 'tickets', component: TicketsInboxView },
      { path: '/w/:workspace/tickets/:number', name: 'tickets.show', component: TicketsInboxView },
    ],
  })
  await router.push(path)
  await router.isReady()

  const wrapper = mount(TicketsInboxView, {
    global: { plugins: [router] },
    attachTo: document.body,
  })
  await flushPromises()

  return { wrapper, router }
}

// Pages listen for shortcuts on window, so each test must clean up its page.
enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(tagService.list).mockResolvedValue([
    { id: 1, name: 'vip', color: 'purple' },
    { id: 2, name: 'billing', color: 'amber' },
  ])
})
afterEach(() => {
  vi.clearAllMocks()
  document.body.innerHTML = ''
})

function press(key: string) {
  window.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }))
}

describe('TicketsInboxView', () => {
  it('loads "My open" first and lists the tickets', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(page([ticket()]))

    const { wrapper } = await mountAt('/w/acme/tickets')

    expect(ticketService.list).toHaveBeenCalledWith(
      'acme',
      expect.objectContaining({ status: 'active', assignee: 'me', page: 1 }),
    )
    const row = wrapper.get('[data-test="ticket-row"]').text()
    expect(row).toContain('#1')
    expect(row).toContain('Checkout page is blank')
    expect(row).toContain('Usman Tariq')
    expect(row).toContain('Urgent')
    expect(row).toContain('Unassigned')
    expect(wrapper.get('[data-test="ticket-row"] a').attributes('href')).toBe('/w/acme/tickets/1')
    expect(wrapper.get('[data-test="tag"]').text()).toBe('vip')
  })

  it('switches saved view through the URL', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(page([]))
    const { wrapper, router } = await mountAt('/w/acme/tickets')

    await wrapper.get('[data-test="view-unassigned"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ view: 'unassigned' })
    expect(ticketService.list).toHaveBeenLastCalledWith(
      'acme',
      expect.objectContaining({ assignee: 'none', status: 'active' }),
    )
    expect(wrapper.get('[data-test="view-unassigned"]').attributes('aria-current')).toBe('page')
  })

  it('applies filters and search and goes back to the first page', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(page([]))
    const { wrapper, router } = await mountAt('/w/acme/tickets?view=all&page=3')

    await wrapper.get('[data-test="priority-filter"]').setValue('high')
    await flushPromises()
    await wrapper.get('[data-test="search"]').setValue('refund')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ view: 'all', priority: 'high', q: 'refund' })
    expect(ticketService.list).toHaveBeenLastCalledWith(
      'acme',
      expect.objectContaining({ priority: 'high', q: 'refund', page: 1 }),
    )
  })

  it('pages through results', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(
      page([ticket()], { current_page: 1, last_page: 2, total: 30, from: 1, to: 25 }),
    )
    const { wrapper, router } = await mountAt('/w/acme/tickets')

    expect(wrapper.get('[data-test="range"]').text()).toBe('1–25 of 30')
    expect(wrapper.get('[data-test="prev"]').attributes('disabled')).toBeDefined()

    await wrapper.get('[data-test="next"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ page: '2' })
  })

  it('says so when nothing matches', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(page([]))

    const { wrapper } = await mountAt('/w/acme/tickets')

    expect(wrapper.get('[data-test="empty"]').text()).toBe('No tickets match this view.')
  })

  it('selects tickets and runs a bulk action, then reports skipped ones', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(
      page([ticket(), ticket({ id: 2, number: 2, reference: '#2', status: 'closed' })]),
    )
    vi.mocked(ticketService.bulk).mockResolvedValue({
      updated: [1],
      skipped: [{ number: 2, reason: 'Closed tickets cannot change status.' }],
    })
    const { wrapper } = await mountAt('/w/acme/tickets?view=all')

    expect(wrapper.find('[data-test="bulk-bar"]').exists()).toBe(false)

    await wrapper.get('[data-test="select-all"]').setValue(true)
    expect(wrapper.get('[data-test="bulk-count"]').text()).toBe('2 selected')

    await wrapper.get('[data-test="bulk-status"]').setValue('pending')
    await flushPromises()

    expect(ticketService.bulk).toHaveBeenCalledWith('acme', [1, 2], {
      action: 'status',
      status: 'pending',
    })
    expect(wrapper.get('[data-test="notice"]').text()).toBe(
      '1 updated, 1 skipped (#2: Closed tickets cannot change status.)',
    )
    expect(wrapper.find('[data-test="bulk-bar"]').exists()).toBe(false)
    expect(ticketService.list).toHaveBeenCalledTimes(2)
  })

  it('filters by tag from the list of workspace tags', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(page([]))
    const { wrapper, router } = await mountAt('/w/acme/tickets?view=all')

    const options = wrapper.findAll('[data-test="tag-filter"] option').map((o) => o.text())
    expect(options).toEqual(['Any tag', 'vip', 'billing'])

    await wrapper.get('[data-test="tag-filter"]').setValue('billing')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ view: 'all', tag: 'billing' })
    expect(ticketService.list).toHaveBeenLastCalledWith(
      'acme',
      expect.objectContaining({ tag: 'billing', page: 1 }),
    )
  })

  it('changes the sort order through the URL', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(page([]))
    const { wrapper, router } = await mountAt('/w/acme/tickets?view=all')

    await wrapper.get('[data-test="sort"]').setValue('newest')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ view: 'all', sort: 'newest' })
    expect(ticketService.list).toHaveBeenLastCalledWith(
      'acme',
      expect.objectContaining({ sort: 'newest' }),
    )
  })

  it('moves through tickets with j and k and opens one with Enter', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(
      page([
        ticket(),
        ticket({ id: 2, number: 2, reference: '#2' }),
        ticket({ id: 3, number: 3, reference: '#3' }),
      ]),
    )
    const { wrapper, router } = await mountAt('/w/acme/tickets')
    const current = () =>
      wrapper.findAll('[data-test="ticket-row"]').findIndex((row) => row.attributes('aria-current'))

    expect(current()).toBe(0)
    press('j')
    press('j')
    press('j')
    await flushPromises()
    expect(current()).toBe(2)

    press('k')
    await flushPromises()
    expect(current()).toBe(1)

    press('Enter')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/w/acme/tickets/2')
  })

  it('opens the highlighted ticket ready to reply with r', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(page([ticket()]))
    const { router } = await mountAt('/w/acme/tickets')

    press('r')
    await flushPromises()

    expect(router.currentRoute.value.fullPath).toBe('/w/acme/tickets/1?reply=1')
  })

  it('selects with x, focuses search with / and shows help with ?', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(page([ticket()]))
    const { wrapper } = await mountAt('/w/acme/tickets')

    press('x')
    await flushPromises()
    expect(wrapper.get('[data-test="bulk-count"]').text()).toBe('1 selected')

    press('/')
    expect(document.activeElement).toBe(wrapper.get('[data-test="search"]').element)
    ;(document.activeElement as HTMLElement).blur()

    press('?')
    await flushPromises()
    expect(wrapper.find('[data-test="shortcut-help"]').exists()).toBe(true)
    press('Escape')
    await flushPromises()
    expect(wrapper.find('[data-test="shortcut-help"]').exists()).toBe(false)
  })
})
