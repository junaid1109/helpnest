import { AxiosError, AxiosHeaders } from 'axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import ReplyComposer from '@/components/tickets/ReplyComposer.vue'
import { ticketService } from '@/services/tickets'
import type { TicketMessage } from '@/types/api'

vi.mock('@/services/tickets', () => ({
  ticketService: { postMessage: vi.fn<typeof ticketService.postMessage>() },
}))

afterEach(() => vi.clearAllMocks())

const message: TicketMessage = {
  id: 5,
  type: 'reply',
  body: 'We have fixed it.',
  author: { type: 'agent', id: 2, name: 'Hina' },
  created_at: '2026-12-23T09:00:00Z',
}

function mountComposer(disabled = false) {
  return mount(ReplyComposer, { props: { workspace: 'acme', number: 7, disabled } })
}

describe('ReplyComposer', () => {
  it('sends a trimmed public reply and clears the box', async () => {
    vi.mocked(ticketService.postMessage).mockResolvedValue(message)
    const wrapper = mountComposer()

    await wrapper.get('[data-test="reply-body"]').setValue('  We have fixed it.  ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(ticketService.postMessage).toHaveBeenCalledWith('acme', 7, {
      type: 'reply',
      body: 'We have fixed it.',
    })
    expect(wrapper.emitted('sent')?.[0]).toEqual([message])
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('')
  })

  it('sends with Ctrl+Enter', async () => {
    vi.mocked(ticketService.postMessage).mockResolvedValue(message)
    const wrapper = mountComposer()

    await wrapper.get('textarea').setValue('Quick answer')
    await wrapper.get('textarea').trigger('keydown', { key: 'Enter', ctrlKey: true })
    await flushPromises()

    expect(ticketService.postMessage).toHaveBeenCalledOnce()
  })

  it('does not send an empty reply', async () => {
    const wrapper = mountComposer()

    await wrapper.get('textarea').setValue('   ')
    await wrapper.get('form').trigger('submit')

    expect(ticketService.postMessage).not.toHaveBeenCalled()
    expect(wrapper.get('[data-test="send-reply"]').attributes('disabled')).toBeDefined()
  })

  it('is disabled on a closed ticket', () => {
    const wrapper = mountComposer(true)

    expect(wrapper.get('textarea').attributes('disabled')).toBeDefined()
    expect(wrapper.get('textarea').attributes('placeholder')).toContain('closed')
  })

  it('shows the reason the server refused the reply', async () => {
    const headers = new AxiosHeaders()
    vi.mocked(ticketService.postMessage).mockRejectedValue(
      new AxiosError('Unprocessable', 'ERR_BAD_REQUEST', { headers }, null, {
        status: 422,
        statusText: 'Unprocessable Content',
        headers,
        config: { headers },
        data: { message: 'Closed', errors: { type: ['This ticket is closed.'] } },
      }),
    )
    const wrapper = mountComposer()

    await wrapper.get('textarea').setValue('Hello')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[data-test="reply-error"]').text()).toBe('This ticket is closed.')
  })
})
