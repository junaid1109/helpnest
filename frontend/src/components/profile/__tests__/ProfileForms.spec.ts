import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import ChangePasswordForm from '@/components/profile/ChangePasswordForm.vue'
import ProfileDetailsForm from '@/components/profile/ProfileDetailsForm.vue'
import { profileService } from '@/services/profile'
import type { User } from '@/types/api'

vi.mock('@/services/profile', () => ({
  profileService: {
    update: vi.fn<typeof profileService.update>(),
    changePassword: vi.fn<typeof profileService.changePassword>(),
  },
}))

const user: User = {
  id: 1,
  name: 'Ayesha',
  email: 'ayesha@example.com',
  email_verified_at: '2026-12-01T00:00:00Z',
  created_at: '2026-12-01T00:00:00Z',
}

afterEach(() => vi.clearAllMocks())

describe('ProfileDetailsForm', () => {
  it('saves a new name without asking for the password', async () => {
    vi.mocked(profileService.update).mockResolvedValue({ ...user, name: 'Ayesha Khan' })
    const wrapper = mount(ProfileDetailsForm, { props: { user } })

    expect(wrapper.find('[data-test="current-password"]').exists()).toBe(false)

    await wrapper.findAll('input')[0]!.setValue('Ayesha Khan')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(profileService.update).toHaveBeenCalledWith({
      name: 'Ayesha Khan',
      email: 'ayesha@example.com',
    })
    expect(wrapper.emitted('saved')?.[0]).toEqual([{ ...user, name: 'Ayesha Khan' }])
    expect(wrapper.get('[data-test="status"]').text()).toBe('Profile saved.')
  })

  it('asks for the current password when the email changes', async () => {
    const updated = { ...user, email: 'new@example.com', email_verified_at: null }
    vi.mocked(profileService.update).mockResolvedValue(updated)
    const wrapper = mount(ProfileDetailsForm, { props: { user } })

    await wrapper.get('input[type="email"]').setValue('new@example.com')
    await wrapper.get('[data-test="current-password"] input').setValue('secret-password')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(profileService.update).toHaveBeenCalledWith({
      name: 'Ayesha',
      email: 'new@example.com',
      current_password: 'secret-password',
    })
    expect(wrapper.get('[data-test="status"]').text()).toContain('verify your new email')
  })
})

describe('ChangePasswordForm', () => {
  it('clears the fields and reports other signed-out devices', async () => {
    vi.mocked(profileService.changePassword).mockResolvedValue({
      message: 'Password updated.',
      other_sessions_revoked: 2,
    })
    const wrapper = mount(ChangePasswordForm)
    const [current, next, confirm] = wrapper.findAll('input')

    await current!.setValue('old-password-123')
    await next!.setValue('brand-new-password-456')
    await confirm!.setValue('brand-new-password-456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(profileService.changePassword).toHaveBeenCalledWith({
      current_password: 'old-password-123',
      password: 'brand-new-password-456',
      password_confirmation: 'brand-new-password-456',
    })
    expect(wrapper.get('[data-test="status"]').text()).toContain('2 other device(s)')
    expect((current!.element as HTMLInputElement).value).toBe('')
  })
})
