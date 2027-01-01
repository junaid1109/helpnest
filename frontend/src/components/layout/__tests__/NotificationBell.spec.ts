import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import NotificationBell from '@/components/layout/NotificationBell.vue'
import { notificationService } from '@/services/notifications'
import { POLL_MS } from '@/stores/notifications'
import type { AppNotification } from '@/types/api'

vi.mock('@/services/notifications', () => ({
  notificationService: {
    list: vi.fn<typeof notificationService.list>(),
    unreadCount: vi.fn<typeof notificationService.unreadCount>(),
    read: vi.fn<typeof notificationService.read>(),
    readAll: vi.fn<typeof notificationService.readAll>(),
  },
}))

function notification(overrides: Partial<AppNotification> = {}): AppNotification {
  return {
    id: 'a1',
    type: 'ticket.customer_replied',
    data: {
      workspace: { slug: 'acme', name: 'Acme Support' },
      ticket: { number: 7, reference: '#7', subject: 'Checkout page is blank' },
      message: 'Usman Tariq replied on #7',
      excerpt: 'Still broken after the update.',
    },
    read_at: null,
    created_at: new Date().toISOString(),
    ...overrides,
  }
}

async function mountBell() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      {
        path: '/w/:workspace/tickets/:number',
        name: 'tickets.show',
        component: { template: '<div />' },
      },
    ],
  })
  await router.push('/')
  const wrapper = mount(NotificationBell, {
    global: { plugins: [router] },
    attachTo: document.body,
  })
  await flushPromises()
  return { wrapper, router }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(notificationService.unreadCount).mockResolvedValue(3)
  vi.mocked(notificationService.read).mockImplementation(async (id) => notification({ id }))
  vi.mocked(notificationService.readAll).mockResolvedValue()
  vi.mocked(notificationService.list).mockResolvedValue({
    data: [
      notification(),
      notification({
        id: 'a2',
        type: 'ticket.assigned',
        data: {
          workspace: { slug: 'globex', name: 'Globex' },
          ticket: { number: 2, reference: '#2', subject: 'Invoice missing' },
          message: 'Sara Ahmed assigned #2 to you',
        },
        read_at: '2026-12-31T10:00:00Z',
      }),
    ],
    meta: { current_page: 1, last_page: 1, per_page: 15, total: 2, unread_count: 3 },
  })
})
afterEach(() => {
  vi.clearAllMocks()
  vi.useRealTimers()
})

describe('NotificationBell', () => {
  it('shows how many notifications are unread', async () => {
    const { wrapper } = await mountBell()

    expect(wrapper.get('[data-test="unread-badge"]').text()).toBe('3')
    expect(wrapper.get('[data-test="bell"]').attributes('aria-label')).toBe(
      'Notifications, 3 unread',
    )
  })

  it('caps the badge and hides it when nothing is unread', async () => {
    vi.mocked(notificationService.unreadCount).mockResolvedValueOnce(12)
    const { wrapper } = await mountBell()
    expect(wrapper.get('[data-test="unread-badge"]').text()).toBe('9+')

    vi.mocked(notificationService.unreadCount).mockResolvedValueOnce(0)
    const second = await mountBell()
    expect(second.wrapper.find('[data-test="unread-badge"]').exists()).toBe(false)
  })

  it('checks again every minute', async () => {
    vi.useFakeTimers()
    await mountBell()
    expect(notificationService.unreadCount).toHaveBeenCalledTimes(1)

    vi.advanceTimersByTime(POLL_MS)

    expect(notificationService.unreadCount).toHaveBeenCalledTimes(2)
  })

  it('lists recent notifications when opened', async () => {
    const { wrapper } = await mountBell()

    await wrapper.get('[data-test="bell"]').trigger('click')
    await flushPromises()

    const rows = wrapper.findAll('[data-test="notification"]')
    expect(rows).toHaveLength(2)
    expect(rows[0]!.text()).toContain('Usman Tariq replied on #7')
    expect(rows[0]!.text()).toContain('Still broken after the update.')
    expect(rows[1]!.text()).toContain('Globex')
    expect(rows[0]!.find('[data-unread="true"]').exists()).toBe(true)
    expect(rows[1]!.find('[data-unread="true"]').exists()).toBe(false)
  })

  it('opens the ticket and marks the notification read', async () => {
    const { wrapper, router } = await mountBell()
    await wrapper.get('[data-test="bell"]').trigger('click')
    await flushPromises()

    await wrapper.findAll('[data-test="notification"]')[0]!.trigger('click')
    await flushPromises()

    expect(notificationService.read).toHaveBeenCalledWith('a1')
    expect(router.currentRoute.value.fullPath).toBe('/w/acme/tickets/7')
    expect(wrapper.get('[data-test="unread-badge"]').text()).toBe('2')
    expect(wrapper.find('[data-test="panel"]').exists()).toBe(false)
  })

  it('marks everything read at once', async () => {
    const { wrapper } = await mountBell()
    await wrapper.get('[data-test="bell"]').trigger('click')
    await flushPromises()

    await wrapper.get('[data-test="read-all"]').trigger('click')
    await flushPromises()

    expect(notificationService.readAll).toHaveBeenCalled()
    expect(wrapper.find('[data-test="unread-badge"]').exists()).toBe(false)
    expect(wrapper.find('[data-unread="true"]').exists()).toBe(false)
  })

  it('says when there is nothing to show and closes on a click outside', async () => {
    vi.mocked(notificationService.list).mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 15, total: 0, unread_count: 0 },
    })
    const { wrapper } = await mountBell()
    await wrapper.get('[data-test="bell"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-test="empty"]').text()).toBe("You're all caught up.")

    document.body.click()
    await flushPromises()
    expect(wrapper.find('[data-test="panel"]').exists()).toBe(false)
  })
})
