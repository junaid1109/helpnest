import { AxiosError, AxiosHeaders } from 'axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import InviteForm from '@/components/team/InviteForm.vue'
import { invitationService } from '@/services/invitations'
import type { Invitation } from '@/types/api'

vi.mock('@/services/invitations', () => ({
  invitationService: { send: vi.fn<typeof invitationService.send>() },
}))

afterEach(() => vi.clearAllMocks())

function validationError(message: string) {
  const headers = new AxiosHeaders()
  return new AxiosError('Unprocessable', 'ERR_BAD_REQUEST', { headers }, null, {
    status: 422,
    statusText: 'Unprocessable Content',
    headers,
    config: { headers },
    data: { message, code: 'validation_failed', errors: { email: [message] } },
  })
}

describe('InviteForm', () => {
  it('sends the invitation and clears the email', async () => {
    const invitation: Invitation = {
      id: 1,
      email: 'sara@example.com',
      role: 'admin',
      expires_at: '2026-12-25T00:00:00Z',
      created_at: '2026-12-18T00:00:00Z',
    }
    vi.mocked(invitationService.send).mockResolvedValue(invitation)
    const wrapper = mount(InviteForm, { props: { workspace: 'acme-support' } })

    await wrapper.get('input[type="email"]').setValue('sara@example.com')
    await wrapper.get('select').setValue('admin')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(invitationService.send).toHaveBeenCalledWith('acme-support', {
      email: 'sara@example.com',
      role: 'admin',
    })
    expect(wrapper.emitted('sent')?.[0]).toEqual([invitation])
    expect((wrapper.get('input[type="email"]').element as HTMLInputElement).value).toBe('')
    expect(wrapper.get('[data-test="status"]').text()).toContain('sara@example.com')
  })

  it('shows the server validation message', async () => {
    vi.mocked(invitationService.send).mockRejectedValue(
      validationError('This person is already a member of the workspace.'),
    )
    const wrapper = mount(InviteForm, { props: { workspace: 'acme-support' } })

    await wrapper.get('input[type="email"]').setValue('bilal@example.com')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[data-test="email-error"]').text()).toBe(
      'This person is already a member of the workspace.',
    )
    expect(wrapper.emitted('sent')).toBeUndefined()
  })
})
