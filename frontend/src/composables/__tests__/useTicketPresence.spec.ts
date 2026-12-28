import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'

import { HEARTBEAT_MS, useTicketPresence } from '@/composables/useTicketPresence'
import { ticketService } from '@/services/tickets'

vi.mock('@/services/tickets', () => ({
  ticketService: {
    heartbeat: vi.fn<typeof ticketService.heartbeat>(),
    leave: vi.fn<typeof ticketService.leave>(),
  },
}))

function setup() {
  const slug = ref('acme')
  const number = ref(7)
  const composing = ref(false)
  let viewers!: ReturnType<typeof useTicketPresence>['viewers']

  const wrapper = mount(
    defineComponent({
      setup() {
        viewers = useTicketPresence(slug, number, composing).viewers
        return () => h('div')
      },
    }),
  )

  return { wrapper, number, composing, viewers: () => viewers.value }
}

beforeEach(() => {
  vi.useFakeTimers()
  vi.mocked(ticketService.heartbeat).mockResolvedValue([
    { id: 2, name: 'Bilal', composing: false, since: '2026-12-28T13:00:00Z' },
  ])
  vi.mocked(ticketService.leave).mockResolvedValue()
})
afterEach(() => {
  vi.useRealTimers()
  vi.clearAllMocks()
})

describe('useTicketPresence', () => {
  it('announces itself at once, then keeps sending heartbeats', async () => {
    const { viewers } = setup()
    await flushPromises()

    expect(ticketService.heartbeat).toHaveBeenCalledWith('acme', 7, false)
    expect(viewers()).toEqual([expect.objectContaining({ name: 'Bilal' })])

    await vi.advanceTimersByTimeAsync(HEARTBEAT_MS * 2)
    expect(ticketService.heartbeat).toHaveBeenCalledTimes(3)
  })

  it('sends a change in typing straight away', async () => {
    const { composing } = setup()
    await flushPromises()

    composing.value = true
    await flushPromises()

    expect(ticketService.heartbeat).toHaveBeenLastCalledWith('acme', 7, true)
  })

  it('leaves the old ticket when moving to another', async () => {
    const { number } = setup()
    await flushPromises()

    number.value = 8
    await flushPromises()

    expect(ticketService.leave).toHaveBeenCalledWith('acme', 7)
    expect(ticketService.heartbeat).toHaveBeenLastCalledWith('acme', 8, false)
  })

  it('leaves and stops the heartbeat when the page goes away', async () => {
    const { wrapper } = setup()
    await flushPromises()

    wrapper.unmount()
    await vi.advanceTimersByTimeAsync(HEARTBEAT_MS * 3)

    expect(ticketService.leave).toHaveBeenCalledWith('acme', 7)
    expect(ticketService.heartbeat).toHaveBeenCalledTimes(1)
  })

  it('carries on quietly when a heartbeat fails', async () => {
    vi.mocked(ticketService.heartbeat).mockRejectedValue(new Error('offline'))
    const { viewers } = setup()
    await flushPromises()

    expect(viewers()).toEqual([])
  })
})
