import type { EquipmentSalvagePayout, EquipmentSlot } from './inventoryApi'

export const slots = { weapon: 'Weapon', body: 'Armor', accessory: 'Accessory' } satisfies Record<EquipmentSlot, string>

export function formatPowerDelta(delta: number) {
  return (delta > 0 ? '+' : '') + delta.toLocaleString()
}

export function rarityLabel(rarity: string): string {
  return rarity.charAt(0).toUpperCase() + rarity.slice(1)
}

/** Rarity codes from lowest to highest, matching the API's rarity values. */
export const rarities = ['common', 'uncommon', 'rare', 'epic', 'legendary']

export function salvagePayoutLabel(payout: EquipmentSalvagePayout): string {
  return payout.materials.map(({ name, quantity }) => `${quantity.toLocaleString()} × ${name}`).join(', ')
}
