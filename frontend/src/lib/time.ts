/** How long ago something happened, the short way: "5m ago", "3h ago", "2d ago". */
export function since(date: string, now: number = Date.now()) {
  const minutes = Math.round((now - new Date(date).getTime()) / 60_000)
  if (minutes < 60) return `${Math.max(minutes, 1)}m ago`
  const hours = Math.round(minutes / 60)
  if (hours < 24) return `${hours}h ago`
  return `${Math.round(hours / 24)}d ago`
}
