import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import TicketBadge from '@/components/tickets/TicketBadge.vue'

describe('TicketBadge', () => {
  it('shows a priority with as many filled bars as its weight', () => {
    const wrapper = mount(TicketBadge, { props: { kind: 'priority', value: 'high' } })

    expect(wrapper.text()).toBe('High')
    const bars = wrapper.findAll('[data-test="priority-bars"] > span')
    expect(bars).toHaveLength(4)
    expect(bars.filter((bar) => !bar.classes().includes('opacity-25'))).toHaveLength(3)
    expect(wrapper.classes()).toContain('bg-orange-50')
  })

  it('shows a status without bars', () => {
    const wrapper = mount(TicketBadge, { props: { kind: 'status', value: 'on_hold' } })

    expect(wrapper.text()).toBe('On hold')
    expect(wrapper.find('[data-test="priority-bars"]').exists()).toBe(false)
  })
})
