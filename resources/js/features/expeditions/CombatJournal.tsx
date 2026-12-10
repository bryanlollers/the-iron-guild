import { formatGoldInText } from '../../shared/utils/goldFormat'
import { useMemo } from 'react'
import { EquipmentTooltip, equipmentDisplayName } from '../equipment/EquipmentTooltip'
import type { ExpeditionJournal, JournalEvent } from './expeditionApi'
import { panelClass } from '../../shared/components/guildUi'
import { raidPhaseLabel } from '../combat/raidPhaseLabel'
import { journalLines } from './journalEvents'
import { readBattle } from './journalStatistics'
import { LaneJournal } from './LaneJournal'
import { JournalReplayControls } from './JournalReplayControls'

const adventurerColor = 'font-semibold text-amber-200'
const damageColor = 'font-semibold tabular-nums text-[maroon]'
const healingColor = 'font-semibold text-emerald-300'

function highlightCombatText(text: string, names: string[]) {
  const escapedNames = [...new Set(names)]
    .sort((first, second) => second.length - first.length)
    .map((name) => name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))
  const namesPattern = escapedNames.length ? '|(?<adventurer>' + escapedNames.join('|') + ')' : ''
  const tokens = new RegExp(
    '(?<![\\p{L}\\p{M}\\p{N}])(?:(?<damage>\\d+)(?= damage\\b)|(?<healing>(?<=restoring )\\d+)(?= HP\\b)' +
      namesPattern +
      ')(?![\\p{L}\\p{M}\\p{N}])',
    'gu',
  )
  const parts = []
  let position = 0
  for (const match of text.matchAll(tokens)) {
    parts.push(text.slice(position, match.index))
    const color = match.groups?.adventurer ? adventurerColor : match.groups?.damage ? damageColor : healingColor
    parts.push(
      <span key={match.index} className={color}>
        {match[0]}
      </span>,
    )
    position = match.index + match[0].length
  }
  parts.push(text.slice(position))
  return parts
}

