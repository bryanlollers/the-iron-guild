import type { FormationMember } from './partyApi'

export function FormationList({ members }: { members: FormationMember[] }) {
  if (!members.length) return null

  return (
    <ol className="panel-divided-list parchment-inset mt-3 overflow-x-auto" aria-label="Formation">
      {members.map((member) => (
        <li key={member.slot} className="flex min-w-max items-center gap-2 py-2 text-sm whitespace-nowrap">
          <span className="text-stone-400">Slot {member.slot}</span>
          <span className="font-semibold">{member.name}</span>
          <span className="capitalize text-stone-400">
            {member.level !== null && `Lv ${member.level} `}
            {member.class_code}
          </span>
          {member.combat_power !== null && (
            <span className="ml-auto font-semibold tabular-nums text-amber-100">
              {member.combat_power.toLocaleString()} CP
            </span>
          )}
        </li>
      ))}
    </ol>
  )
}
