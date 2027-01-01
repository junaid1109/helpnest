import { flushPromises, mount } from '@vue/test-utils'
import { AxiosError } from 'axios'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import NotificationPreferencesForm from '@/components/profile/NotificationPreferencesForm.vue'
import { profileService } from '@/services/profile'

vi.mock('@/services/profile', () => ({
  profileService: {
    notificationPreferences: vi.fn<typeof profileService.notificationPreferences>(),
    updateNotificationPreferences: vi.fn<typeof profileService.updateNotificationPreferences>(),
  },
}))

const defaults = () => ({
  'ticket.assigned': { label: 'A ticket is assigned to me', email: true },
  'ticket.customer_replied': { label: 'A customer replies on my ticket', email: true },
})

beforeEach(() => {
  vi.mocked(profileService.notificationPreferences).mockResolvedValue(defaults())
})
afterEach(() => vi.clearAllMocks())

describe('NotificationPreferencesForm', () => {
  it('lists each kind with its email choice', async () => {
    const wrapper = mount(NotificationPreferencesForm)
    await flushPromises()

    expect(wrapper.text()).toContain('A ticket is assigned to me')
    expect(wrapper.text()).toContain('A customer replies on my ticket')
    const assigned = wrapper.get('[data-test="email-ticket.assigned"]').element as HTMLInputElement
    expect(assigned.checked).toBe(true)
  })

  it('saves a switch as soon as it is flipped', async () => {
    vi.mocked(profileService.updateNotificationPreferences).mockResolvedValue({
      ...defaults(),
      'ticket.assigned': { label: 'A ticket is assigned to me', email: false },
    })
    const wrapper = mount(NotificationPreferencesForm)
    await flushPromises()

    await wrapper.get('[data-test="email-ticket.assigned"]').setValue(false)
    await flushPromises()

    expect(profileService.updateNotificationPreferences).toHaveBeenCalledWith({
      'ticket.assigned': { email: false },
    })
    const assigned = wrapper.get('[data-test="email-ticket.assigned"]').element as HTMLInputElement
    expect(assigned.checked).toBe(false)
  })

  it('puts the switch back and says why when saving fails', async () => {
    vi.mocked(profileService.updateNotificationPreferences).mockRejectedValue(
      new AxiosError('Network Error', 'ERR_NETWORK'),
    )
    const wrapper = mount(NotificationPreferencesForm)
    await flushPromises()

    await wrapper.get('[data-test="email-ticket.customer_replied"]').setValue(false)
    await flushPromises()

    const replied = wrapper.get('[data-test="email-ticket.customer_replied"]')
      .element as HTMLInputElement
    expect(replied.checked).toBe(true)
    expect(wrapper.find('[data-test="error"]').exists()).toBe(true)
  })
})
