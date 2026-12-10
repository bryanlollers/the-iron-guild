import { request } from '../../shared/api/api'
import type { EquipmentTooltipItem } from '../equipment/equipmentTypes'

export type RaidPressure = 'cleric_stun' | 'magic_immunity' | 'physical_immunity' | 'damage_resistance'

export interface Quest {
  code: string
  title: string
  briefing: string
  duration_seconds: number
  suggested_level: number
  required_hall_level: number
  victory_gold: number
  net_victory_gold: number
  victory_xp_per_member: number
  waves?: string[][]
  raid_size?: number
  lane_plan?: {
    lanes: [string, string]
    waves: [string, string]
    pressure: [[boolean, boolean], [boolean, boolean]]
    additional_pressures?: [RaidPressure, RaidPressure]
    objective: {
      lane: 0 | 1
      deadline: number
      failure: string
      penalty: string
      amount: number
    }
  }
  enrage_round?: number | null
  enrage_initial_healing?: number | null
  siege_wipe_turn?: number
  siege_wave_names?: string[]
  siege_recovery_percent?: number
  marked_strike_damage?: number
  normal_cleared?: boolean
  /** Raid and Siege boards only: assessed lineup issues keyed by party id; null means the lineup meets structural requirements. */
  party_issues?: Record<string, string | null>
  difficulty: 'easy' | 'normal' | 'hard'
  loot: {
    materials: {
      code: string
      name: string
      min: number
      max: number
    }[]
    equipment: (EquipmentTooltipItem & {
      code: string
      weapon_alternative?: EquipmentTooltipItem & {
        code: string
      }
    })[]
  }
}

export const questApi = {
  quests: (signal?: AbortSignal) => request<Quest[]>('/quests', 'GET', undefined, false, { signal }),

  raids: (mode: 'normal' | 'hard' = 'normal', signal?: AbortSignal) =>
    request<Quest[]>(mode === 'hard' ? '/dungeon-raids?mode=hard' : '/dungeon-raids', 'GET', undefined, false, {
      signal,
    }),

  siege: (signal?: AbortSignal) => request<Quest>('/siege', 'GET', undefined, false, { signal }),
}
