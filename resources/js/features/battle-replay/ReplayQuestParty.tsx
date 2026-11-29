import { ReplayFighter } from './ReplayFighter'
import type { ReplayCombatant, ReplayFrame } from './replayTimeline'

interface ReplayQuestPartyProps {
  fighters: ReplayCombatant[]
  frame: ReplayFrame
}

const questColumns: Record<number, string> = {
  1: 'grid-cols-1',
  2: 'grid-cols-1 sm:grid-cols-2',
  3: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3',
  4: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
}

export function ReplayQuestParty({ fighters, frame }: ReplayQuestPartyProps) {
  const columns = questColumns[fighters.length] ?? 'grid-cols-1'

  return (
    <ol className={'grid w-full min-w-0 gap-3 ' + columns} aria-label="Quest party slot order">
      {fighters.map((fighter) => (
        <ReplayFighter key={fighter.id} fighter={fighter} frame={frame} />
      ))}
    </ol>
  )
}
