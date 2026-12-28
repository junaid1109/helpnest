import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import PresenceBanner from '@/components/tickets/PresenceBanner.vue'
import type { TicketViewer } from '@/types/api'

const viewer = (name: string, composing = false): TicketViewer => ({
  id: name.length,
  name,
  composing,
  since: '2026-12-28T13:00:00Z',
})

describe('PresenceBanner', () => {
  it('shows nothing when you are alone on the ticket', () => {
    expect(
      mount(PresenceBanner, { props: { viewers: [] } })
        .find('[data-test="presence"]')
        .exists(),
    ).toBe(false)
  })

  it('names the people viewing', () => {
    const wrapper = mount(PresenceBanner, { props: { viewers: [viewer('Bilal'), viewer('Sara')] } })

    expect(wrapper.get('[data-test="presence-viewing"]').text()).toBe(
      'Bilal and Sara are also viewing this ticket.',
    )
  })

  it('warns when someone is typing a reply', () => {
    const wrapper = mount(PresenceBanner, {
      props: { viewers: [viewer('Bilal', true), viewer('Sara')] },
    })

    expect(wrapper.get('[data-test="presence-typing"]').text()).toBe(
      'Bilal is typing a reply. Check before you answer.',
    )
    expect(wrapper.get('[data-test="presence"]').classes()).toContain('bg-amber-50')
  })
})
