import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

import { isTyping, useHotkeys } from '@/composables/useHotkeys'

function mountWith(map: Parameters<typeof useHotkeys>[0]) {
  return mount(
    defineComponent({
      setup() {
        useHotkeys(map)
        return () =>
          h('div', [h('input', { id: 'text' }), h('input', { id: 'box', type: 'checkbox' })])
      },
    }),
    { attachTo: document.body },
  )
}

function press(key: string, target: EventTarget = window, extra: KeyboardEventInit = {}) {
  target.dispatchEvent(
    new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...extra }),
  )
}

afterEach(() => {
  document.body.innerHTML = ''
})

describe('useHotkeys', () => {
  it('runs the handler for a key', () => {
    const j = vi.fn<(event: KeyboardEvent) => void>()
    mountWith({ j })

    press('j')

    expect(j).toHaveBeenCalledOnce()
  })

  it('stays out of the way while typing or with a modifier key', () => {
    const r = vi.fn<(event: KeyboardEvent) => void>()
    mountWith({ r })

    press('r', document.getElementById('text')!)
    press('r', window, { ctrlKey: true })
    press('r', window, { metaKey: true })

    expect(r).not.toHaveBeenCalled()
  })

  it('still works when a checkbox has focus', () => {
    const x = vi.fn<(event: KeyboardEvent) => void>()
    mountWith({ x })

    press('x', document.getElementById('box')!)

    expect(x).toHaveBeenCalledOnce()
  })

  it('stops listening once the page is gone', () => {
    const j = vi.fn<(event: KeyboardEvent) => void>()
    const wrapper = mountWith({ j })

    wrapper.unmount()
    press('j')

    expect(j).not.toHaveBeenCalled()
  })

  it('knows which elements take typing', () => {
    expect(isTyping(document.createElement('textarea'))).toBe(true)
    expect(isTyping(document.createElement('select'))).toBe(true)
    expect(isTyping(document.createElement('button'))).toBe(false)
    expect(isTyping(null)).toBe(false)
  })
})
