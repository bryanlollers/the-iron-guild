import { useEffect, useMemo, useState } from 'react'
import { buttonClass, fieldClass, panelClass } from '../../shared/components/guildUi'
import { raidPhaseLabel } from '../combat/raidPhaseLabel'
import {
  buildReplayFrames,
  replayEventText,
  replayLabel,
  type ReplayCombatant,
  type ReplayData,
  type ReplayFrame,
} from './replayTimeline'
import { ReplayRaidParty } from './ReplayRaidParty'
import { ReplayQuestParty } from './ReplayQuestParty'
import { ReplayFighter } from './ReplayFighter'

export function ReplayViewer({ expeditionId }: { expeditionId: string }) {
  const journalPath = '/expeditions/' + expeditionId
  const openedFromJournal = new URLSearchParams(window.location.search).get('opened') === 'journal'
  const [replay, setReplay] = useState<ReplayData>()
  const [error, setError] = useState<'sign_in' | 'unavailable' | 'retry'>()
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    document.title = (replay ? replay.encounter.title + ' | ' : '') + 'Combat Replay | The Iron Guild'
  }, [replay])

  useEffect(() => {
    const request = new AbortController()
    async function load() {
      try {
        const response = await fetch('/api/v1' + journalPath + '/replay', {
          headers: { Accept: 'application/json' },
          cache: 'no-store',
          signal: request.signal,
        })
        if (response.status === 401 || response.status === 404) {
          if (!request.signal.aborted) setError(response.status === 401 ? 'sign_in' : 'unavailable')
          return
        }
        if (!response.ok) throw new Error()
        const data: ReplayData = await response.json()
        if (data.schema_version !== 1 || data.events?.[0]?.type !== 'wave_started' || !Array.isArray(data.combatants))
          throw new Error()
        if (!request.signal.aborted) setReplay(data)
      } catch {
        if (!request.signal.aborted) setError('retry')
      }
    }
    void load()
    return () => request.abort()
  }, [journalPath, attempt])

  return (
    <main className="guild-main replay-page">
      <div className="replay-window">
        <header className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h1 className="panel-heading">Combat Replay</h1>
            {replay && <p className="break-words text-sm">{replay.encounter.title}</p>}
          </div>
          <a
            href={journalPath}
            className={buttonClass + ' shrink-0'}
            onClick={(event) => {
              if (!openedFromJournal || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
              event.preventDefault()
              window.close()
              if (!window.closed) {
                window.setTimeout(() => {
                  if (!window.closed) window.location.assign(journalPath)
                }, 100)
              }
            }}
          >
            Back to Journal
          </a>
        </header>
        {replay ? (
          <ReplayPlayback replay={replay} />
        ) : error ? (
          <div className="space-y-2">
            <p role="alert">
              {error === 'sign_in'
                ? 'Sign in to watch this replay.'
                : error === 'unavailable'
                  ? 'This replay is unavailable.'
                  : 'Could not load this replay.'}
            </p>
            {error === 'sign_in' && (
              <a href="/login" className={buttonClass}>
                Sign In
              </a>
            )}
            {error === 'retry' && (
              <button
                type="button"
                className={buttonClass}
                onClick={() => {
                  setError(undefined)
                  setAttempt(attempt + 1)
                }}
              >
                Try Again
              </button>
            )}
          </div>
        ) : (
          <p role="status">Loading replay…</p>
        )}
      </div>
    </main>
  )
}

