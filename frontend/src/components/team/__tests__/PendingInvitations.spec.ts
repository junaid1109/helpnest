import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import PendingInvitations from '@/components/team/PendingInvitations.vue'
import { invitationService } from '@/services/invitations'
import type { Invitation } from '@/types/api'

vi.mock('@/services/invitations', () => ({
  invitationService: {
    send: vi.fn<typeof invitationService.send>(),
    revoke: vi.fn<typeof invitationService.revoke>(),
  },
}))

const invitation: Invitation = {
  id: 4,
  email: 'hina@example.com',
  role: 'agent',
  expires_at: new Date(Date.now() + 5 * 86_400_000).toISOString(),
  created_at: '2026-12-17T10:00:00Z',
}

function mountList(invitations: Invitation[] = [invitation]) {
  return mount(PendingInvitations, { props: { workspace: 'acme-support', invitations } })
}

afterEach(() => {
  vi.clearAllMocks()
  vi.restoreAllMocks()
})

describe('PendingInvitations', () => {
  it('renders nothing when there are no pending invitations', () => {
    expect(mountList([]).find('[data-test="invitation"]').exists()).toBe(false)
  })

  it('shows each invitation with its role and expiry', () => {
    const text = mountList().get('[data-test="invitation"]').text()

    expect(text).toContain('hina@example.com')
    expect(text).toContain('agent')
    expect(text).toContain('expires in 5 days')
  })

  it('resends with the same email and role', async () => {
    const fresh = { ...invitation, id: 9 }
    vi.mocked(invitationService.send).mockResolvedValue(fresh)
    const wrapper = mountList()

    await wrapper.get('[data-test="resend"]').trigger('click')
    await flushPromises()

    expect(invitationService.send).toHaveBeenCalledWith('acme-support', {
      email: 'hina@example.com',
      role: 'agent',
    })
    expect(wrapper.emitted('resent')?.[0]).toEqual([fresh])
    expect(wrapper.get('[data-test="notice"]').text()).toContain('hina@example.com')
  })

  it('revokes after confirmation', async () => {
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    vi.mocked(invitationService.revoke).mockResolvedValue()
    const wrapper = mountList()

    await wrapper.get('[data-test="revoke"]').trigger('click')
    await flushPromises()

    expect(invitationService.revoke).toHaveBeenCalledWith('acme-support', 4)
    expect(wrapper.emitted('revoked')?.[0]).toEqual([4])
  })

  it('keeps the invitation when revoking is cancelled', async () => {
    vi.spyOn(window, 'confirm').mockReturnValue(false)
    const wrapper = mountList()

    await wrapper.get('[data-test="revoke"]').trigger('click')

    expect(invitationService.revoke).not.toHaveBeenCalled()
    expect(wrapper.emitted('revoked')).toBeUndefined()
  })
})
