import type { EquipmentSlot } from './equipmentTypes'

export const slots = { weapon: 'Weapon', body: 'Armor', accessory: 'Accessory' } satisfies Record<EquipmentSlot, string>

export function formatPowerDelta(delta: number) {
  return (delta > 0 ? '+' : '') + delta.toLocaleString()
}

export function rarityLabel(rarity: string): string {
  return rarity.charAt(0).toUpperCase() + rarity.slice(1)
}

export const rarities = ['common', 'uncommon', 'rare', 'epic', 'legendary']
