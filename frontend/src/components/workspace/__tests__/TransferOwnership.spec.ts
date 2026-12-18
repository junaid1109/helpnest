import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import TransferOwnership from '@/components/workspace/TransferOwnership.vue'
import { workspaceService } from '@/services/workspaces'
import type { Member, Workspace } from '@/types/api'

vi.mock('@/services/workspaces', () => ({
  workspaceService: {
    members: vi.fn<typeof workspaceService.members>(),
    transferOwnership: vi.fn<typeof workspaceService.transferOwnership>(),
  },
}))

const owner: Member = {
  id: 1,
  name: 'Ayesha',
  email: 'ayesha@example.com',
  role: 'owner',
  joined_at: '2026-12-01T00:00:00Z',
}
const admin: Member = { ...owner, id: 2, name: 'Sara', email: 'sara@example.com', role: 'admin' }

const workspace: Workspace = {
  id: 7,
  name: 'Acme Support',
  slug: 'acme-support',
  plan: 'free',
  timezone: 'UTC',
  settings: {},
  role: 'admin',
  created_at: '2026-01-01T00:00:00Z',
}

async function mountForm(members: Member[] = [owner, admin]) {
  vi.mocked(workspaceService.members).mockResolvedValue(members)
  const wrapper = mount(TransferOwnership, { props: { workspace: 'acme-support' } })
  await flushPromises()
  return wrapper
}

afterEach(() => {
  vi.clearAllMocks()
  vi.restoreAllMocks()
})

describe('TransferOwnership', () => {
  it('only offers members who are not already the owner', async () => {
    const wrapper = await mountForm()
    const options = wrapper.findAll('option').map((option) => option.text())

    expect(options).toContain('Sara (sara@example.com)')
    expect(options.some((text) => text.includes('Ayesha'))).toBe(false)
  })

  it('explains that a teammate is needed when the owner is alone', async () => {
    const wrapper = await mountForm([owner])

    expect(wrapper.find('[data-test="no-candidates"]').exists()).toBe(true)
    expect(wrapper.find('select').exists()).toBe(false)
  })

  it('transfers to the chosen member after confirmation', async () => {
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    vi.mocked(workspaceService.transferOwnership).mockResolvedValue(workspace)
    const wrapper = await mountForm()

    await wrapper.get('select').setValue(2)
    await wrapper.get('input[type="password"]').setValue('secret-password')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(workspaceService.transferOwnership).toHaveBeenCalledWith('acme-support', {
      user_id: 2,
      password: 'secret-password',
    })
    expect(wrapper.emitted('transferred')?.[0]).toEqual([workspace])
  })

  it('does nothing when the confirmation is cancelled', async () => {
    vi.spyOn(window, 'confirm').mockReturnValue(false)
    const wrapper = await mountForm()

    await wrapper.get('select').setValue(2)
    await wrapper.get('input[type="password"]').setValue('secret-password')
    await wrapper.get('form').trigger('submit')

    expect(workspaceService.transferOwnership).not.toHaveBeenCalled()
  })
})
