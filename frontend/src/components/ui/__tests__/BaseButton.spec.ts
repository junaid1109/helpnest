import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import BaseButton from '../BaseButton.vue'

describe('BaseButton', () => {
  it('renders the slot content', () => {
    const wrapper = mount(BaseButton, { slots: { default: 'Save' } })

    expect(wrapper.text()).toContain('Save')
    expect(wrapper.attributes('type')).toBe('button')
  })

  it('is disabled and busy while loading', () => {
    const wrapper = mount(BaseButton, { props: { loading: true }, slots: { default: 'Save' } })

    expect(wrapper.attributes('disabled')).toBeDefined()
    expect(wrapper.attributes('aria-busy')).toBe('true')
  })
})
