import { useId, useState } from 'react'
import { attributeOrder } from '../combat/combatProfile'
import type { EquipmentTooltipItem } from './equipmentTypes'
import { rarityLabel } from './equipmentLabels'
import { tooltipPanelClass } from '../../shared/components/Tooltip'

const percentageLabels: Record<string, string> = {
  attack: 'ATK',
  max_hp: 'HP',
  defense: 'DEF',
  magic_defense: 'Magic Defense',
  str: 'STR',
  vit: 'VIT',
  int: 'INT',
  dex: 'DEX',
  agi: 'AGI',
  crit: 'Crit Chance',
  crit_damage: 'Crit Damage',
  damage_boost: 'Damage Boost',
  damage_reduction: 'Damage Reduction',
  armor_penetration: 'Armor Penetration',
  healing_done: 'Healing Bonus',
}

export function equipmentDisplayName(name: string) {
  return name.replace(/\s+\(\d+\)$/, '')
}

export function equipmentClassLabel(classes: EquipmentTooltipItem['allowed_classes']) {
  return classes.map((code) => code.charAt(0).toUpperCase() + code.slice(1)).join(', ') || 'No eligible classes'
}

export function equipmentBonusLabels(item: EquipmentTooltipItem) {
  const {
    weapon_damage,
    defense,
    magic_defense,
    max_hp,
    speed: flatSpeed,
    attributes,
    percentages = {},
  } = item.combat_bonuses
  const attributeKeys = new Set<string>(attributeOrder)
  const percentageStats = [
    ...attributeOrder.filter((stat) => percentages?.[stat] !== undefined),
    ...Object.keys(percentages ?? {}).filter((stat) => !attributeKeys.has(stat)),
  ]
  return [
    weapon_damage && weapon_damage + ' Weapon Damage',
    defense && '+' + defense + ' Defense',
    magic_defense && '+' + magic_defense + ' Magic Defense',
    max_hp && '+' + max_hp + ' HP',
    flatSpeed && '+' + flatSpeed + ' Speed',
    ...attributeOrder
      .filter((stat) => attributes[stat] !== undefined)
      .map((stat) => '+' + attributes[stat] + ' ' + percentageLabels[stat]),
    ...percentageStats.map((stat) => '+' + percentages?.[stat] + '% ' + percentageLabels[stat]),
  ].filter(Boolean)
}

export function EquipmentTooltip({
  item,
  inline = false,
  above = false,
}: {
  item: EquipmentTooltipItem
  inline?: boolean
  above?: boolean
}) {
  const id = useId()
  const [open, setOpen] = useState(false)
  const [offset, setOffset] = useState(0)
  const bonuses = equipmentBonusLabels(item)
  function show(trigger: HTMLButtonElement) {
    if (inline) {
      const width = Math.min(224, document.documentElement.clientWidth - 24)
      setOffset(Math.min(0, document.documentElement.clientWidth - 12 - width - trigger.getBoundingClientRect().left))
    }
    setOpen(true)
  }
  return (
    <span
      className={inline ? 'relative inline-block max-w-full' : 'relative block min-w-0'}
      onMouseLeave={() => setOpen(false)}
    >
      <button
        type="button"
        aria-describedby={id}
        className="equipment-name cursor-help text-left font-semibold break-words hover:underline"
        data-equipment-rarity={item.rarity}
        onMouseEnter={(event) => show(event.currentTarget)}
        onFocus={(event) => show(event.currentTarget)}
        onBlur={() => setOpen(false)}
        onClick={(event) => show(event.currentTarget)}
        onKeyDown={(event) => {
          if (event.key === 'Escape') setOpen(false)
        }}
      >
        {equipmentDisplayName(item.name)}
      </button>
      <span
        id={id}
        role="tooltip"
        hidden={!open}
        style={inline ? { left: offset } : undefined}
        className={
          'absolute left-0 z-20 w-56 ' +
          tooltipPanelClass +
          ' ' +
          (above ? 'pointer-events-none bottom-full ' : 'top-full ') +
          (inline ? 'max-w-[calc(100vw-1.5rem)]' : 'max-w-full')
        }
      >
        <span className="mb-1 block  font-semibold">{rarityLabel(item.rarity)}</span>
        {item.raid_code && <span className="mb-1 block text-amber-200">Raid-exclusive Drop</span>}
        <span className="block font-semibold">
          Item Level {item.item_level} · Requires Level {item.minimum_level}
        </span>
        <span className="mt-1 block">{equipmentClassLabel(item.allowed_classes)}</span>
        <span className="mt-1 block">{bonuses.length ? bonuses.join(' · ') : 'No stat bonuses'}</span>
      </span>
    </span>
  )
}
