import { replayLabel, type ReplayCombatant, type ReplayFrame } from './replayTimeline'

export function ReplayPartyMember({ fighter, frame }: { fighter: ReplayCombatant; frame: ReplayFrame }) {
  const state = frame.states[fighter.id]
  const displaySlot = ((fighter.slot - 1) % 4) + 1
  const actor = frame.actor === fighter.id
  const target = frame.targets.includes(fighter.id)
  const marked = frame.mark?.target === fighter.id ? frame.mark.turn : undefined
  const impact = frame.events.filter(
    (event) => event.target_id === fighter.id && (event.type === 'damage' || event.type === 'healing'),
  )
  const effects = state.effects?.filter(({ code }) => code !== 'barrier') ?? []

  return (
    <li
      className={
        'replay-fighter relative min-w-0 space-y-1 px-0 py-0 [overflow-wrap:anywhere]' +
        (actor ? ' bg-amber-700/15' : target ? ' bg-red-900/20' : '') +
        (state.hp === 0 ? ' opacity-60' : '')
      }
    >
      <div className="parchment-inset flex flex-col gap-0.5 px-1.5 py-1">
        <div className="flex items-baseline justify-between gap-x-2">
          <span
            className="min-w-0 flex-1 truncate font-serif text-xs font-semibold text-amber-100"
            title={fighter.name}
          >
            {fighter.name}
          </span>
          <span className="shrink-0 whitespace-nowrap text-xs text-stone-300">
            {fighter.class && replayLabel(fighter.class)}
          </span>
        </div>

        {(
          [
            ['HP', state.hp, fighter.max_hp],
            ['MP', state.mp, fighter.max_mp],
          ] as const
        )
          .filter(([, , max]) => max > 0)
          .map(([label, value, max]) => (
            <progress
              key={label}
              className={'parchment-meter block w-full ' + (label === 'MP' ? 'replay-mp-meter' : '')}
              aria-label={fighter.name + ' ' + label}
              aria-valuetext={value + ' of ' + max}
              value={value}
              max={max}
            />
          ))}
      </div>

      <div
        aria-label="Fighter status"
        className="absolute right-1 bottom-[calc(100%-0.25rem)] z-10 flex max-w-[calc(100%-0.5rem)] flex-wrap items-baseline gap-x-1.5 border border-[var(--line)] bg-stone-950 px-1.5 text-xs leading-4 empty:hidden [overflow-wrap:anywhere]"
      >
        {actor && <span className="availability-status font-semibold">Acting</span>}
        {target && <span className="font-semibold text-red-300">Target</span>}
        {state.hp === 0 && <span className="font-semibold">Fallen</span>}
        {state.barrier > 0 && <span>Barrier {state.barrier}</span>}
        {marked !== undefined && <span className="font-semibold text-red-300">Marked · Turn {marked}</span>}
        {state.stunned && <span>Stunned</span>}
        {state.healing_received_percent < 100 && <span>Healing received {state.healing_received_percent}%</span>}
        {effects.map(({ code }) => (
          <span key={code}>{replayLabel(code)}</span>
        ))}
        {impact.map((event) => (
          <span
            key={event.seq}
            className={'font-semibold ' + (event.type === 'healing' ? 'text-emerald-300' : 'text-red-300')}
          >
            {event.type === 'healing' ? '+' : '−'}
            {event.amount} HP
          </span>
        ))}
      </div>
    </li>
  )
}
