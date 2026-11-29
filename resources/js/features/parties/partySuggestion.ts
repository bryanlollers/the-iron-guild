import type { Adventurer } from '../adventurers/adventurerApi'
import type { FormationType } from './partyApi'

type Role = 'frontline' | 'healing' | 'damage' | 'secondFrontline'
type Suggestion = { member: Adventurer; reason: string } | null
const damageReason = 'Damage contribution'
const assaultReason = 'Damage for Assault’s strongest Attack bonus'

function score(member: Adventurer, role: Role) {
  const stats = member.combat_profile.derived
  const hp = stats.max_hp ?? 0
  if (role === 'frontline' || role === 'secondFrontline') {
    const mitigation = 1 + ((stats.defense ?? 0) + (stats.magic_defense ?? 0)) / (2 * (24 + member.level))
    return (hp * mitigation) / (1 - Math.min(90, stats.damage_reduction ?? 0) / 100)
  }
  if (role === 'healing') {
    return (stats.healing ?? 0) * (1 + (stats.healing_done ?? 0) / 100)
  }
  return (
    (stats.attack ?? 0) *
    (1 + (stats.damage_boost ?? 0) / 100) *
    (1 + ((stats.crit ?? 0) * (stats.crit_damage ?? 0)) / 10000)
  )
}

export function suggestParty(
  roster: Adventurer[],
  slots: string[],
  formation: FormationType,
  questPartyMembers: ReadonlySet<string>,
  allowShared: boolean,
  now: number,
): Suggestion[] {
  const result: Suggestion[] = slots.map((id) => {
    const member = roster.find((candidate) => candidate.id === id)
    return member ? { member, reason: 'Already selected' } : null
  })
  const available = roster.filter(
    (member) =>
      (allowShared || !questPartyMembers.has(member.id)) &&
      !slots.includes(member.id) &&
      !member.busy &&
      (!member.recovering_until || Date.parse(member.recovering_until) <= now),
  )
  const open = slots.flatMap((id, index) => (id ? [] : [index])).slice(0, available.length)
  const members = () => result.flatMap((entry) => (entry ? [entry.member] : []))

  function choose(
    index: number,
    role: Role,
    reason: string,
    eligible: (member: Adventurer) => boolean = () => true,
    weight: (member: Adventurer) => number = () => 1,
  ) {
    const match = available
      .filter(eligible)
      .sort(
        (a, b) =>
          score(b, role) * weight(b) - score(a, role) * weight(a) ||
          b.combat_power - a.combat_power ||
          a.id.localeCompare(b.id, 'en', { numeric: true }),
      )[0]
    if (!match) return false

    result[index] = { member: match, reason }
    available.splice(available.indexOf(match), 1)
    open.splice(open.indexOf(index), 1)
    return true
  }

  if (open.length && !members().some((member) => member.class_code === 'warrior')) {
    choose(open[0], 'frontline', 'Durable frontline and Taunt', (member) => member.class_code === 'warrior')
  }
  if (open.length && !members().some((member) => member.class_code === 'cleric')) {
    const reservedSlot = formation === 'assault' ? 3 : formation === 'shield_wall' ? 1 : -1
    const healingSlot = open.find((index) => index !== reservedSlot) ?? open[0]
    choose(healingSlot, 'healing', 'Healing and barriers', (member) => member.class_code === 'cleric')
  }
  if (formation === 'shield_wall' && open.includes(1)) {
    choose(1, 'secondFrontline', 'Durability for Shield Wall’s second slot')
  }

  const damageSlots =
    formation === 'assault' && open.includes(3) ? [3, ...open.filter((index) => index !== 3)] : [...open]
  for (const index of damageSlots) {
    const covered = new Set(
      members()
        .filter((member) => member.class_code === 'ranger' || member.class_code === 'mage')
        .map((member) => member.combat_profile.damage_type),
    )
    const tauntSlot = result.findIndex((entry) => entry?.member.class_code === 'warrior')
    const preservesTaunt = (member: Adventurer) => tauntSlot < 0 || index > tauntSlot || member.class_code !== 'warrior'
    const assaultSlot = index === 3 && formation === 'assault'
    const reason = assaultSlot ? assaultReason : damageReason
    const diversityWeight = (member: Adventurer) =>
      !assaultSlot &&
      (member.class_code === 'ranger' || member.class_code === 'mage') &&
      !covered.has(member.combat_profile.damage_type)
        ? 1.1
        : 1
    if (!choose(index, 'damage', reason, preservesTaunt, diversityWeight)) {
      choose(index, 'damage', reason)
    }
  }

  const assaultPick = result[3]
  if (assaultPick?.reason === assaultReason && assaultPick.member.class_code !== 'warrior') {
    const stronger = result
      .flatMap((entry, index) =>
        entry?.reason === damageReason &&
        entry.member.class_code !== 'warrior' &&
        score(entry.member, 'damage') > score(assaultPick.member, 'damage')
          ? [{ entry, index }]
          : [],
      )
      .sort((a, b) => score(b.entry.member, 'damage') - score(a.entry.member, 'damage'))[0]
    if (stronger) {
      result[3] = { member: stronger.entry.member, reason: assaultReason }
      result[stronger.index] = { member: assaultPick.member, reason: damageReason }
    }
  }

  return result
}
