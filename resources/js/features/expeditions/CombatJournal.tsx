import { formatGoldInText } from '../../shared/utils/goldFormat'
import { useMemo, type ReactNode } from 'react'
import { EquipmentTooltip, equipmentDisplayName } from '../inventory/EquipmentTooltip'
import type { ExpeditionJournal, JournalBattleWave, JournalEvent } from './expeditionApi'
import { buttonClass, panelClass } from '../../shared/components/guildUi'
import { raidPhaseLabel } from '../combat/raidPhaseLabel'

const damageEvents = ['attack', 'critical', 'enrage_pulse']
const skillResults = ['attack', 'critical', 'heal', 'miss']
const defensiveSkills = ['Guard', 'Stand Together', 'Sanctuary']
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

function actionText(event: JournalEvent, skill?: JournalEvent) {
  if (event.hp_before === null || event.hp_after === null) return event.text
  const change = event.hp_after - event.hp_before
  const cast = skill?.text.replace(/\.$/, '')
  if (cast && event.kind === 'miss') return cast + ', but ' + event.target + ' avoids the attack.'
  if (cast && event.kind === 'heal' && change === 0) return cast + ', restoring 0 HP to ' + event.target + '.'
  if (event.kind === 'heal' && change > 0) {
    const transition = '. HP rises from ' + event.hp_before + ' to ' + event.hp_after + '.'
    return cast
      ? cast + ', restoring ' + change + ' HP to ' + event.target + transition
      : event.text.replace(transition, ', restoring ' + change + ' HP' + transition)
  }
  if (damageEvents.includes(event.kind)) {
    const transition = '. HP falls from ' + event.hp_before + ' to ' + event.hp_after + '.'
    const damage = Math.max(0, -change) + ' damage'
    if (cast) {
      const blocked = event.blocked_damage ? ' ' + event.target + ' blocks ' + event.blocked_damage + ' damage.' : ''
      return (
        cast +
        ' on ' +
        event.target +
        ', dealing ' +
        damage +
        (event.kind === 'critical' ? ' (critical)' : '') +
        transition +
        blocked
      )
    }
    return event.text.replace(transition, ' for ' + damage + transition)
  }
  return event.text
}

function journalLines(events: JournalEvent[]) {
  const lines: JournalEvent[] = []
  for (let index = 0; index < events.length; index++) {
    const event = events[index]
    const next = events[index + 1]
    const skill = event.move ?? event.text.slice((event.actor?.length ?? 0) + ' uses '.length).split(' for ')[0]
    if (
      event.kind === 'skill' &&
      / for \d+ MP\.$/.test(event.text) &&
      !defensiveSkills.includes(skill) &&
      next &&
      skillResults.includes(next.kind) &&
      next.round === event.round &&
      next.actor === event.actor &&
      next.target === event.target &&
      next.actor_slot === event.actor_slot &&
      next.target_slot === event.target_slot &&
      next.actor_ally === event.actor_ally &&
      next.target_ally === event.target_ally
    ) {
      const scaling = event.scaling
        ? {
            execute: ' Finishing damage bonus.',
            single_target: ' Single-target damage bonus.',
            two_targets: ' Two-target damage bonus.',
          }[event.scaling]
        : ''
      lines.push({ ...event, text: actionText(next, event) + scaling })
      index++
    } else {
      lines.push({ ...event, text: actionText(event) })
    }
  }
  return lines
}