export function CombatJournal({ journal }: { journal: ExpeditionJournal }) {
  const { members, waves, closingBlow } = useMemo(() => readBattle(journal), [journal])
  const fallen = members.filter((member) => !member.ambiguous && member.hp === 0)
  const survivors = members.filter((member) => !member.ambiguous && member.hp > 0)
  const unknown = members.length - fallen.length - survivors.length
  const rounds = waves.reduce((total, wave) => total + wave.round, 0)
  const period = journal.combat_model === 'turn-based' ? 'turn' : 'round'
  const periodLabel = period === 'turn' ? 'Turn' : 'Round'
  const loot = journal.rewards.loot
  const outcome = journal.outcome === 'victory' ? 'Victory' : 'Defeat'
  const summary =
    outcome +
    ' · ' +
    rounds +
    ' combat ' +
    period +
    (rounds === 1 ? '' : 's') +
    ' · ' +
    survivors.length +
    ' survived · ' +
    fallen.length +
    ' fallen' +
    (unknown > 0 ? ' · ' + unknown + ' unknown' : '')
  const lastWave = waves.at(-1)
  const raidPhaseCount = journal.combatants.waves?.length
  const waveNotes = waves.map((wave, index) => {
    const phase = raidPhaseCount ? raidPhaseLabel(index, raidPhaseCount) : 'Battle'
    return (
      phase +
      ' · ' +
      wave.round +
      ' ' +
      period +
      (wave.round === 1 ? '' : 's') +
      (wave.enrage === null
        ? ''
        : ' · Enrage at ' +
          period +
          ' ' +
          wave.enrage +
          ' · ' +
          wave.pulses.size +
          ' pulse ' +
          period +
          (wave.pulses.size === 1 ? '' : 's') +
          ' · ' +
          wave.pulseHp +
          ' HP lost to pulses')
    )
  })

  function eventText(event: JournalEvent) {
    if (event.kind === 'wave' && raidPhaseCount) {
      return event.text.replace(/^Wave (\d+):/, (_, number) => raidPhaseLabel(Number(number) - 1, raidPhaseCount) + ':')
    }
    const text = event.kind === 'rewards' ? formatGoldInText(event.text) : event.text
    const index = event.kind === 'rewards' && loot ? text.indexOf(' gold and ' + loot.name) : -1
    if (index < 0 || !loot) {
      if (event.kind === 'rewards') return text
      const names = [
        [event.actor, event.actor_ally],
        [event.target, event.target_ally],
      ].flatMap(([name, ally]) =>
        typeof name === 'string' &&
        (ally === true || (ally === undefined && members.some((member) => !member.ambiguous && member.name === name)))
          ? [name]
          : [],
      )
      return highlightCombatText(text, names)
    }
    const start = index + ' gold and '.length
    return (
      <>
        {text.slice(0, start)}
        {loot.equipment ? <EquipmentTooltip item={loot.equipment} inline /> : equipmentDisplayName(loot.name)}
        {text.slice(start + loot.name.length)}
      </>
    )
  }

  return (
    <>
      <section className={panelClass}>
        <h2 className="panel-heading">Battle Recap</h2>
        <p className="mt-2 font-semibold text-amber-100">{summary}</p>
        {journal.outcome === 'victory' && closingBlow?.actor && closingBlow.target && (
          <p className="mt-1 text-stone-300">
            {closingBlow.actor} defeated {closingBlow.target} to finish the encounter.
            {!!lastWave?.pulses.size && ' The party held through enrage.'}
          </p>
        )}
        {journal.outcome === 'defeat' && unknown === 0 && (
          <p className="mt-1 text-stone-300">
            {survivors.length > 0
              ? 'The battle ended with adventurers still standing and the encounter uncleared.'
              : 'The entire lineup fell' +
                (closingBlow?.actor ? '. The final blow came from ' + closingBlow.actor : '') +
                '.'}
            {!!lastWave?.pulses.size && ' The party faced escalating enrage.'}
          </p>
        )}
        <ul className="panel-divided-list parchment-inset mt-3">
          {waveNotes.map((note) => (
            <li key={note} className="py-2">
              {note}
            </li>
          ))}
        </ul>
        <div className="mt-3 overflow-x-auto">
          <table className="w-full text-left text-sm">
            <caption className="mb-2 text-left font-semibold">Party Performance</caption>
            <thead>
              <tr className="text-stone-300">
                {['Adventurer', 'Final HP', 'Damage Dealt', 'HP Lost', 'Healing'].map((label) => (
                  <th key={label} scope="col" className="px-2 py-2">
                    {label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-stone-500/30">
              {members.map((member, index) => (
                <tr key={index}>
                  <th scope="row" className="px-2 py-2 font-medium">
                    {member.name}
                  </th>
                  {member.ambiguous ? (
                    <td colSpan={4} className="px-2 py-2">
                      Uncertain attribution in this older journal
                    </td>
                  ) : (
                    <>
                      <td className="whitespace-nowrap px-2 py-2">
                        {member.hp === 0 ? 'Fallen' : member.hp + ' / ' + member.maxHp}
                      </td>
                      {[member.damage, member.taken, member.healing].map((value, position) => (
                        <td key={position} className="px-2 py-2 tabular-nums">
                          {value}
                        </td>
                      ))}
                    </>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p className="mt-2 text-sm text-stone-300">Damage and healing count actual HP changes.</p>
      </section>
      <section className={panelClass}>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="panel-heading">Combat Journal</h2>

          {journal.replay_available && (
            <JournalReplayControls
              expeditionId={journal.expedition_id}
              adventurerCount={journal.combatants.allies.length}
            />
          )}
        </div>
        {journal.battle_waves?.length ? (
          <LaneJournal
            events={journal.events}
            waves={journal.battle_waves}
            eventText={eventText}
            siege={journal.rewards.cleared_waves !== undefined}
          />
        ) : (
          <ol className="panel-divided-list parchment-inset mt-3">
            {journalLines(journal.events).map((event) => (
              <li key={event.sequence} className="flex gap-3 py-3 text-sm">
                {event.round !== null && (
                  <span className="shrink-0 text-stone-400">
                    {periodLabel} {event.round}
                  </span>
                )}
                <span className="min-w-0 break-words font-story leading-snug">{eventText(event)}</span>
              </li>
            ))}
          </ol>
        )}
      </section>
    </>
  )
}
