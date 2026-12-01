import type { Quest, RaidPressure } from './questApi'

export function durationLabel(seconds: number): string {
  if (seconds < 60) return seconds + ' sec'

  const minutes = Math.floor(seconds / 60)
  const remainder = seconds % 60

  if (minutes >= 60) return Math.floor(minutes / 60) + ' hr' + (minutes % 60 ? ' ' + (minutes % 60) + ' min' : '')

  return minutes + ' min' + (remainder ? ' ' + remainder + ' sec' : '')
}

export const questEquipment: Record<Quest['difficulty'], string> = {
  easy: 'Accessories',
  normal: 'Armor',
  hard: 'Weapons',
}

export function enemyList(wave: string[]) {
  const counts = new Map<string, number>()

  for (const name of wave) {
    counts.set(name, (counts.get(name) ?? 0) + 1)
  }

  return Array.from(counts, ([name, count]) => (count > 1 ? count + ' × ' + name : name)).join(', ')
}

export const raidPressureDescriptions: Record<RaidPressure, string> = {
  cleric_stun:
    'One enemy uses its turn for a 30% chance to stun a Cleric in this lane. Ignores Taunt and deals no damage.',
  magic_immunity: 'One enemy takes no damage from magic attacks.',
  physical_immunity: 'One enemy takes no damage from physical attacks.',
  damage_resistance: 'One enemy takes 30% less damage from all attacks.',
}

export function itemLevelLabel(quest: Quest) {
  const levels = quest.loot.equipment.map((item) => item.item_level)

  if (!levels.length) return ''

  const lowest = Math.min(...levels)
  const highest = Math.max(...levels)

  return ` · Item Level ${lowest}${lowest === highest ? '' : '–' + highest}`
}
