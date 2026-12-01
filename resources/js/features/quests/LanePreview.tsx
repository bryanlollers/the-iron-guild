import { raidPhaseLabel } from '../combat/raidPhaseLabel'
import type { Quest } from './questApi'
import { enemyList, raidPressureDescriptions } from './questLabels'

export function LanePreview({ quest }: { quest: Quest }) {
  const plan = quest.lane_plan
  if (!plan || !quest.waves) return null
  const waves = quest.waves
  const enrage = quest.enrage_round
  const objective = plan.objective

  return (
    <section className="parchment-inset mt-3 px-3 py-2 text-sm">
      <h3 className="font-serif font-semibold">What to Expect</h3>
      <p className="mt-1">
        Bring two parties of four and assign one to each lane. Each party fights its own enemies, and both lanes must
        clear to advance. Initiative Skills, healing, and support stay within each fight. Both parties share those
        effects during the boss fight. HP and MP carry between areas and into the boss fight.
      </p>
      <ol className="mt-2 divide-y divide-[var(--panel-divider)]">
        {plan.waves.map((name, wave) => (
          <li key={name} className="py-2">
            <h4 className="font-semibold">
              {raidPhaseLabel(wave, waves.length)} &middot; {name}
            </h4>
            {plan.lanes.map((lane, index) => (
              <p key={lane}>
                <strong>{lane}:</strong> {enemyList(waves[wave].slice(index * 2, index * 2 + 2))}.
                {plan.pressure[wave][index] && ' One enemy ignores Taunt and attacks a random adventurer in this lane.'}
                {index === 1 - wave && plan.additional_pressures && (
                  <> {raidPressureDescriptions[plan.additional_pressures[wave]]}</>
                )}
                {wave === 1 && index === objective.lane && (
                  <>
                    {' '}
                    Clear this lane by the end of turn {objective.deadline}. {objective.failure}
                  </>
                )}
              </p>
            ))}
          </li>
        ))}
        <li className="py-2">
          <h4 className="font-semibold">Boss &middot; {enemyList(waves[2])}</h4>
          <p>
            Both parties attack together. The boss alternates between {plan.lanes[0]} and {plan.lanes[1]}, starting with{' '}
            {plan.lanes[0]}.
          </p>
          {quest.marked_strike_damage !== undefined && (
            <p>
              <strong>Marked Strike</strong> marks one adventurer at the end of Turn 2 and hits them at the end of Turn
              3 for {quest.marked_strike_damage}% of the boss’s base attack damage before mitigation. It repeats every
              three turns until enrage.
            </p>
          )}
          {enrage != null && (
            <p>
              Enrage starts in turn {enrage}
              {objective.penalty === 'enrage' &&
                `, or turn ${Math.max(1, enrage - objective.amount)} if the objective is missed`}
              . Each pulse hits both parties and grows stronger. Healing drops to {quest.enrage_initial_healing ?? 75}%
              when enrage begins, then falls by 25 percentage points each turn.
            </p>
          )}
        </li>
      </ol>
    </section>
  )
}
