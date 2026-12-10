import { Link } from 'react-router-dom'
import { EquipmentTooltip } from '../equipment/EquipmentTooltip'
import { buttonClass, panelClass } from '../../shared/components/guildUi'
import { raidPhaseLabel } from '../combat/raidPhaseLabel'
import type { LineupStructure } from '../parties/partyApi'
import type { Quest } from './questApi'
import { durationLabel, itemLevelLabel } from './questLabels'

const siegeWaveTactics = [
  {
    lanes: [
      [
        'Lanes 1–3 · Parties 1+2, 3+4, and 5+6',
        'Each pair shares support while fighting two Gate Guards and four Watch Attackers. Clear all three lanes to advance.',
      ],
    ],
  },
  {
    lanes: [
      [
        'Lanes 1–6 · One party per lane',
        'The engine hits its lane for 12% Max HP at the end of Turn 3 and every two turns after that. Destroy it by the end of the turn to cancel the volley.',
      ],
    ],
  },
  {
    lanes: [
      [
        'Shared fight · All parties',
        'The Gatekeeper is immune to magic. Heavy strikes rotate between party leads and apply a mark even on a miss. A repeat hit instantly kills the marked adventurer, and the mark passes to the next living member of that party.',
      ],
    ],
  },
  {
    lanes: [
      ['Lane 1 · Parties 1 and 2', 'The Bastion takes 20% less physical damage.'],
      ['Lane 2 · Parties 3 and 4', 'The Bastion takes 20% less magic damage.'],
      ['Lane 3 · Parties 5 and 6', 'The Bastion takes 30% less damage from attacks.'],
    ],
    note: 'From Turn 4, each Bastion gains a shield each turn worth 10% of its Max HP per other surviving Bastion. Cleared parties reinforce the lowest-HP surviving Bastion on the next turn.',
  },
  {
    lanes: [
      [
        'Lanes 1–3 · Parties 1+2, 3+4, and 5+6',
        'Each living attendant grants the boss +10% Defense and +10% Magic Defense. Defeat the attendant to remove its bonus and free the pair to join the boss fight.',
      ],
      [
        'Forgebinder · Shared fight',
        'Each cleared pair joins the boss fight on the next turn. The Forgebinder’s normal attacks target living adventurers in that fight and can be redirected by Taunt.',
      ],
    ],
  },
  {
    lanes: [
      [
        'Lanes 1–6 · One party per lane',
        'Odd turns target the first living adventurer with a physical strike. Even turns target the second with a magical strike. Both bypass Taunt. A sole survivor takes either strike.',
      ],
    ],
  },
  {
    lanes: [
      ['Lane 1 · Parties 1, 2, and 3', 'Defeat the first Regent.'],
      ['Lane 2 · Parties 4, 5, and 6', 'Defeat the second Regent.'],
    ],
    note: 'When one Regent falls, its parties reinforce the other lane on the next turn. Defeat the surviving Regent by the end of the second turn after the first falls, or the raid wipes.',
  },
  {
    lanes: [
      [
        'Shared fight · All parties',
        'The Sovereign shields itself at 70% and 35% HP. Excess damage carries through each threshold, and every triggered guard phase must clear.',
      ],
      [
        'Guard lanes · Parties 1+2, 3+4, and 5+6',
        'Each lane faces one guard. While shielded, the living Sovereign spends its action stunning one random adventurer across the raid. Parties that clear early wait for all guard lanes to finish.',
      ],
    ],
  },
]

export function SiegeCard({
  quest,
  lineupStructure,
  activeId,
  canStart,
  onStart,
}: {
  quest: Quest
  lineupStructure: LineupStructure
  activeId?: string
  canStart: boolean
  onStart: () => void
}) {
  return (
    <article className={panelClass}>
      <div className="flex items-start justify-between gap-3">
        <h2 className="font-serif text-xl font-semibold">{quest.title}</h2>
        <span className="shrink-0 text-xl font-semibold tabular-nums">Lv. {quest.suggested_level}</span>
      </div>
      <p className="mt-1 font-story text-base leading-snug text-stone-300">{quest.briefing}</p>
      <dl className="panel-divider parchment-inset mt-3 grid grid-cols-2 gap-x-4 gap-y-2 py-2 text-sm sm:grid-cols-4 [&_dd]:font-semibold">
        <div>
          <dt className="text-stone-400">Duration</dt>
          <dd>{durationLabel(quest.duration_seconds)}</dd>
        </div>
        <div>
          <dt className="text-stone-400">Guild Hall</dt>
          <dd>Level {quest.required_hall_level}</dd>
        </div>
        <div>
          <dt className="text-stone-400">Raid Size</dt>
          <dd>{quest.raid_size} adventurers</dd>
        </div>
        <div>
          <dt className="text-stone-400">Lineup</dt>
          <dd>
            {lineupStructure.party_counts.siege} parties of {lineupStructure.slots_per_party}
          </dd>
        </div>
      </dl>
      <section className="parchment-inset mt-3 px-3 py-2 text-sm">
        <h3 className="font-serif font-semibold">What to Expect</h3>
        <p className="mt-1">
          Surviving adventurers recover {quest.siege_recovery_percent}% of their maximum HP and MP after each cleared
          wave. Fallen adventurers sit out the rest of the Siege.
        </p>
        <ol className="mt-2 divide-y divide-[var(--panel-divider)]">
          {quest.siege_wave_names?.map((name, index, waves) => (
            <li key={name} className="py-2">
              <h4 className="font-semibold">
                {raidPhaseLabel(index, waves.length)} &middot; {name}
              </h4>
              {siegeWaveTactics[index]?.lanes.map(([assignment, pressure]) => (
                <p key={assignment} className="mt-1">
                  <strong>{assignment}</strong> &mdash; {pressure}
                </p>
              ))}
              {siegeWaveTactics[index]?.note && <p className="mt-1">{siegeWaveTactics[index].note}</p>}
              {index === waves.length - 1 && (
                <p className="mt-1">
                  Enrage hits the entire raid from Turn {quest.enrage_round}. Healing received drops to{' '}
                  {quest.enrage_initial_healing}% on the first pulse and zero on the next turn. If the encounter remains
                  unresolved when Turn {quest.siege_wipe_turn} begins, the entire raid wipes.
                </p>
              )}
            </li>
          ))}
        </ol>
      </section>
      <div className="panel-divider mt-4 flex flex-wrap items-start justify-between gap-x-4 gap-y-2 pt-2">
        <details className="min-w-0 flex-1 text-sm">
          <summary className="cursor-pointer text-amber-200">
            Possible Loot
            {itemLevelLabel(quest)}
          </summary>

          <ul className="mt-2 space-y-1 text-stone-300">
            {quest.loot.materials.map((material) => (
              <li key={material.code}>{material.name}</li>
            ))}

            {quest.loot.equipment.map((item) => (
              <li key={item.code}>
                <EquipmentTooltip item={item} />
              </li>
            ))}
          </ul>
        </details>
        {activeId ? (
          <Link
            className={buttonClass}
            to={'/expeditions/' + activeId}
            state={{ returnTo: '/contract-board?tab=siege' }}
          >
            View Active Siege
          </Link>
        ) : (
          <button type="button" className={buttonClass} disabled={!canStart} onClick={onStart}>
            Start Siege
          </button>
        )}
      </div>
    </article>
  )
}
