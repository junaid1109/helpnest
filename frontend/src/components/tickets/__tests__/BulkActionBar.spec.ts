import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import BulkActionBar from '@/components/tickets/BulkActionBar.vue'
import { ticketService } from '@/services/tickets'

vi.mock('@/services/tickets', () => ({
  ticketService: { bulk: vi.fn<typeof ticketService.bulk>() },
}))

afterEach(() => {
  vi.clearAllMocks()
  vi.restoreAllMocks()
})

function mountBar(numbers = [3, 5]) {
  return mount(BulkActionBar, { props: { workspace: 'acme', numbers } })
}

describe('BulkActionBar', () => {
  it('assigns the selected tickets to me', async () => {
    vi.mocked(ticketService.bulk).mockResolvedValue({ updated: [3, 5], skipped: [] })
    const wrapper = mountBar()

    await wrapper.get('[data-test="bulk-mine"]').trigger('click')
    await flushPromises()

    expect(ticketService.bulk).toHaveBeenCalledWith('acme', [3, 5], {
      action: 'assign',
      assignee_id: 'me',
    })
    expect(wrapper.emitted('done')?.[0]).toEqual([{ updated: [3, 5], skipped: [] }])
  })

  it('unassigns the selected tickets', async () => {
    vi.mocked(ticketService.bulk).mockResolvedValue({ updated: [3, 5], skipped: [] })
    const wrapper = mountBar()

    await wrapper.get('[data-test="bulk-unassign"]').trigger('click')

    expect(ticketService.bulk).toHaveBeenCalledWith('acme', [3, 5], {
      action: 'assign',
      assignee_id: null,
    })
  })

  it('closes only after confirmation', async () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)
    vi.mocked(ticketService.bulk).mockResolvedValue({ updated: [3], skipped: [] })
    const wrapper = mountBar([3])

    await wrapper.get('[data-test="bulk-close"]').trigger('click')
    expect(ticketService.bulk).not.toHaveBeenCalled()
    expect(confirm).toHaveBeenCalledWith('Close 1 ticket? Closed tickets take no more replies.')

    confirm.mockReturnValue(true)
    await wrapper.get('[data-test="bulk-close"]').trigger('click')
    expect(ticketService.bulk).toHaveBeenCalledWith('acme', [3], { action: 'close' })
  })

  it('shows an error when the request fails', async () => {
    vi.mocked(ticketService.bulk).mockRejectedValue(new Error('Network down'))
    const wrapper = mountBar()

    await wrapper.get('[data-test="bulk-mine"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-test="bulk-error"]').text()).not.toBe('')
    expect(wrapper.emitted('done')).toBeUndefined()
  })

  it('asks the parent to clear the selection', async () => {
    const wrapper = mountBar()

    await wrapper.get('button:last-of-type').trigger('click')

    expect(wrapper.emitted('clear')).toHaveLength(1)
  })
})
