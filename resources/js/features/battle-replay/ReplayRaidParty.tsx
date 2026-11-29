import { panelClass } from '../../shared/components/guildUi'
import { ReplayPartyMember } from './ReplayPartyMember'
import type { ReplayCombatant, ReplayFrame } from './replayTimeline'

interface ReplayRaidPartyProps {
  party: number
  fighters: ReplayCombatant[]
  frame: ReplayFrame
}

export function ReplayRaidParty({ party, fighters, frame }: ReplayRaidPartyProps) {
  return (
    <fieldset className={panelClass + ' w-full min-w-0 !p-1'}>
      <legend className="px-2 font-serif text-sm font-semibold">Party {party}</legend>

      <ol aria-label={'Party ' + party + ' slot order'}>
        {fighters.map((fighter) => (
          <ReplayPartyMember key={fighter.id} fighter={fighter} frame={frame} />
        ))}
      </ol>
    </fieldset>
  )
}
