import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

import { TICK_MS, useNow } from '@/composables/useNow'

afterEach(() => vi.useRealTimers())

describe('useNow', () => {
  it('moves on every tick and stops when the component goes away', async () => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date('2026-12-30T12:00:00Z'))
    let now!: ReturnType<typeof useNow>
    const wrapper = mount(
      defineComponent({
        setup() {
          now = useNow()
          return () => h('span', now.value.toISOString())
        },
      }),
    )

    vi.advanceTimersByTime(TICK_MS)
    expect(now.value.toISOString()).toBe('2026-12-30T12:00:30.000Z')

    wrapper.unmount()
    vi.advanceTimersByTime(TICK_MS)
    expect(now.value.toISOString()).toBe('2026-12-30T12:00:30.000Z')
  })
})
