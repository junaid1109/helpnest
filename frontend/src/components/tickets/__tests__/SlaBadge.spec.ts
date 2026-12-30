import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import SlaBadge from '@/components/tickets/SlaBadge.vue'

const sla = {
  first_response_due_at: '2026-12-30T12:45:00Z',
  resolution_due_at: '2026-12-31T12:00:00Z',
  paused: false,
  first_response_breached: false,
  resolution_breached: false,
}

describe('SlaBadge', () => {
  it('counts down to the next target and moves on as time passes', async () => {
    const wrapper = mount(SlaBadge, {
      props: {
        ticket: { status: 'open', first_responded_at: null, sla },
        now: new Date('2026-12-30T12:00:00Z'),
      },
    })

    const badge = wrapper.get('[data-test="sla-badge"]')
    expect(badge.text()).toBe('Reply in 45m')
    expect(badge.attributes('data-tone')).toBe('due_soon')
    expect(badge.attributes('title')).toContain('First reply due')

    await wrapper.setProps({ now: new Date('2026-12-30T13:00:00Z') })

    expect(wrapper.get('[data-test="sla-badge"]').text()).toBe('Reply overdue 15m')
    expect(wrapper.get('[data-test="sla-badge"]').attributes('data-tone')).toBe('breached')
  })

  it('shows a dash when there is no target to chase', () => {
    const wrapper = mount(SlaBadge, {
      props: { ticket: { status: 'solved', first_responded_at: null, sla }, now: new Date() },
    })

    expect(wrapper.find('[data-test="sla-badge"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="sla-none"]').exists()).toBe(true)
  })
})
