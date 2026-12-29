import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { cannedReplyService } from '@/services/cannedReplies'
import { ticketService } from '@/services/tickets'
import { useAuthStore } from '@/stores/auth'
import type { Ticket, TicketMessage } from '@/types/api'
import TicketDetailView from '@/views/tickets/TicketDetailView.vue'

vi.mock('@/services/cannedReplies', () => ({
  cannedReplyService: {
    list: vi.fn<typeof cannedReplyService.list>(async () => []),
    render: vi.fn<typeof cannedReplyService.render>(async () => ''),
  },
}))

vi.mock('@/services/tickets', () => ({
  ticketService: {
    get: vi.fn<typeof ticketService.get>(),
    messages: vi.fn<typeof ticketService.messages>(),
    postMessage: vi.fn<typeof ticketService.postMessage>(),
    setStatus: vi.fn<typeof ticketService.setStatus>(),
    assign: vi.fn<typeof ticketService.assign>(),
    update: vi.fn<typeof ticketService.update>(),
    heartbeat: vi.fn<typeof ticketService.heartbeat>(),
    leave: vi.fn<typeof ticketService.leave>(),
    downloadAttachment: vi.fn<typeof ticketService.downloadAttachment>(),
  },
}))

const ticket: Ticket = {
  id: 1,
  number: 7,
  reference: '#7',
  subject: 'Checkout page is blank',
  status: 'open',
  next_statuses: ['pending', 'on_hold', 'solved'],
  priority: 'high',
  channel: 'email',
  customer: { id: 3, name: 'Usman Tariq', email: 'usman@northwind.test', company: null },
  assignee: null,
  first_responded_at: null,
  solved_at: null,
  closed_at: null,
  created_at: '2026-12-23T08:00:00Z',
  updated_at: '2026-12-23T08:00:00Z',
}

const conversation: TicketMessage[] = [
  {
    id: 1,
    type: 'reply',
    body: 'My checkout is broken.',
    author: { type: 'customer', id: 3, name: 'Usman Tariq' },
    attachments: [{ id: 9, name: 'screenshot.png', size: 2048, mime_type: 'image/png' }],
    created_at: '2026-12-23T08:00:00Z',
  },
  {
    id: 2,
    type: 'note',
    body: 'Looks like the Safari bug.',
    author: { type: 'agent', id: 2, name: 'Hina' },
    attachments: [],
    created_at: '2026-12-23T08:05:00Z',
  },
]

async function mountDetail(path = '/w/acme/tickets/7') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/w/:workspace/tickets', name: 'tickets', component: TicketDetailView },
      { path: '/w/:workspace/tickets/:number', name: 'tickets.show', component: TicketDetailView },
      { path: '/w/:workspace/customers/:id', name: 'customers.show', component: TicketDetailView },
    ],
  })
  await router.push(path)
  await router.isReady()

  const wrapper = mount(TicketDetailView, {
    global: { plugins: [router] },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

// Pages listen for shortcuts on window, so each test must clean up its page.
enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  useAuthStore().setUser({
    id: 2,
    name: 'Hina',
    email: 'hina@example.com',
    email_verified_at: null,
    created_at: '2026-12-01T00:00:00Z',
  })
  vi.mocked(ticketService.get).mockResolvedValue(ticket)
  vi.mocked(ticketService.messages).mockResolvedValue(conversation)
  vi.mocked(ticketService.heartbeat).mockResolvedValue([])
  vi.mocked(ticketService.leave).mockResolvedValue()
})
afterEach(() => {
  vi.clearAllMocks()
  document.body.innerHTML = ''
})

