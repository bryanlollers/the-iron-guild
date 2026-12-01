import type { Party } from '../parties/partyApi'

export function RaidPowerSummary({ party }: { party: Party }) {
  if (party.members.length === 0) return null

  const members = [...party.members].sort((first, second) => first.combat_power - second.combat_power)

  return (
    <div className="parchment-inset px-3 py-2 text-sm">
      <p className="font-semibold">Total Combat Power {party.total_combat_power.toLocaleString()}</p>
      <p className="mt-1">Lowest Member Scores</p>
      <ul>
        {members.slice(0, 3).map((member) => (
          <li className="flex justify-between gap-2" key={member.adventurer_id}>
            <span>{member.name}</span>
            <span className="shrink-0 tabular-nums">{member.combat_power.toLocaleString()} CP</span>
          </li>
        ))}
      </ul>
    </div>
  )
}
