import type { EquipmentSalvagePayout } from './inventoryApi'

export function salvagePayoutLabel(payout: EquipmentSalvagePayout): string {
  return payout.materials.map(({ name, quantity }) => `${quantity.toLocaleString()} × ${name}`).join(', ')
}
