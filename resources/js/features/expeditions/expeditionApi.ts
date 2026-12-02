import { request } from '../../shared/api/api'
import type { EquipmentTooltipItem, MaterialStack } from '../inventory/inventoryApi'
import type { FormationMember } from '../parties/partyApi'
import type { FormationType } from '../combat/formations'

export const siegeQuestCode = 'raid-iron-crown-siege'

export interface Rewards {
  gold: number
  gross_gold?: number
  adventurer_pay?: number
  pay_awards?: { adventurer_id: string; name: string; gold: number }[]
  materials?: MaterialStack[]
  cleared_waves?: number[]
  siege_loot?: { wave: number; item_id: string; item_code: string; name: string; equipment?: EquipmentTooltipItem }[]
  xp_awards: { adventurer_id: string; xp_gained: number; level_before: number; level_after: number }[]
  loot: { item_id: string; item_code: string; name: string; equipment?: EquipmentTooltipItem } | null
}

export interface Expedition {
  id: string
  party_name: string
  formation_type: FormationType | 'vanguard' | 'rear_guard'
  members: FormationMember[]
  second_formation_type?: FormationType
  siege_formations?: FormationType[]
  swapped_lanes?: boolean
  lanes?: [string, string]
  quest_code: string
  quest_title: string
  is_raid: boolean
  combat_model: 'timeline' | 'turn-based'
  status: 'pending' | 'completed'
  outcome: 'victory' | 'defeat' | null
  started_at: string
  due_at: string
  completed_at: string | null
  rewards: Rewards | null
}

export interface JournalEvent {
  sequence: number
  kind: string
  text: string
  round: number | null
  actor: string | null
  target: string | null
  hp_before: number | null
  hp_after: number | null
  actor_ally?: boolean
  target_ally?: boolean
  actor_slot?: number
  target_slot?: number
  move?: string | null
  mp_spent?: number
  scaling?: 'single_target' | 'two_targets' | 'execute'
  blocked_damage?: number
  lane?: number
}

export interface JournalBattleWave {
  number: number
  lanes: {
    number: number
    name: string
    combatants: { id: string; name: string; side: 'ally' | 'enemy' }[]
    result?: { turn: number; cleared: boolean }
  }[]
  objective?: { lane: number; deadline: number; cleared_on: number | null; met: boolean }
}

interface JournalCombatant {
  name: string
  max_hp: number | null
}

export interface ExpeditionJournal {
  expedition_id: string
  schema_version: number
  combat_model: 'timeline' | 'turn-based'
  replay_available: boolean
  battle_waves?: JournalBattleWave[]
  outcome: 'victory' | 'defeat'
  events: JournalEvent[]
  rewards: Rewards
  combatants: {
    allies: JournalCombatant[]
    enemies?: JournalCombatant[]
    waves?: JournalCombatant[][]
  }
}

export const expeditionApi = {
  dispatch: (party_id: string, quest_code: string, idempotencyKey: string, swap_lanes = false) =>
    request<Expedition>('/expeditions', 'POST', { party_id, quest_code, swap_lanes }, false, { idempotencyKey }),
  get: (id: string, signal: AbortSignal) =>
    request<Expedition>('/expeditions/' + id, 'GET', undefined, false, { signal }),
  history: (cursor?: string, signal?: AbortSignal) =>
    request<Expedition[]>(
      '/expeditions?status=completed' + (cursor ? '&cursor=' + encodeURIComponent(cursor) : ''),
      'GET',
      undefined,
      true,
      { signal },
    ),
  journal: (id: string, signal?: AbortSignal) =>
    request<ExpeditionJournal>('/expeditions/' + id + '/journal', 'GET', undefined, false, { signal }),
}
