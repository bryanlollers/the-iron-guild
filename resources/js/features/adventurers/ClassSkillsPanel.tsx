import type { ClassSkill, CombatProfile } from '../combat/combatProfile'
import { panelClass } from '../../shared/components/guildUi'

const rankNames = ['I', 'II', 'III']

function SkillList({ skills, active }: { skills: ClassSkill[]; active: boolean }) {
  return (
    <section className="parchment-inset min-w-0">
      <h3 className="parchment-inset-title px-3 py-2">{active ? 'Active Skills' : 'Passive Skills'}</h3>
      <ul>
        {skills
          .filter((skill) => skill.active === active)
          .map((skill, index) => (
            <li key={skill.code} className={'px-3 py-3' + (index > 0 ? ' border-t border-[var(--panel-divider)]' : '')}>
              <div className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
                <h4 className={'font-semibold' + (skill.rank === 0 ? ' text-stone-400' : '')}>{skill.name}</h4>
                {skill.rank > 0 && <p className="text-xs text-stone-400">Rank {rankNames[skill.rank - 1]}</p>}
              </div>
              <p className="mt-1 text-sm text-stone-300">{skill.description}</p>
              {active && (
                <p className="mt-1 text-xs text-stone-400">
                  {skill.mp_cost} MP · {skill.cooldown}-Turn Cooldown
                </p>
              )}
              {skill.rank < skill.rank_levels.length && (
                <p className="mt-1 text-xs text-stone-400">
                  Rank {rankNames[skill.rank]} at Level {skill.rank_levels[skill.rank]}
                </p>
              )}
            </li>
          ))}
      </ul>
    </section>
  )
}

export function ClassSkillsPanel({
  skills,
  opening,
}: {
  skills: ClassSkill[]
  opening: CombatProfile['opening_skill']
}) {
  return (
    <section className={panelClass}>
      <h2 className="panel-heading">Class Skills</h2>
      <div className="mt-3 grid items-start gap-3 md:grid-cols-2">
        <SkillList skills={skills} active />
        <div className="grid min-w-0 gap-3">
          <SkillList skills={skills} active={false} />
          {opening && (
            <section className="parchment-inset min-w-0">
              <h3 className="parchment-inset-title px-3 py-2">Initiative Skill</h3>
              <ul>
                <li className="px-3 py-3">
                  <h4 className="font-semibold">{opening.name}</h4>
                  <p className="mt-1 text-sm text-stone-300">{opening.description}</p>
                  <p className="mt-1 text-xs text-stone-400">
                    Activates in turn order each fight · 0 MP · Uses one action
                  </p>
                  <p className="mt-1 text-xs text-stone-400">One active copy per skill in each fight.</p>
                </li>
              </ul>
            </section>
          )}
        </div>
      </div>
    </section>
  )
}
