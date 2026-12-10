import type { ClassCode } from '../combat/combatProfile'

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
