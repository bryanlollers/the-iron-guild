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
  recovering_until: string | null
  traits: Trait[]
  busy: boolean
  equipment: Item[]
}

export const adventurerApi = {
  roster: () => request<Adventurer[]>('/adventurers?per_page=100'),
  adventurer: (id: string) => request<Adventurer>('/adventurers/' + id),
  dismissAdventurer: (id: string, confirmation: string) =>
    request<void>('/adventurers/' + id, 'DELETE', { confirmation }),
}
