import { request } from '../../shared/api/api'
import type { ClassCode, DerivedStat } from '../combat/combatProfile'

export type EquipmentSlot = 'weapon' | 'body' | 'accessory'

export interface EquipmentTooltipItem {
  name: string
  rarity: string
  item_level: number
  minimum_level: number
  raid_code?: string | null
  allowed_classes: ClassCode[]
  combat_bonuses: {
    weapon_damage: number
    defense: number
    magic_defense: number
    max_hp: number
    speed?: number
    attributes: Record<string, number>
    percentages?: Record<string, number>
  }
}

export type SourceItem = EquipmentTooltipItem & {
  code: string
  slot: EquipmentSlot
}

export interface GearSources {
  available_item_levels: number[]
  hall_level: number
  workshop_hall_level: number
  sources: ({
    code: string
    title: string
    mode: 'easy' | 'normal' | 'hard' | null
    suggested_level: number
    hall_level: number
    needs_normal_clear: boolean
    items: SourceItem[]
  } & ({ kind: 'quest' | 'raid' | 'siege' } | { kind: 'exchange'; exchange_cost: number }))[]
  recipes: SourceItem[]
}

export interface Item extends EquipmentTooltipItem {
  id: string
  slot: EquipmentSlot
  equipment_type: string | null
  bonuses: { max_hp: number; power: number; armor: number }
  equipped_adventurer_id: string | null
  equipped_adventurer_name?: string | null
  combat_power_preview?: { combat_power: number; delta: number } | null
}

export type EquipmentOption = Item & { quantity: number }

export interface EquipmentOptionPage {
  items: EquipmentOption[]
  next_page: number | null
}

export interface EquipmentComparison {
  combat_power: number
  delta: number
  stat_changes: Partial<Record<DerivedStat, { before: number; after: number }>>
}

export interface MaterialStack {
  code: string
  name: string
  rarity: string
  kind: 'raw' | 'processed'
  quantity: number
}

export interface EquipmentSalvagePayout {
  materials: Pick<MaterialStack, 'code' | 'name' | 'quantity'>[]
}

export interface AutoEquipPlan {
  equipped: number
  adventurers: {
    id: string
    name: string
    unequipped_cp: number
    cp_gain: number
    items: { slot: EquipmentSlot; name: string; rarity: string; cp_gain: number; replaced: string[] }[]
  }[]
}

export const inventoryApi = {
  materials: (signal?: AbortSignal) =>
    request<MaterialStack[]>('/inventory/materials', 'GET', undefined, false, { signal }),
  unequipAll: () => request<{ unequipped: number; locked: number }>('/inventory/equipment', 'DELETE'),
  previewAutoEquip: () => request<AutoEquipPlan>('/inventory/equipment/auto-equip'),
  autoEquip: () => request<AutoEquipPlan>('/inventory/equipment/auto-equip', 'POST'),
  previewSalvage: (id: string, signal?: AbortSignal) =>
    request<EquipmentSalvagePayout>(`/inventory/items/${id}/salvage`, 'GET', undefined, false, { signal }),
  salvageEquipment: (id: string, confirmation?: string) =>
    request<EquipmentSalvagePayout>(
      `/inventory/items/${id}/salvage`,
      'POST',
      confirmation === undefined ? undefined : { confirmation },
    ),
  inventory: (
    cursor?: string,
    location?: 'stash' | 'equipped',
    adventurerId?: string,
    filters?: { slot: string; rarity: string; class_code: string },
    signal?: AbortSignal,
  ) => {
    const query = new URLSearchParams()

    if (cursor) query.set('cursor', cursor)
    if (location) query.set('location', location)
    if (adventurerId) query.set('adventurer_id', adventurerId)

    for (const [key, value] of Object.entries(filters ?? {})) {
      if (value !== 'all') query.set(key, value)
    }

    return request<Item[]>('/inventory/items?' + query.toString(), 'GET', undefined, true, { signal })
  },
  equipmentOptions: (id: string, slot: EquipmentSlot, page: number, signal: AbortSignal) =>
    request<EquipmentOptionPage>(
      '/adventurers/' + id + '/equipment/' + slot + '/options?page=' + page,
      'GET',
      undefined,
      false,
      { signal },
    ),
  changeEquipment: (id: string, slot: EquipmentSlot, itemId?: string) =>
    request(
      '/adventurers/' + id + '/equipment/' + slot,
      itemId ? 'PUT' : 'DELETE',
      itemId ? { item_id: itemId } : undefined,
    ),
  compareEquipment: (id: string, slot: EquipmentSlot, itemId: string, signal: AbortSignal) =>
    request<EquipmentComparison>(
      '/adventurers/' +
        id +
        '/equipment/' +
        slot +
        '/preview?' +
        new URLSearchParams({ item_id: itemId, details: '1' }),
      'GET',
      undefined,
      false,
      { signal },
    ),
  gearSources: (
    level: number,
    filters: {
      slot: string
      class_code: ClassCode | 'all'
      rarity: string
    },
    signal?: AbortSignal,
  ) => {
    const query = new URLSearchParams({
      level: String(level),
    })

    for (const [key, value] of Object.entries(filters)) {
      if (value !== 'all') query.set(key, value)
    }

    return request<GearSources>('/inventory/gear-sources?' + query, 'GET', undefined, false, { signal })
  },
}