function LaneJournal({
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

function readBattle(journal: ExpeditionJournal) {
  const allyNames = journal.combatants.allies.map((ally) => ally.name)
  const enemies = journal.combatants.waves ?? [journal.combatants.enemies ?? []]
  const members = journal.combatants.allies.map((ally) => ({
    name: ally.name,
    hp: ally.max_hp ?? 0,
    maxHp: ally.max_hp ?? 0,
    damage: 0,
    taken: 0,
    healing: 0,
    ambiguous: false,
  }))
  const waves: { round: number; enrage: number | null; pulses: Set<number>; pulseHp: number }[] = []
  if (!journal.combatants.waves) waves.push({ round: 0, enrage: null, pulses: new Set(), pulseHp: 0 })
  let closingBlow: JournalEvent | undefined

  for (const event of journal.events) {
    if (event.kind === 'wave') waves.push({ round: 0, enrage: null, pulses: new Set(), pulseHp: 0 })
    const wave = waves.length
    const phase = waves.at(-1)
    if (phase && event.round !== null) {
      phase.round = Math.max(phase.round, event.round)
      if (event.kind === 'enrage') phase.enrage = event.round
      if (event.kind === 'enrage_pulse') phase.pulses.add(event.round)
    }
    if (event.kind === 'defeat') closingBlow = event

    if (event.hp_before === null || event.hp_after === null) continue
    const findAlly = (name: string | null, ally?: boolean, slot?: number) => {
      if (ally !== undefined) return ally && slot !== undefined ? members[slot - 1] : undefined
      const member = members[allyNames.indexOf(name ?? '')]
      const opponents = enemies[wave - 1] ?? []
      if (
        member &&
        opponents.some((enemy, index) => enemy.name === name || enemy.name + ' (slot ' + (index + 1) + ')' === name)
      ) {
        member.ambiguous = true
        return undefined
      }
      return member
    }
    const actor = findAlly(event.actor, event.actor_ally, event.actor_slot)
    const target = findAlly(event.target, event.target_ally, event.target_slot)
    const change = event.hp_after - event.hp_before
    if (phase && event.kind === 'enrage_pulse') phase.pulseHp += Math.max(0, -change)
    if (target && ['attack', 'critical', 'heal', 'enrage_pulse', 'defeat'].includes(event.kind)) {
      target.hp = event.hp_after
      target.taken += Math.max(0, -change)
    }
    if (actor && ['attack', 'critical'].includes(event.kind)) actor.damage += Math.max(0, -change)
    if (actor && event.kind === 'heal') actor.healing += Math.max(0, change)
  }

  return { members, waves, closingBlow }
}

function getReplayWindowSize(adventurerCount: number) {
  const partyCount = Math.ceil(adventurerCount / 4)

  if (partyCount === 1) {
    return { width: 900, height: 700 }
  }

  if (partyCount === 2) {
    return { width: 1200, height: 800 }
  }

  return { width: 1440, height: 900 }
}

export function CombatJournal({ journal }: { journal: ExpeditionJournal }) {
  const replayPath = '/expeditions/' + journal.expedition_id + '/replay'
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
            <div className="flex flex-wrap gap-2">
              <a
                href={replayPath + '?opened=journal'}
                target="_blank"
                rel="noopener"
                className={buttonClass}
                onClick={(event) => {
                  if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return

                  const {
                    availWidth,
                    availHeight,
                    availLeft = 0,
                    availTop = 0,
                  } = window.screen as Screen & {
                    availLeft?: number
                    availTop?: number
                  }

                  const size = getReplayWindowSize(journal.combatants.allies.length)

                  const width = Math.min(size.width, availWidth)
                  const height = Math.min(size.height, availHeight)

                  const left = Math.round(availLeft + (availWidth - width) / 2)
                  const top = Math.round(availTop + (availHeight - height) / 2)

                  const features = [
                    'popup=yes',
                    `width=${width}`,
                    `height=${height}`,
                    `left=${left}`,
                    `top=${top}`,
                    'resizable=no',
                    'scrollbars=yes',
                    'toolbar=no',
                    'menubar=no',
                    'location=no',
                    'status=no',
                  ].join(',')

                  const popup = window.open('about:blank', '_blank', features)

                  if (!popup) return

                  event.preventDefault()
                  popup.opener = null
                  popup.location.replace(event.currentTarget.href)
                }}
              >
                Watch Replay
              </a>
              <a className={buttonClass} href={'/api/v1' + replayPath}>
                Download Replay JSON
              </a>
            </div>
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
