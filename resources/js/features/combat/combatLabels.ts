import type { DerivedStat } from './combatProfile'

export const combatLabels: Record<DerivedStat, string> = {
  attack: 'Attack',
  defense: 'Defense',
  max_hp: 'HP',
  max_mp: 'MP',
  magic_defense: 'Magic Defense',
  speed: 'Speed',
  evasion: 'Evasion',
  block_chance: 'Block Chance',
  accuracy_bonus: 'Accuracy Bonus',
  crit: 'Crit Chance',
  crit_damage: 'Crit Damage',
  healing: 'Healing',
  damage_reduction: 'Damage Reduction',
  damage_boost: 'Damage Boost',
  armor_penetration: 'Armor Penetration',
  healing_done: 'Healing Bonus',
}

const advancedStats: readonly DerivedStat[] = ['damage_reduction', 'damage_boost', 'armor_penetration', 'healing_done']

export function formatCombatValue(stat: DerivedStat, value: number) {
  if (stat === 'accuracy_bonus') return (value / 10).toFixed(2) + '%'
  if (stat === 'block_chance') return (value / 100).toFixed(1) + '%'
  if (stat === 'evasion') return (value / 100).toFixed(2) + '%'
  if (advancedStats.includes(stat)) return value + '%'
  return stat === 'crit' || stat === 'crit_damage' ? value.toFixed(2) + '%' : String(value)
}
