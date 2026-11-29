import { formatCountdown } from '../../shared/utils/formatLabels'
import { useDeadlineClock } from '../../shared/hooks/serverClock'

type Recovery = { recovering_until: string | null }

export function recoveryDeadline(member: Recovery) {
  return member.recovering_until ? Date.parse(member.recovering_until) : 0
}

function RecoveryStatus({ member }: { member: Recovery }) {
  return <TimedStatusText deadline={recoveryDeadline(member)} label="Recovering" timerLabel="Recovery time remaining" />
}

function TimedStatusText({ deadline, label, timerLabel }: { deadline: number; label: string; timerLabel: string }) {
  const now = useDeadlineClock([deadline])
  const seconds = Math.ceil((deadline - now) / 1000)
  if (!(seconds > 0)) return null

  return (
    <span className="mt-2 inline-block text-xs font-semibold availability-status">
      {label}{' '}
      <span role="timer" aria-label={timerLabel} className="tabular-nums">
        {formatCountdown(seconds)} remaining
      </span>
    </span>
  )
}

export function AdventurerStatus({ member }: { member: Recovery & { busy: boolean } }) {
  if (member.busy) {
    return <span className="mt-2 inline-block text-xs font-semibold availability-status">On Expedition</span>
  }
  return <RecoveryStatus member={member} />
}
