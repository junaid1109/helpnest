import { AxiosError, AxiosHeaders } from 'axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import MessageComposer from '@/components/tickets/MessageComposer.vue'
import { cannedReplyService } from '@/services/cannedReplies'
import { ticketService } from '@/services/tickets'
import type { CannedReply, MessageType, TicketMessage } from '@/types/api'

vi.mock('@/services/tickets', () => ({
  ticketService: { postMessage: vi.fn<typeof ticketService.postMessage>() },
}))

vi.mock('@/services/cannedReplies', () => ({
  cannedReplyService: {
    list: vi.fn<typeof cannedReplyService.list>(),
    render: vi.fn<typeof cannedReplyService.render>(),
  },
}))

afterEach(() => vi.clearAllMocks())

const canned: CannedReply[] = [
  {
    id: 1,
    title: 'Refund on the way',
    shortcut: 'refund',
    body: 'Hi {{customer.first_name}}, your refund is on its way.',
    times_used: 4,
    updated_at: '2026-12-28T00:00:00Z',
  },
  {
    id: 2,
    title: 'Password reset steps',
    shortcut: 'reset',
    body: 'Here is how to reset your password.',
    times_used: 1,
    updated_at: '2026-12-28T00:00:00Z',
  },
]

function message(type: MessageType, body: string): TicketMessage {
  return {
    id: 5,
    type,
    body,
    author: { type: 'agent', id: 2, name: 'Hina' },
    attachments: [],
    created_at: '2026-12-23T09:00:00Z',
  }
}

function mountComposer(repliesLocked = false) {
  return mount(MessageComposer, { props: { workspace: 'acme', number: 7, repliesLocked } })
}

