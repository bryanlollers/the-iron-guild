import type { ReactNode } from 'react'
import type { JournalBattleWave, JournalEvent } from './expeditionApi'
import { journalLines } from './journalEvents'

const adventurerColor = 'font-semibold text-amber-200'

export function LaneJournal({
  events,
  waves,
  eventText,
  siege,
}: {
  events: JournalEvent[]
  waves: JournalBattleWave[]
  eventText: (event: JournalEvent) => ReactNode
  siege: boolean
}) {
  const entries = new Map<number, JournalEvent[]>()
  const briefing: JournalEvent[] = []
  const closing: JournalEvent[] = []
  let waveNumber = events.some((event) => event.kind === 'wave') ? 0 : 1

  for (const event of journalLines(events)) {
    if (event.kind === 'briefing') briefing.push(event)
    else if (event.kind === 'outcome' || event.kind === 'rewards') closing.push(event)
    else {
      if (event.kind === 'wave') waveNumber++
      const current = entries.get(waveNumber) ?? []
      current.push(event)
      entries.set(waveNumber, current)
    }
  }

  const renderEntry = (event: JournalEvent, showTurn = false, targetLane?: string) => (
    <li key={event.sequence} className="flex flex-wrap items-baseline gap-x-3 gap-y-1 py-2 text-sm">
      {showTurn && event.round !== null && <span className="text-stone-400">Turn {event.round}</span>}
      <span className="min-w-0 break-words font-story leading-snug">{eventText(event)}</span>
      {targetLane && <span className="text-stone-400">Target in {targetLane}</span>}
    </li>
  )

  return (
    <div className="mt-3 space-y-4">
      {!!briefing.length && (
        <ol className="panel-divided-list parchment-inset">{briefing.map((event) => renderEntry(event))}</ol>
      )}
      {waves.map((wave) => {
        const waveEntries = entries.get(wave.number) ?? []
        const heading = waveEntries.find((event) => event.kind === 'wave')
        const assignments = new Map(
          wave.lanes.flatMap((lane) => lane.combatants.map((combatant) => [combatant.id, lane] as const)),
        )
        const laneEntries = new Map<number, Map<number | null, { event: JournalEvent; targetLane?: string }[]>>()
        const notes: JournalEvent[] = []
        const laneFor = (ally?: boolean, slot?: number) =>
          ally === undefined || slot === undefined
            ? undefined
            : assignments.get(ally ? 'ally:' + slot : 'enemy:' + wave.number + ':' + slot)

        for (const event of waveEntries) {
          if (event.kind === 'wave' || (!siege && event.kind === 'stage' && event.lane !== undefined)) continue
          const actor = laneFor(event.actor_ally, event.actor_slot)
          const target = laneFor(event.target_ally, event.target_slot)
          const explicitLane = event.lane
          const lane =
            explicitLane === undefined
              ? (actor ?? target)
              : wave.lanes.find(({ number }) => number - 1 === explicitLane)
          if (event.kind === 'enrage' || !lane) {
            notes.push(
              event.kind === 'stage' && wave.objective ? { ...event, round: wave.objective.cleared_on } : event,
            )
            continue
          }
          const turns =
            laneEntries.get(lane.number) ?? new Map<number | null, { event: JournalEvent; targetLane?: string }[]>()
          const turn = turns.get(event.round) ?? []
          const line =
            event.kind === 'opening_skill' && explicitLane !== undefined
              ? { ...event, text: event.text.replace(/^Lane \d+: /, '') }
              : event
          turn.push({ event: line, targetLane: !siege && target && target !== lane ? target.name : undefined })
          turns.set(event.round, turn)
          laneEntries.set(lane.number, turns)
        }

        return (
          <section key={wave.number} className="space-y-3">
            {heading && (
              <h3 className="font-semibold text-amber-100">
                {eventText({ ...heading, text: heading.text.replace(/\.$/, '') })}
              </h3>
            )}
            {(notes.length > 0 || wave.objective) && (
              <ul className="panel-divided-list parchment-inset">
                {notes.map((event) => renderEntry(event, true))}
                {wave.objective && !notes.some((event) => event.kind === 'stage') && (
                  <li className="py-2 text-sm">
                    {wave.lanes.find((lane) => lane.number === wave.objective?.lane)?.name} objective{' '}
                    {wave.objective.met ? 'met' : 'missed'} · Deadline Turn {wave.objective.deadline}
                  </li>
                )}
              </ul>
            )}
            {wave.lanes.map((lane) => (
              <section key={lane.number} className="parchment-inset space-y-2 py-3">
                <h4 className="px-3 font-semibold text-amber-100">
                  {lane.name}
                  {lane.result && (
                    <span className="ml-2 text-sm font-normal text-stone-300">
                      · {lane.result.cleared ? 'Cleared' : 'Failed'} on Turn {lane.result.turn}
                    </span>
                  )}
                </h4>
                <dl className="space-y-1 px-3 text-sm">
                  {(['ally', 'enemy'] as const).map((side) => (
                    <div key={side} className="flex flex-wrap gap-x-2">
                      <dt className="font-semibold text-stone-300">{side === 'ally' ? 'Party' : 'Enemies'}</dt>
                      <dd className={side === 'ally' ? adventurerColor : ''}>
                        {lane.combatants
                          .filter((combatant) => combatant.side === side)
                          .map(({ name }) => name)
                          .join(', ')}
                      </dd>
                    </div>
                  ))}
                </dl>
                {[...(laneEntries.get(lane.number) ?? [])].map(([turn, lines]) => (
                  <div key={turn ?? 'untimed'} className="border-t border-stone-500/30 pt-2">
                    {turn !== null && <h5 className="px-3 text-sm font-semibold text-stone-300">Turn {turn}</h5>}
                    <ol className="divide-y divide-stone-500/20 [&>li]:px-3">
                      {lines.map(({ event, targetLane }) => renderEntry(event, false, targetLane))}
                    </ol>
                  </div>
                ))}
              </section>
            ))}
          </section>
        )
      })}
      {!!closing.length && (
        <ol className="panel-divided-list parchment-inset">{closing.map((event) => renderEntry(event))}</ol>
      )}
    </div>
  )
}
