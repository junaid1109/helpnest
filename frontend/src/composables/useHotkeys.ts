import { onBeforeUnmount, onMounted } from 'vue'

export type HotkeyMap = Record<string, (event: KeyboardEvent) => void>

/** True when the user is typing somewhere, so single-letter shortcuts must stay out of the way. */
export function isTyping(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) return false
  if (target.isContentEditable) return true
  const tag = target.tagName
  if (tag === 'TEXTAREA' || tag === 'SELECT') return true
  if (tag !== 'INPUT') return false
  const type = (target as HTMLInputElement).type
  return !['checkbox', 'radio', 'button', 'submit'].includes(type)
}

/**
 * Single-key shortcuts for a page. Keys are matched on `event.key` ("j", "Enter", "?", "/").
 * Shortcuts never fire while typing, or when Ctrl, Cmd or Alt is held, so browser shortcuts
 * keep working.
 */
export function useHotkeys(map: HotkeyMap) {
  function onKeydown(event: KeyboardEvent) {
    if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) return
    if (isTyping(event.target)) return

    const handler = map[event.key]
    if (handler) {
      event.preventDefault()
      handler(event)
    }
  }

  onMounted(() => window.addEventListener('keydown', onKeydown))
  onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
}
