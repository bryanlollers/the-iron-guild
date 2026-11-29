import { useId, useState } from 'react'
import { attributeOrder, type CombatProfile, type DerivedStat, type Trait } from '../combat/combatProfile'
import { Tooltip } from '../../shared/components/Tooltip'
import { combatLabels, formatCombatValue } from '../combat/combatLabels'

const combatDescriptions: Record<DerivedStat, string> = {
  attack: 'Base power of attacks and damaging spells. It comes from weapon damage and your class’s primary attribute.',
  accuracy_bonus:
    'Increases the chance that your physical attacks hit. DEX raises this bonus, and the target’s Evasion lowers the final hit chance.',
  crit: 'The chance that a landed attack deals a critical hit.',
  crit_damage: 'Extra damage dealt on a critical hit. A +50% bonus means a critical hit deals 1.5 times normal damage.',
  damage_boost: 'Increases outgoing attack damage after skill power, critical hits, and defense are applied.',
  armor_penetration: 'The percentage of a target’s physical Defense that your attacks ignore.',
  defense: 'Reduces damage from physical attacks. Equipment, VIT, and DEX contribute to Defense.',
  magic_defense: 'Reduces damage from magical attacks. Equipment and INT contribute to Magic Defense.',
  evasion: 'Makes incoming physical attacks more likely to miss. AGI increases Evasion, up to 25%.',
  block_chance:
    'STR increases the chance to block 30% of a landed physical hit after Defense and Damage Reduction. Block Chance caps at 20%.',
  damage_reduction: 'Reduces incoming attack damage by this percentage after Defense or Magic Defense, up to 30%.',
  max_hp: 'Maximum health. An adventurer falls at 0 HP. Level, VIT, and equipment can increase maximum HP.',
  max_mp: 'Maximum mana grows with level and INT. Each active skill has a fixed MP cost for its rank.',
  speed:
    'Higher Speed shortens initiative recovery and breaks ties for turn order. AGI and equipment contribute to Speed, with smaller gains above 100.',
  healing: 'Cleric healing and barrier strength use Attack as their base.',
  healing_done:
    'Increases HP restored by healing before the target’s healing modifiers and missing HP limit apply. Sanctuary barriers scale with Attack.',
}

const combatGroups = [
  { title: 'Offense', stats: ['attack', 'accuracy_bonus', 'crit', 'crit_damage', 'damage_boost', 'armor_penetration'] },
  { title: 'Defense', stats: ['defense', 'magic_defense', 'evasion', 'block_chance', 'damage_reduction'] },
  { title: 'Resources', stats: ['max_hp', 'max_mp'] },
  { title: 'Combat Role', stats: ['speed', 'healing_done'] },
] as const satisfies ReadonlyArray<{ title: string; stats: readonly DerivedStat[] }>

function TraitBadge({ trait }: { trait: Trait }) {
  const id = useId()
  const [open, setOpen] = useState(false)

  return (
    <li
      className="relative min-w-0"
      onMouseEnter={() => setOpen(true)}
      onMouseLeave={(event) => {
        if (!event.currentTarget.contains(document.activeElement)) setOpen(false)
      }}
    >
      <button
        type="button"
        aria-describedby={id}
        className="trait-badge block max-w-full truncate border px-1.5 py-1 text-xs font-medium"
        onFocus={() => setOpen(true)}
        onBlur={() => setOpen(false)}
        onClick={() => setOpen(true)}
        onKeyDown={(event) => {
          if (event.key === 'Escape') setOpen(false)
        }}
      >
        {trait.name}
      </button>
      <span
        id={id}
        role="tooltip"
        hidden={!open}
        className="absolute top-full right-0 z-10 w-max max-w-42 border border-stone-700 bg-stone-950 px-2.5 py-1.5 text-xs shadow-lg"
      >
        +{trait.bonus} {trait.stat.toUpperCase()}
      </span>
    </li>
  )
}

export function TraitBadges({ traits }: { traits: Trait[] }) {
  if (!traits.length) return null

  return (
    <ul aria-label="Special traits" className="ml-auto flex max-w-[62%] min-w-0 shrink-0 justify-end gap-1">
      {traits.map((trait) => (
        <TraitBadge key={trait.code} trait={trait} />
      ))}
    </ul>
  )
}

export function AttributeBreakdown({
  profile,
  traits,
  compact = false,
}: {
  profile: CombatProfile
  traits: Trait[]
  compact?: boolean
}) {
  return (
    <dl aria-label="Character Stats" className="stat-band grid grid-cols-5 text-center">
      {attributeOrder.map((stat) => (
        <div key={stat} className={'min-w-0 px-0.5 ' + (compact ? 'py-1' : 'py-2')}>
          <dt className="text-xs font-semibold text-stone-400">{stat.toUpperCase()}</dt>
          <dd
            className={
              'font-serif leading-none font-semibold tabular-nums ' +
              (compact ? 'text-base' : 'mt-1 text-lg') +
              (traits.some((trait) => trait.stat === stat) ? ' trait-boost' : '')
            }
          >
            {profile.attributes[stat]}
          </dd>
        </div>
      ))}
    </dl>
  )
}

export function CombatProfilePanel({ profile }: { profile: CombatProfile }) {
  return (
    <section className="panel-divider pt-4">
      <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <h2 className="panel-heading">Combat Stats</h2>
      </div>
      <div className="mt-3 grid gap-3 sm:grid-cols-2">
        {combatGroups.map((group) => (
          <section key={group.title} className="parchment-inset min-w-0">
            <h3 className="parchment-inset-title px-3 py-2">{group.title}</h3>
            <dl className="stat-rows px-3">
              {group.stats.map((stat) => {
                const value = profile.derived[stat]
                if (value == null || (stat === 'healing_done' && profile.derived.healing == null)) return null
                return (
                  <div key={stat} className="flex items-baseline justify-between gap-2 py-2">
                    <dt className="text-sm text-stone-300">
                      <Tooltip
                        className="stat-tooltip-trigger"
                        description={
                          stat === 'attack' && profile.derived.healing != null
                            ? combatDescriptions.attack + ' ' + combatDescriptions.healing
                            : combatDescriptions[stat]
                        }
                      >
                        {combatLabels[stat]}
                      </Tooltip>
                      {stat === 'attack' && (
                        <small className="block capitalize">
                          {profile.damage_type} · {profile.primary.toUpperCase()}
                        </small>
                      )}
                    </dt>
                    <dd
                      className={
                        'shrink-0 text-right leading-tight font-semibold tabular-nums' +
                        (profile.trait_bonuses[stat] ? ' trait-boost' : '')
                      }
                    >
                      {(stat === 'crit_damage' ? '+' : '') + formatCombatValue(stat, value)}
                    </dd>
                  </div>
                )
              })}
            </dl>
          </section>
        ))}
      </div>
    </section>
  )
}
