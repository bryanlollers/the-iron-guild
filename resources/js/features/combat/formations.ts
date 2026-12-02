export type FormationType = 'standard' | 'shield_wall' | 'spearhead' | 'assault'

export const formationNames: Record<FormationType, string> = {
  standard: 'Standard',
  shield_wall: 'Shield Wall',
  spearhead: 'Spearhead',
  assault: 'Assault',
}

/** A formation's bonus for one party slot, as reported by the guild Hall. */
export interface FormationSlotBonus {
  stat: 'damage_reduction' | 'attack'
  percent: number
}

export interface Formation {
  type: FormationType
  required_rank: number
  unlocked: boolean
  /** Bonuses for slots 1–4; null where the slot gains nothing. */
  slot_bonuses: (FormationSlotBonus | null)[]
}

const bonusStatLabels: Record<FormationSlotBonus['stat'], string> = {
  damage_reduction: 'Damage Reduction',
  attack: 'Attack',
}

export function formationBonusLabel(bonus: FormationSlotBonus): string {
  return `+${bonus.percent}% ${bonusStatLabels[bonus.stat]}`
}
