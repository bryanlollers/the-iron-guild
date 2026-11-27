

export const slots = { weapon: 'Weapon', body: 'Armor', charm: 'Accessory' }

export function formatPowerDelta(delta: number) {
  return (delta > 0 ? '+' : '') + delta.toLocaleString()
}

export function rarityLabel(rarity: string): string {
  return rarity.charAt(0).toUpperCase() + rarity.slice(1)
}
