

export const rankLabel = (rank: number) => ['I', 'II', 'III'][rank - 1]

export function formatCountdown(seconds: number) {
  const remaining = Math.max(0, Math.floor(seconds))
  const minutes = Math.floor(remaining / 60)
  const hours = Math.floor(minutes / 60)
  const days = Math.floor(hours / 24)
  const countdown = [hours % 24, minutes % 60, remaining % 60]
    .map((part) => String(part).padStart(2, '0')).join(':')
  return days ? days + 'd ' + countdown : countdown
}
