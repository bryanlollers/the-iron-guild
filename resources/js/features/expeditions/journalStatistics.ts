import type { ExpeditionJournal, JournalEvent } from './expeditionApi'

export function readBattle(journal: ExpeditionJournal) {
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