describe('MessageComposer', () => {
  it('starts on a public reply and sends it trimmed', async () => {
    vi.mocked(ticketService.postMessage).mockResolvedValue(message('reply', 'We fixed it.'))
    const wrapper = mountComposer()

    expect(wrapper.get('[data-test="composer"]').attributes('data-mode')).toBe('reply')

    await wrapper.get('[data-test="message-body"]').setValue('  We fixed it.  ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(ticketService.postMessage).toHaveBeenCalledWith('acme', 7, {
      type: 'reply',
      body: 'We fixed it.',
    })
    expect(wrapper.emitted('sent')?.[0]).toEqual([message('reply', 'We fixed it.')])
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('')
  })

  it('switches to an internal note that looks and reads differently', async () => {
    vi.mocked(ticketService.postMessage).mockResolvedValue(message('note', 'Safari bug.'))
    const wrapper = mountComposer()

    await wrapper.get('[data-test="tab-note"]').trigger('click')

    const composer = wrapper.get('[data-test="composer"]')
    expect(composer.attributes('data-mode')).toBe('note')
    expect(composer.classes()).toContain('bg-amber-50')
    expect(wrapper.get('[data-test="hint"]').text()).toBe('Only your team sees internal notes.')
    expect(wrapper.get('[data-test="send"]').text()).toBe('Add note')

    await wrapper.get('textarea').setValue('Safari bug.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(ticketService.postMessage).toHaveBeenCalledWith('acme', 7, {
      type: 'note',
      body: 'Safari bug.',
    })
  })

  it('keeps a separate draft for the reply and the note', async () => {
    const wrapper = mountComposer()

    await wrapper.get('textarea').setValue('Draft reply')
    await wrapper.get('[data-test="tab-note"]').trigger('click')
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('')

    await wrapper.get('textarea').setValue('Draft note')
    await wrapper.get('[data-test="tab-reply"]').trigger('click')
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('Draft reply')
  })

  it('sends with Ctrl+Enter', async () => {
    vi.mocked(ticketService.postMessage).mockResolvedValue(message('reply', 'Quick'))
    const wrapper = mountComposer()

    await wrapper.get('textarea').setValue('Quick')
    await wrapper.get('textarea').trigger('keydown', { key: 'Enter', ctrlKey: true })
    await flushPromises()

    expect(ticketService.postMessage).toHaveBeenCalledOnce()
  })

  it('does not send an empty message', async () => {
    const wrapper = mountComposer()

    await wrapper.get('textarea').setValue('   ')
    await wrapper.get('form').trigger('submit')

    expect(ticketService.postMessage).not.toHaveBeenCalled()
    expect(wrapper.get('[data-test="send"]').attributes('disabled')).toBeDefined()
  })

  it('only allows notes on a closed ticket', () => {
    const wrapper = mountComposer(true)

    expect(wrapper.get('[data-test="composer"]').attributes('data-mode')).toBe('note')
    expect(wrapper.get('[data-test="tab-reply"]').attributes('disabled')).toBeDefined()
  })

  it('shows the reason the server refused the message', async () => {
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

    expect(wrapper.get('[data-test="composer-error"]').text()).toBe('This ticket is closed.')
  })

  it('attaches files, shows them and sends them with the message', async () => {
    vi.mocked(ticketService.postMessage).mockResolvedValue(message('reply', ''))
    const wrapper = mountComposer()
    const input = wrapper.get('[data-test="file-input"]')
    const screenshot = new File(['png'], 'screenshot.png', { type: 'image/png' })
    Object.defineProperty(input.element, 'files', { value: [screenshot], configurable: true })

    await input.trigger('change')

    expect(wrapper.get('[data-test="pending-file"]').text()).toContain('screenshot.png')
    expect(wrapper.get('[data-test="send"]').attributes('disabled')).toBeUndefined()

    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(ticketService.postMessage).toHaveBeenCalledWith('acme', 7, {
      type: 'reply',
      body: '',
      files: [screenshot],
    })
    expect(wrapper.find('[data-test="pending-file"]').exists()).toBe(false)
  })

  it('refuses files the server would refuse', async () => {
    const wrapper = mountComposer()
    const input = wrapper.get('[data-test="file-input"]')
    Object.defineProperty(input.element, 'files', {
      value: [new File(['x'], 'setup.exe')],
      configurable: true,
    })

    await input.trigger('change')

    expect(wrapper.find('[data-test="pending-file"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="file-problem"]').text()).toBe(
      'setup.exe is a type of file that cannot be attached.',
    )
  })

  it('inserts a canned reply, filled in for this ticket, where the cursor is', async () => {
    vi.mocked(cannedReplyService.list).mockResolvedValue(canned)
    vi.mocked(cannedReplyService.render).mockResolvedValue('Hi Usman, your refund is on its way.')
    const wrapper = mountComposer()
    const textarea = wrapper.get('textarea')
    await textarea.setValue('Thanks! ')

    await wrapper.get('[data-test="open-canned"]').trigger('click')
    await flushPromises()

    expect(wrapper.findAll('[data-test="canned-option"]')).toHaveLength(2)
    await wrapper.findAll('[data-test="canned-option"]')[0]!.trigger('click')
    await flushPromises()

    expect(cannedReplyService.render).toHaveBeenCalledWith('acme', 1, 7)
    expect((textarea.element as HTMLTextAreaElement).value).toBe(
      'Thanks! Hi Usman, your refund is on its way.',
    )
    expect(wrapper.find('[data-test="canned-picker"]').exists()).toBe(false)
  })

  it('opens the picker from a /shortcut and replaces it with the reply', async () => {
    vi.mocked(cannedReplyService.list).mockResolvedValue(canned)
    vi.mocked(cannedReplyService.render).mockResolvedValue('Here is how to reset your password.')
    const wrapper = mountComposer()

    await wrapper.get('textarea').setValue('/res')
    await flushPromises()

    const options = wrapper.findAll('[data-test="canned-option"]')
    expect(options).toHaveLength(1)
    expect(options[0]!.text()).toContain('Password reset steps')

    await wrapper.get('[data-test="canned-search"]').trigger('keydown', { key: 'Enter' })
    await flushPromises()

    expect(cannedReplyService.render).toHaveBeenCalledWith('acme', 2, 7)
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe(
      'Here is how to reset your password.',
    )
  })

  it('says so when there are no canned replies yet', async () => {
    vi.mocked(cannedReplyService.list).mockResolvedValue([])
    const wrapper = mountComposer()

    await wrapper.get('[data-test="open-canned"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-test="canned-empty"]').text()).toBe('No canned replies yet.')
  })
})
