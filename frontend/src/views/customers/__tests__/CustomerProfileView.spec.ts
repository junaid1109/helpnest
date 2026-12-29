import { AxiosError, AxiosHeaders } from 'axios'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { customerService } from '@/services/customers'
import { ticketService } from '@/services/tickets'
import type { Customer, Paginated, Ticket } from '@/types/api'
import CustomerProfileView from '@/views/customers/CustomerProfileView.vue'

vi.mock('@/services/customers', () => ({
  customerService: {
    get: vi.fn<typeof customerService.get>(),
    update: vi.fn<typeof customerService.update>(),
  },
}))
vi.mock('@/services/tickets', () => ({
  ticketService: { list: vi.fn<typeof ticketService.list>() },
}))

const usman: Customer = {
  id: 3,
  name: 'Usman Tariq',
  email: 'usman@northwind.test',
  company: 'Northwind',
  phone: null,
  timezone: 'Asia/Karachi',
  last_contacted_at: '2026-12-28T10:00:00Z',
  tickets_count: 12,
  open_tickets_count: 2,
}

function history(data: Partial<Ticket>[], lastPage = 1): Paginated<Ticket> {
  return {
    data: data.map((ticket, index) => ({
      id: index + 1,
      number: index + 1,
      reference: `#${index + 1}`,
      subject: 'Checkout page is blank',
      status: 'open',
      next_statuses: [],
      priority: 'normal',
      channel: 'email',
      first_responded_at: null,
      solved_at: null,
      closed_at: null,
      created_at: '2026-12-20T10:00:00Z',
      updated_at: '2026-12-20T10:00:00Z',
      ...ticket,
    })),
    meta: {
      current_page: 1,
      last_page: lastPage,
      per_page: 10,
      total: data.length,
      from: 1,
      to: data.length,
    },
  }
}

async function mountProfile() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/w/:workspace/customers/:id',
        name: 'customers.show',
        component: CustomerProfileView,
      },
      {
        path: '/w/:workspace/tickets/:number',
        name: 'tickets.show',
        component: CustomerProfileView,
      },
      { path: '/w/:workspace/tickets', name: 'tickets', component: CustomerProfileView },
    ],
  })
  await router.push('/w/acme/customers/3')
  const wrapper = mount(CustomerProfileView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(customerService.get).mockResolvedValue({ ...usman })
  vi.mocked(ticketService.list).mockResolvedValue(
    history(
      [{ subject: 'Refund please', status: 'solved' }, { subject: 'Checkout page is blank' }],
      2,
    ),
  )
})
afterEach(() => vi.clearAllMocks())

describe('CustomerProfileView', () => {
  it('shows the customer, their counts and their newest tickets first', async () => {
    const wrapper = await mountProfile()

    expect(customerService.get).toHaveBeenCalledWith('acme', 3)
    expect(ticketService.list).toHaveBeenCalledWith('acme', {
      customer: 3,
      sort: 'newest',
      page: 1,
      per_page: 10,
    })
    expect(wrapper.get('[data-test="name"]').text()).toBe('Usman Tariq')
    expect(wrapper.get('[data-test="tickets-count"]').text()).toBe('12')
    expect(wrapper.get('[data-test="open-count"]').text()).toBe('2')
    expect(wrapper.get('[data-test="local-time"]').text()).toContain('Asia/Karachi')

    const rows = wrapper.findAll('[data-test="history-row"]')
    expect(rows).toHaveLength(2)
    expect(rows[0]!.text()).toContain('Refund please')
    expect(rows[0]!.get('a').attributes('href')).toBe('/w/acme/tickets/1')
  })

  it('pages through older tickets', async () => {
    const wrapper = await mountProfile()

    await wrapper.get('[data-test="older"]').trigger('click')
    await flushPromises()

    expect(ticketService.list).toHaveBeenLastCalledWith(
      'acme',
      expect.objectContaining({ page: 2 }),
    )
  })

  it('saves corrected details, clearing empty fields', async () => {
    vi.mocked(customerService.update).mockResolvedValue({
      ...usman,
      name: 'Usman Qureshi',
      company: null,
    })
    const wrapper = await mountProfile()

    await wrapper.get('[data-test="edit"]').trigger('click')
    const inputs = wrapper.findAll('[data-test="edit-form"] input')
    await inputs[0]!.setValue('Usman Qureshi')
    await inputs[3]!.setValue('')
    await wrapper.get('[data-test="edit-form"]').trigger('submit')
    await flushPromises()

    expect(customerService.update).toHaveBeenCalledWith('acme', 3, {
      name: 'Usman Qureshi',
      email: 'usman@northwind.test',
      phone: null,
      company: null,
      timezone: 'Asia/Karachi',
    })
    expect(wrapper.get('[data-test="name"]').text()).toBe('Usman Qureshi')
    expect(wrapper.find('[data-test="edit-form"]').exists()).toBe(false)
  })

  it('shows the reason a change was refused', async () => {
    const headers = new AxiosHeaders()
    vi.mocked(customerService.update).mockRejectedValue(
      new AxiosError('Unprocessable', 'ERR_BAD_REQUEST', { headers }, null, {
        status: 422,
        statusText: 'Unprocessable Content',
        headers,
        config: { headers },
        data: {
          message: 'x',
          errors: { email: ['Another customer in this workspace already uses this email.'] },
        },
      }),
    )
    const wrapper = await mountProfile()

    await wrapper.get('[data-test="edit"]').trigger('click')
    await wrapper.get('[data-test="edit-form"]').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('Another customer in this workspace already uses this email.')
  })

  it('says when a customer has no tickets yet', async () => {
    vi.mocked(ticketService.list).mockResolvedValue(history([]))

    const wrapper = await mountProfile()

    expect(wrapper.get('[data-test="no-history"]').text()).toBe(
      'No tickets from this customer yet.',
    )
  })
})
