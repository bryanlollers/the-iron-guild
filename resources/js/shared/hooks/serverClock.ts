import { useSyncExternalStore } from 'react'

let anchor: { epoch: number; monotonic: number } | undefined
let snapshot = 0
let interval: number | undefined
const listeners = new Set<() => void>()

export function serverNow() {
  return anchor ? anchor.epoch + performance.now() - anchor.monotonic : 0
}

function publish() {
  snapshot = serverNow()
  listeners.forEach((listener) => listener())
}

export function syncServerClock(timestamp: string | null) {
  const epoch = timestamp === null ? NaN : Date.parse(timestamp)
  if (!Number.isFinite(epoch) || (anchor && epoch < anchor.epoch)) return
  anchor = { epoch, monotonic: performance.now() }
  publish()
}

function subscribe(listener: () => void) {
  if (listeners.size === 0) snapshot = serverNow()
  listeners.add(listener)
  if (interval === undefined) interval = window.setInterval(publish, 1000)
  return () => {
    listeners.delete(listener)
    if (listeners.size === 0) {
      window.clearInterval(interval)
      interval = undefined
    }
  }
}

const ignore = () => () => {}

export function useServerClock(active = true) {
  return useSyncExternalStore(active ? subscribe : ignore, () => snapshot)
}

export function useDeadlineClock(deadlines: number[]) {
  const active = deadlines.some((deadline) => deadline > serverNow())
  const now = useServerClock(active)
  return active ? now : serverNow()
}
