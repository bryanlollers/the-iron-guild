import type { EquipmentSalvagePayout } from './inventoryApi'

export const slots = { weapon: 'Weapon', body: 'Armor', charm: 'Accessory' }

export function formatPowerDelta(delta: number) {
  return (delta > 0 ? '+' : '') + delta.toLocaleString()
}

export function rarityLabel(rarity: string): string {
  return rarity.charAt(0).toUpperCase() + rarity.slice(1)
}

export const rarities = ['Common', 'Uncommon', 'Rare', 'Epic', 'Legendary']

export function salvagePayoutLabel(payout: EquipmentSalvagePayout): string {
  return payout.materials.map(({ name, quantity }) => `${quantity.toLocaleString()} × ${name}`).join(', ')
}
