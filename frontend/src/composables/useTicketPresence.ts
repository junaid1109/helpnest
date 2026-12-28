import { onBeforeUnmount, ref, watch, type Ref } from 'vue'

import { ticketService } from '@/services/tickets'
import type { TicketViewer } from '@/types/api'

/** How often the page says "still here". The server forgets anyone silent for 30 seconds. */
export const HEARTBEAT_MS = 15_000

/**
 * Keeps the server told that this ticket is open, and returns who else has it open.
 * A change in `composing` is sent straight away so others see "typing" without delay.
 */
export function useTicketPresence(slug: Ref<string>, number: Ref<number>, composing: Ref<boolean>) {
  const viewers = ref<TicketViewer[]>([])
  let timer: ReturnType<typeof setInterval> | undefined
  let active: { slug: string; number: number } | null = null

  async function beat() {
    if (!active) return
    const target = active
    try {
      const others = await ticketService.heartbeat(target.slug, target.number, composing.value)
      // Ignore answers for a ticket we have already moved away from.
      if (active === target) viewers.value = others
    } catch {
      // Presence is a nicety; a failed heartbeat should never get in the way of answering.
    }
  }

  function stop() {
    clearInterval(timer)
    timer = undefined
    if (active) void ticketService.leave(active.slug, active.number).catch(() => undefined)
    active = null
    viewers.value = []
  }

  function start() {
    stop()
    active = { slug: slug.value, number: number.value }
    void beat()
    timer = setInterval(beat, HEARTBEAT_MS)
  }

  watch(() => [slug.value, number.value], start, { immediate: true })
  watch(composing, () => void beat())

  const onLeavePage = () => stop()
  window.addEventListener('pagehide', onLeavePage)

  onBeforeUnmount(() => {
    window.removeEventListener('pagehide', onLeavePage)
    stop()
  })

  return { viewers }
}
