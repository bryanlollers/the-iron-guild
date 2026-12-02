import { request } from '../../shared/api/api'
import type { ClassCode, CombatProfile, Trait } from '../combat/combatProfile'
import type { Item } from '../inventory/inventoryApi'

export interface Adventurer {
  id: string
  name: string
  class_code: ClassCode
  special_recruit: boolean
  xp: number
  level: number
  next_level_xp: number | null
  level_cap: number
  combat_profile: CombatProfile
  combat_power: number
  /** HP adjusted for mitigation, from the server; used to compare frontline durability. */
  durability: number
  party_role_scores: { healing: number; damage: number }
  recovering_until: string | null
  traits: Trait[]
  busy: boolean
  equipment: Item[]
}

export const adventurerApi = {
  roster: (signal?: AbortSignal) =>
    request<Adventurer[]>('/adventurers?per_page=100', 'GET', undefined, false, { signal }),
  adventurer: (id: string, signal?: AbortSignal) =>
    request<Adventurer>('/adventurers/' + id, 'GET', undefined, false, { signal }),
  dismissAdventurer: (id: string, confirmation: string) =>
    request<void>('/adventurers/' + id, 'DELETE', { confirmation }),
}
