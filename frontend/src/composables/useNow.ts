import { onBeforeUnmount, ref } from 'vue'

/** How often countdowns move on. SLA targets are in minutes, so this is plenty. */
export const TICK_MS = 30_000

/**
 * The current time as a ref that moves on every TICK_MS, for countdowns.
 * The timer stops when the component that uses it goes away.
 */
export function useNow(interval = TICK_MS) {
  const now = ref(new Date())
  const timer = setInterval(() => (now.value = new Date()), interval)
  onBeforeUnmount(() => clearInterval(timer))
  return now
}
