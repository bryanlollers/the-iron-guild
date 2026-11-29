export type ClassCode = 'warrior' | 'ranger' | 'mage' | 'cleric'

export const attributeOrder = ['str', 'int', 'vit', 'dex', 'agi'] as const

export type Attribute = (typeof attributeOrder)[number]

export type AdvancedStat = 'damage_reduction' | 'damage_boost' | 'armor_penetration' | 'healing_done'

export type DerivedStat =
  | 'attack'
  | 'defense'
  | 'max_hp'
  | 'max_mp'
  | 'magic_defense'
  | 'speed'
  | 'evasion'
  | 'block_chance'
  | 'accuracy_bonus'
  | 'crit'
  | 'crit_damage'
  | 'healing'
  | AdvancedStat

export interface CombatProfile {
  attributes: Record<Attribute, number>
  primary: Attribute
  damage_type: 'physical' | 'magic'
  derived: Record<DerivedStat, number | null>
  trait_bonuses: Partial<Record<DerivedStat, number>>
  equipment_bonuses: Partial<Record<DerivedStat, number>>
  skills: ClassSkill[]
  opening_skill: { code: string; name: string; description: string; amount: number | null }
}

export interface ClassSkill {
  code: string
  name: string
  active: boolean
  rank: number
  description: string
  mp_cost: number
  cooldown: number
  rank_levels: number[]
}

export interface Trait {
  code: string
  name: string
  rarity: 'common' | 'uncommon' | 'rare' | 'epic' | 'legendary'
  stat: Attribute
  bonus: number
  effects: Partial<Record<DerivedStat, number>>
}
