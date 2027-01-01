import { AxiosError, AxiosHeaders } from 'axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { portalService } from '@/services/portal'
import PortalView from '@/views/portal/PortalView.vue'

vi.mock('@/services/portal', () => ({
  portalService: {
    get: vi.fn<typeof portalService.get>(),
    submit: vi.fn<typeof portalService.submit>(),
  },
}))

async function mountPortal() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/portal/:portal', name: 'portal', component: PortalView }],
  })
  await router.push('/portal/acme')
  const wrapper = mount(PortalView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

async function fill(wrapper: Awaited<ReturnType<typeof mountPortal>>) {
  const inputs = wrapper.findAll('[data-test="portal-form"] input')
  await inputs[0]!.setValue('Usman Tariq')
  await inputs[1]!.setValue('usman@northwind.test')
  await inputs[2]!.setValue('Checkout page is blank')
  await wrapper.get('[data-test="message"]').setValue('The checkout page shows nothing.')
}

beforeEach(() => {
  vi.mocked(portalService.get).mockResolvedValue({
    name: 'Acme Support',
    slug: 'acme',
    accepting_tickets: true,
  })
})
afterEach(() => vi.clearAllMocks())

describe('PortalView', () => {
  it('shows whose portal it is', async () => {
    const wrapper = await mountPortal()

    expect(portalService.get).toHaveBeenCalledWith('acme')
    expect(wrapper.get('[data-test="portal-name"]').text()).toBe('Acme Support')
  })

  it('sends the request and shows the reference', async () => {
    vi.mocked(portalService.submit).mockResolvedValue({
      reference: '#12',
      message: 'Thanks, we have your request. Your reference is #12.',
    })
    const wrapper = await mountPortal()
    await fill(wrapper)

    await wrapper.get('[data-test="portal-form"]').trigger('submit')
    await flushPromises()

    expect(portalService.submit).toHaveBeenCalledWith('acme', {
      name: 'Usman Tariq',
      email: 'usman@northwind.test',
      subject: 'Checkout page is blank',
      message: 'The checkout page shows nothing.',
      website: '',
    })
    expect(wrapper.get('[data-test="sent"]').text()).toContain('Your reference is #12.')
  })

  it('shows what needs fixing', async () => {
    const headers = new AxiosHeaders()
    vi.mocked(portalService.submit).mockRejectedValue(
      new AxiosError('Unprocessable', 'ERR_BAD_REQUEST', { headers }, null, {
        status: 422,
        statusText: 'Unprocessable Content',
        headers,
        config: { headers },
        data: {
          message: 'x',
          errors: { message: ['Tell us a little more, so we can help the first time.'] },
        },
      }),
    )
    const wrapper = await mountPortal()
    await fill(wrapper)

    await wrapper.get('[data-test="portal-form"]').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('Tell us a little more, so we can help the first time.')
    expect(wrapper.find('[data-test="sent"]').exists()).toBe(false)
  })

  it('says when the workspace is not taking requests', async () => {
    vi.mocked(portalService.get).mockResolvedValue({
      name: 'Acme Support',
      slug: 'acme',
      accepting_tickets: false,
    })

    const wrapper = await mountPortal()

    expect(wrapper.get('[data-test="closed"]').text()).toContain('not taking requests')
    expect(wrapper.find('[data-test="portal-form"]').exists()).toBe(false)
  })

  it('says when there is no such portal', async () => {
    vi.mocked(portalService.get).mockRejectedValue(new AxiosError('Not found', 'ERR_BAD_REQUEST'))

    const wrapper = await mountPortal()

    expect(wrapper.find('[data-test="load-error"]').exists()).toBe(true)
  })
})
