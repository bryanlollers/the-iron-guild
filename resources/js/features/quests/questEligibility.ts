import { recoveryDeadline } from '../adventurers/AdventurerRecovery'
import type { Party } from '../parties/partyApi'
import type { Quest } from './questApi'

export function isRecovering(party: Party, now: number): boolean {
  return party.members.some((member) => recoveryDeadline(member) > now)
}

export function isAway(party: Party): boolean {
  return party.locked || party.members.some((member) => member.busy)
}

export function hallLocked(quest: Quest, hallLevel: number): boolean {
  return hallLevel < quest.required_hall_level
}

/** The server's reason this saved lineup cannot be dispatched to the encounter, if any. */
export function lineupIssue(party: Party, quest: Quest): string | undefined {
  if (quest.raid_size === undefined) return undefined
  const issue = quest.party_issues?.[party.id]
  return issue === undefined
    ? 'Lineup eligibility has not been assessed. Close and reopen this dialog to check again.'
    : (issue ?? undefined)
}
