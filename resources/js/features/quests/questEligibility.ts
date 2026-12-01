import { recoveryDeadline } from '../adventurers/AdventurerRecovery'
import type { Party } from '../parties/partyApi'
import type { Quest } from './questApi'

export function memberCount(quest: Quest): number {
  return quest.raid_size ?? 4
}

export function isRecovering(party: Party, now: number): boolean {
  return party.members.some((member) => recoveryDeadline(member) > now)
}

export function isAway(party: Party): boolean {
  return party.locked || party.members.some((member) => member.busy)
}

export function hallLocked(quest: Quest, hallLevel: number): boolean {
  return hallLevel < quest.required_hall_level
}

export function meetsRequirements(party: Party, quest: Quest, mode: 'quests' | 'raids' | 'siege'): boolean {
  if (mode === 'quests') return true

  if (
    party.members.length !== memberCount(quest) ||
    !party.members.every((member) => member.level >= quest.suggested_level)
  ) {
    return false
  }

  return mode === 'siege'
    ? party.kind === 'siege' && party.siege_formations?.length === 6
    : (party.second_formation_type != null) === (quest.raid_size === 8)
}
