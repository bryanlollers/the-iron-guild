import type { Formation } from '../combat/formations'

import type { LineupStructure } from '../parties/partyApi'

export interface Guild {
  lineup_structure: LineupStructure
  id: string
  name: string
  achievement_title: string | null
  gold: number
  roster_count: number
  active_expedition_id: string | null
  active_expedition_quest_code: string | null
  active_expeditions: {
    id: string
    quest_code: string
    quest_title: string
    party_name: string | null
    is_raid: boolean
    started_at: string
    due_at: string
  }[]
  hall: {
    level: number
    max_level: number
    raid_unlock_level: number
    roster_capacity: number
    upgrade_in_progress: { target_level: number; due_at: string } | null
    research_in_progress: { name: string; rank: number; due_at: string; duration_seconds: number } | null
    formation_drills_rank: number
    formations: Formation[]
    next_upgrade: {
      target_level: number
      cost_gold: number
      duration_seconds: number
      roster_capacity: number
      workshop_rarities: string[]
      research_unlock: string | null
      research_rank_unlocks: { name: string; rank: number }[]
      recruitment: { level: number; base_cost_gold: number }
      raid_unlock: { title: string; suggested_level: number } | null
      quest_unlocks: { from: number; to: number }
      requirements: {
        code: 'recruits' | 'hard_quest_win' | 'normal_quest_win' | 'additional_hard_quest_win' | 'normal_raid_win'
        current: number
        required: number
        met: boolean
        encounters?: { code: string; title: string; suggested_level: number }[]
      }[]
    } | null
  }
}
