import { request } from '../../shared/api/api'
import type { ClassCode } from '../combat/combatProfile'
import type { FormationType } from '../combat/formations'

export interface FormationMember {
  slot: number
  name: string
  class_code: ClassCode | null
  level: number | null
  combat_power: number | null
}

export type PartyKind = 'quest' | 'raid' | 'siege'

export interface LineupStructure {
  slots_per_party: number
  party_counts: Record<PartyKind, number>
}

export interface Party {
  kind: PartyKind
  formation_type: FormationType
  second_formation_type: FormationType | null
  siege_formations?: FormationType[]
  id: string
  name: string
  locked: boolean
  total_combat_power: number
  members: {
    slot: number
    adventurer_id: string
    name: string
    class_code: ClassCode
    level: number
    combat_power: number
    recovering_until: string | null
    busy: boolean
  }[]
}

export interface PartyInput {
  kind?: PartyKind
  formation_type?: FormationType
  second_formation_type?: FormationType
  first_party_size?: number
  name: string
  member_ids?: string[]
  siege_parties?: { formation_type: FormationType; member_ids: string[] }[]
}

export const partyApi = {
  parties: (cursor?: string, kind: PartyKind = 'quest', signal?: AbortSignal) =>
    request<Party[]>(
      '/parties?kind=' + kind + (cursor ? '&cursor=' + encodeURIComponent(cursor) : ''),
      'GET',
      undefined,
      true,
      { signal },
    ),
  party: (id: string, signal?: AbortSignal) => request<Party>('/parties/' + id, 'GET', undefined, false, { signal }),
  createParty: (input: PartyInput) => request<Party>('/parties', 'POST', input),
  updateParty: (id: string, input: PartyInput) => request<Party>('/parties/' + id, 'PUT', input),
  deleteParty: (id: string) => request<void>('/parties/' + id, 'DELETE'),
}