function ReplayPlayback({ replay }: { replay: ReplayData }) {
  const frames = useMemo(() => buildReplayFrames(replay.events), [replay.events])
  const roster = useMemo(() => new Map(replay.combatants.map((fighter) => [fighter.id, fighter])), [replay.combatants])
  const phases = useMemo(
    () =>
      frames.flatMap((frame, index) => (frame.events[0]?.type === 'wave_started' ? [{ wave: frame.wave, index }] : [])),
    [frames],
  )
  const [index, setIndex] = useState(0)
  const [playing, setPlaying] = useState(false)
  const [speed, setSpeed] = useState(1)
  const last = frames.length - 1
  const frame = frames[index]
  const raid = replay.raid
  const phaseLabel = (wave: number) => (raid ? raidPhaseLabel(wave - 1, 3) : 'Battle')
  const name = (id: string) => roster.get(id)?.name ?? id
  const laneName = (lane: number) => raid?.lanes[lane - 1] ?? (lane === 0 ? 'Shared Battle' : 'Lane ' + lane)
  const partyCount = new Set(
    replay.combatants.filter((fighter) => fighter.side === 'ally').map((fighter) => Math.ceil(fighter.slot / 4)),
  ).size

  const isQuest = partyCount === 1
  const isRaid = partyCount === 2
  const isSiege = partyCount > 2

  useEffect(() => {
    if (!playing || index === last) return
    const timeout = window.setTimeout(() => {
      setIndex(index + 1)
      if (index + 1 === last) setPlaying(false)
    }, 1800 / speed)
    return () => window.clearTimeout(timeout)
  }, [index, last, playing, speed])

  const seek = (position: number) => {
    setPlaying(false)
    setIndex(position)
  }
  const step = (direction: -1 | 1) => {
    let position = index + direction
    while (position > 0 && position < last && frames[position].events[0]?.type === 'turn_started') position += direction
    seek(position)
  }
  const visible = replay.combatants
    .filter((fighter) => frame.states[fighter.id])
    .sort((left, right) => left.slot - right.slot)
  const boss =
    raid && !frame.split && phaseLabel(frame.wave) === 'Boss'
      ? visible.find((fighter) => fighter.side === 'enemy')
      : undefined
  const partiesInLane = (lane: number) => {
    const parties = new Map<number, ReplayCombatant[]>()
    for (const fighter of visible) {
      if (fighter.side !== 'ally' || (frame.lanes[fighter.id] ?? 0) !== lane) continue
      const party = Math.ceil(fighter.slot / 4)
      const members = parties.get(party) ?? []
      members.push(fighter)
      parties.set(party, members)
    }
    return [...parties.entries()].sort(([first], [second]) => first - second)
  }
  const fightersInLane = (side: ReplayCombatant['side'], lane: number) =>
    visible.filter((fighter) => fighter.side === side && (frame.lanes[fighter.id] ?? 0) === lane)

  const fighterCards = (side: ReplayCombatant['side'], lane: number) => {
    const fighters = fightersInLane(side, lane)
    const compact = side === 'enemy' && fighters.length > 4

    return fighters.map((fighter) => (
      <ReplayFighter
        key={fighter.id}
        fighter={fighter}
        frame={frame}
        boss={fighter.id === boss?.id}
        compact={compact}
      />
    ))
  }
  const laneIds = (
    frame.split ? [...new Set(Object.values(frame.lanes))].sort((first, second) => first - second) : [0]
  ).filter((lane) => partiesInLane(lane).length > 0)
  const currentActor = frame.events[0]?.type === 'action' ? frame.actor : undefined
  const latest = frames
    .slice(Math.max(0, index - 5), index + 1)
    .flatMap((entry, offset, recent) =>
      entry.events.map((event) => ({
        seq: event.seq,
        text:
          event.type === 'wave_started' ? phaseLabel(event.wave) + ' begins' : replayEventText(event, name, laneName),
        active: offset === recent.length - 1,
      })),
    )
    .filter(({ text }) => text)
    .slice(-10)
    .reverse()

  return (
    <>
      <div className="min-h-0 space-y-3 overflow-y-auto overscroll-contain pr-1">
        <div className="flex flex-wrap items-baseline justify-between gap-2">
          <h3 className="panel-heading">
            {phaseLabel(frame.wave)}
            {index === last ? (
              <span>{replay.outcome === 'victory' ? ' · Victory' : ' · Defeat'}</span>
            ) : (
              frame.turn > 0 && ' · Turn ' + frame.turn
            )}
          </h3>
        </div>
        {/* <section className="parchment-inset space-y-1 px-2 py-1.5 text-sm" aria-label="Turn order">
          <h4 className="font-semibold">Turn Order</h4>
          <ol className="flex min-h-6 max-h-20 list-none flex-wrap content-start gap-1.5 overflow-y-auto">
            {frame.order.map((id) => {
              const current = id === currentActor
              const inactive =
                !frame.remaining.includes(id) || !frame.states[id]?.hp || frame.lanes[id] in frame.laneResults
              return (
                <li
                  key={id}
                  aria-current={current ? 'step' : undefined}
                  className={
                    'max-w-full border px-2 py-0.5 text-xs [overflow-wrap:anywhere] ' +
                    (current
                      ? 'border-amber-700 bg-amber-700/15 font-bold text-amber-100'
                      : inactive
                        ? 'border-[var(--panel-divider)] text-stone-400'
                        : 'border-[var(--line)] bg-amber-700/5 font-medium')
                  }
                >
                  {name(id)}
                </li>
              )
            })}
          </ol>
        </section> */}
        <div className="flex w-full min-w-0 flex-col items-start gap-3 lg:flex-row">
          {laneIds.map((lane) => {
            const parties = partiesInLane(lane)

            const partyColumns =
              parties.length === 1
                ? 'grid-cols-1'
                : parties.length === 2
                  ? 'grid-cols-1 sm:grid-cols-2'
                  : 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-3'

            return (
              <section
                key={lane}
                className={
                  'parchment-inset w-full min-w-0 lg:flex-1 lg:basis-0 ' +
                  (lane === 0 ? 'space-y-1 px-2 py-1.5' : 'space-y-2 p-2 sm:p-3')
                }
              >
                <div className="flex w-full min-w-0 flex-col gap-4 sm:gap-8">
                  <div className="w-full min-w-0">
                    <ol
                      className={
                        fightersInLane('enemy', lane).length === 1 && laneIds.length === 1
                          ? 'flex w-full min-w-0 justify-center [&>li]:w-1/3'
                          : fightersInLane('enemy', lane).length > 4
                            ? 'grid w-full min-w-0 grid-cols-2 gap-x-2 gap-y-3'
                            : 'flex flex-wrap justify-center gap-x-2 gap-y-3 [&>li]:w-full [&>li]:max-w-[200px]'
                      }
                    >
                      {fighterCards('enemy', lane)}
                    </ol>
                  </div>

                  {isQuest ? (
                    <ReplayQuestParty fighters={parties.flatMap(([, fighters]) => fighters)} frame={frame} />
                  ) : (
                    <div className={'grid w-full min-w-0 gap-3 ' + partyColumns}>
                      {parties.map(([party, fighters]) => (
                        <ReplayRaidParty key={party} party={party} fighters={fighters} frame={frame} />
                      ))}
                    </div>
                  )}
                </div>
              </section>
            )
          })}
        </div>
        <details aria-label="Recent replay events" className="parchment-inset group">
          <summary className="parchment-inset-title flex cursor-pointer items-baseline gap-2 px-2 py-1.5 text-sm">
            <span aria-hidden="true" className="text-xs group-open:rotate-90">
              ▸
            </span>
            <span className="shrink-0 font-serif font-semibold">Recent Events</span>
            <span className="min-w-0 truncate text-xs text-stone-300 group-open:hidden">{latest[0]?.text}</span>
          </summary>
          <ol className="max-h-40 divide-y divide-[var(--panel-divider)] overflow-y-auto px-2 text-sm">
            {latest.map((event) => (
              <li
                key={event.seq}
                className={'py-1 ' + (event.active ? 'font-semibold text-amber-100' : 'text-stone-300')}
              >
                {event.text}
              </li>
            ))}
          </ol>
        </details>
      </div>
      <div className="parchment-inset space-y-2 p-3">
        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            className={buttonClass}
            onClick={() => {
              if (index === last) setIndex(0)
              setPlaying(!playing)
            }}
          >
            {playing ? 'Pause' : index === last ? 'Replay Again' : 'Play'}
          </button>
          <button type="button" className={buttonClass} disabled={index === 0} onClick={() => step(-1)}>
            Back
          </button>
          <button type="button" className={buttonClass} disabled={index === last} onClick={() => step(1)}>
            Next
          </button>
          <label className="ml-auto flex items-center gap-2 text-sm">
            Speed
            <select className={fieldClass} value={speed} onChange={(event) => setSpeed(Number(event.target.value))}>
              {[0.5, 1, 2, 4].map((rate) => (
                <option key={rate} value={rate}>
                  {rate}×
                </option>
              ))}
            </select>
          </label>
        </div>
        <label className="flex items-center gap-3 text-sm">
          <span>Timeline</span>
          <input
            type="range"
            min={0}
            max={last}
            value={index}
            onChange={(event) => seek(Number(event.target.value))}
            className="min-w-0 flex-1 accent-amber-700"
            aria-valuetext={
              phaseLabel(frame.wave) + ', turn ' + frame.turn + ', step ' + (index + 1) + ' of ' + frames.length
            }
          />
          <span className="tabular-nums">
            {index + 1} / {frames.length}
          </span>
        </label>
        {phases.length > 1 && (
          <div className="relative h-5 text-xs" aria-label="Encounter checkpoints">
            {phases.map(({ wave, index: position }) => (
              <button
                key={wave}
                type="button"
                onClick={() => seek(position)}
                aria-current={frame.wave === wave ? 'step' : undefined}
                className="absolute whitespace-nowrap underline-offset-2 hover:underline aria-[current=step]:font-bold"
                style={{
                  left: (100 * position) / Math.max(1, last) + '%',
                  transform: 'translateX(-' + (100 * position) / Math.max(1, last) + '%)',
                }}
              >
                {phaseLabel(wave)}
              </button>
            ))}
          </div>
        )}
      </div>
    </>
  )
}
