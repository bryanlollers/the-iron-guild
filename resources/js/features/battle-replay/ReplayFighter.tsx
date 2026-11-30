import { panelClass } from '../../shared/components/guildUi'
import { replayLabel, type ReplayCombatant, type ReplayFrame } from './replayTimeline'

interface ReplayFighterProps {
  fighter: ReplayCombatant
  frame: ReplayFrame
  boss?: boolean
  compact?: boolean
}

export function ReplayFighter({ fighter, frame, boss = false, compact = false }: ReplayFighterProps) {
  const state = frame.states[fighter.id]
  const displaySlot = fighter.side === 'ally' ? ((fighter.slot - 1) % 4) + 1 : fighter.slot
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
        panelClass +
        ' replay-fighter relative flex min-w-0 flex-col gap-1' +
        (compact ? ' !px-1.5 !py-1' : '') +
        (state.hp === 0 ? ' opacity-60' : '')
      }
      data-highlight={actor ? 'actor' : target ? 'target' : undefined}
      data-boss={boss || undefined}
    >
      {compact ? (
        <>
          <div className="flex min-w-0 items-center justify-between gap-2">
            <h6
              className="min-w-0 flex-1 truncate font-serif text-xs font-semibold text-amber-100"
              title={fighter.name}
            >
              {fighter.name}
            </h6>

            <span className="shrink-0 text-xs tabular-nums">{Math.round((state.hp / fighter.max_hp) * 100)}%</span>
          </div>

          <progress
            className="parchment-meter h-1.5 w-full"
            aria-label={fighter.name + ' HP'}
            value={state.hp}
            max={fighter.max_hp}
          />

          {fighter.max_mp > 0 && (
            <progress
              className="parchment-meter replay-mp-meter h-1 w-full"
              aria-label={fighter.name + ' MP'}
              value={state.mp}
              max={fighter.max_mp}
            />
          )}
        </>
      ) : (
        <>
          <div className="flex min-w-0 items-baseline justify-between gap-x-2">
            <h6
              className="min-w-0 flex-1 truncate font-serif text-sm font-semibold leading-tight text-amber-100"
              title={fighter.name}
            >
              {fighter.name}
            </h6>

            {fighter.side === 'ally' && fighter.class && (
              <span className="shrink-0 whitespace-nowrap text-xs text-stone-300">{replayLabel(fighter.class)}</span>
            )}
          </div>
          <div className="parchment-inset text-xs">
            {(
              [
                ['HP', state.hp, fighter.max_hp],
                ['MP', state.mp, fighter.max_mp],
              ] as const
            )
              .filter(([, , max]) => max > 0)
              .map(([label, value, max]) => (
                <div className="min-w-0 px-1.5 py-1" key={label}>
                  <p className="flex flex-wrap justify-between gap-x-1 leading-none">
                    <span className="font-semibold text-stone-400">{label}</span>
                    <span className="tabular-nums">
                      {fighter.side === 'enemy' && label === 'HP'
                        ? `${Math.round((value / max) * 100)}%`
                        : `${value}/${max}`}
                    </span>
                  </p>
                  <progress
                    className={'parchment-meter mt-1 w-full ' + (label === 'MP' ? 'replay-mp-meter' : '')}
                    aria-label={fighter.name + ' ' + label}
                    aria-valuetext={value + ' of ' + max}
                    value={value}
                    max={max}
                  />
                </div>
              ))}
          </div>
        </>
      )}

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
            className={'font-semibold ' + (event.type === 'healing' ? 'text-emerald-300' : 'text-[maroon]')}
          >
            {event.type === 'healing' ? '+' : '−'}
            {event.amount} HP
          </span>
        ))}
      </div>
    </li>
  )
}