describe('TicketDetailView', () => {
  it('shows the ticket, its customer and the conversation', async () => {
    const wrapper = await mountDetail()

    expect(ticketService.get).toHaveBeenCalledWith('acme', 7)
    expect(wrapper.get('[data-test="subject"]').text()).toBe('#7Checkout page is blank')
    expect(wrapper.get('[data-test="customer"]').text()).toBe('Usman Tariq')
    expect(wrapper.get('[data-test="customer"] a').attributes('href')).toBe('/w/acme/customers/3')
    expect(wrapper.get('[data-test="message-reply"]').text()).toContain('My checkout is broken.')
    expect(wrapper.get('[data-test="message-note"]').text()).toContain('Internal note')
  })

  it('downloads an attachment through the API', async () => {
    vi.mocked(ticketService.downloadAttachment).mockResolvedValue()
    const wrapper = await mountDetail()

    const chip = wrapper.get('[data-test="attachment"]')
    expect(chip.text()).toContain('screenshot.png')
    expect(chip.text()).toContain('2 KB')

    await chip.trigger('click')

    expect(ticketService.downloadAttachment).toHaveBeenCalledWith('acme', 7, {
      id: 9,
      name: 'screenshot.png',
      size: 2048,
      mime_type: 'image/png',
    })
  })

  it('only offers the statuses the ticket can move to', async () => {
    const wrapper = await mountDetail()

    const options = wrapper.findAll('[data-test="status-change"] option').map((o) => o.text())
    expect(options).toEqual(['Open', 'Pending', 'On hold', 'Solved'])
  })

  it('changes the status', async () => {
    vi.mocked(ticketService.setStatus).mockResolvedValue({
      ...ticket,
      status: 'solved',
      next_statuses: ['open', 'closed'],
    })
    const wrapper = await mountDetail()

    await wrapper.get('[data-test="status-change"]').setValue('solved')
    await flushPromises()

    expect(ticketService.setStatus).toHaveBeenCalledWith('acme', 7, 'solved')
    expect(wrapper.text()).toContain('Solved')
  })

  it('shows who else is on the ticket and tells them when you start typing', async () => {
    vi.mocked(ticketService.heartbeat).mockResolvedValue([
      { id: 5, name: 'Bilal', composing: true, since: '2026-12-28T13:00:00Z' },
    ])
    const wrapper = await mountDetail()

    expect(ticketService.heartbeat).toHaveBeenCalledWith('acme', 7, false)
    expect(wrapper.get('[data-test="presence-typing"]').text()).toContain('Bilal is typing a reply')

    await wrapper.get('[data-test="message-body"]').setValue('Working on it')
    await flushPromises()

    expect(ticketService.heartbeat).toHaveBeenLastCalledWith('acme', 7, true)
  })

  it('puts the cursor in the reply box when opened with ?reply=1', async () => {
    const wrapper = await mountDetail('/w/acme/tickets/7?reply=1')

    expect(document.activeElement).toBe(wrapper.get('[data-test="message-body"]').element)
  })

  it('focuses the reply box with r', async () => {
    const wrapper = await mountDetail()

    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'r', cancelable: true }))

    expect(document.activeElement).toBe(wrapper.get('[data-test="message-body"]').element)
  })

  it('changes the priority', async () => {
    vi.mocked(ticketService.update).mockResolvedValue({ ...ticket, priority: 'urgent' })
    const wrapper = await mountDetail()

    await wrapper.get('[data-test="priority-change"]').setValue('urgent')
    await flushPromises()

    expect(ticketService.update).toHaveBeenCalledWith('acme', 7, { priority: 'urgent' })
    expect(wrapper.get('[data-kind="priority"]').text()).toContain('Urgent')
  })

  it('assigns the ticket to the current user', async () => {
    vi.mocked(ticketService.assign).mockResolvedValue({
      ...ticket,
      assignee: { id: 2, name: 'Hina' },
    })
    const wrapper = await mountDetail()

    await wrapper.get('[data-test="toggle-mine"]').trigger('click')
    await flushPromises()

    expect(ticketService.assign).toHaveBeenCalledWith('acme', 7, 'me')
    expect(wrapper.get('[data-test="assignee"]').text()).toBe('Hina')
    expect(wrapper.get('[data-test="toggle-mine"]').text()).toBe('Unassign me')
  })

  it('adds a sent reply to the conversation', async () => {
    vi.mocked(ticketService.postMessage).mockResolvedValue({
      id: 3,
      type: 'reply',
      body: 'Fixed, please try again.',
      author: { type: 'agent', id: 2, name: 'Hina' },
      attachments: [],
      created_at: '2026-12-23T09:00:00Z',
    })
    const wrapper = await mountDetail()

    await wrapper.get('[data-test="message-body"]').setValue('Fixed, please try again.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findAll('[data-test="message-reply"]')).toHaveLength(2)
    expect(ticketService.get).toHaveBeenCalledTimes(2)
  })

  it('adds an internal note without reloading the ticket', async () => {
    vi.mocked(ticketService.postMessage).mockResolvedValue({
      id: 4,
      type: 'note',
      body: 'Called the customer.',
      author: { type: 'agent', id: 2, name: 'Hina' },
      attachments: [],
      created_at: '2026-12-23T09:10:00Z',
    })
    const wrapper = await mountDetail()

    await wrapper.get('[data-test="tab-note"]').trigger('click')
    await wrapper.get('[data-test="message-body"]').setValue('Called the customer.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findAll('[data-test="message-note"]')).toHaveLength(2)
    expect(ticketService.get).toHaveBeenCalledTimes(1)
  })

  it('locks replies but keeps notes on a closed ticket', async () => {
    vi.mocked(ticketService.get).mockResolvedValue({
      ...ticket,
      status: 'closed',
      next_statuses: [],
    })

    const wrapper = await mountDetail()

    expect(wrapper.get('[data-test="composer"]').attributes('data-mode')).toBe('note')
    expect(wrapper.get('[data-test="status-change"]').attributes('disabled')).toBeDefined()
  })

  it('shows an error when the ticket cannot be loaded', async () => {
    vi.mocked(ticketService.get).mockRejectedValue(new Error('Resource not found.'))

    const wrapper = await mountDetail()

    expect(wrapper.get('[data-test="load-error"]').text()).toContain('Back to tickets')
  })
})
