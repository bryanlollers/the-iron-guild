import { serverNow, useServerClock } from '../../shared/hooks/serverClock'
import { formatGold } from '../../shared/utils/goldFormat'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import type { Guild } from '../guild/guildTypes'
import { formationNames } from '../parties/partyApi'
import { expeditionApi, type Expedition } from './expeditionApi'
import { buttonClass, linkClass, panelClass, ReadState } from '../../shared/components/guildUi'
import { FormationList } from '../parties/FormationList'
import { formatCountdown } from '../../shared/utils/formatLabels'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { messageFor } from '../../shared/api/api'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { CombatJournal } from './CombatJournal'
import { EquipmentTooltip, equipmentDisplayName } from '../inventory/EquipmentTooltip'

function ExpeditionProgress({ startedAt, dueAt, now }: { startedAt: string; dueAt: number; now: number }) {
  const started = Date.parse(startedAt)
  const duration = dueAt - started
  if (!Number.isFinite(duration) || duration <= 0) return null

  return (
    <progress
      className="parchment-meter mt-1"
      aria-label="Expedition progress"
      max={duration}
      value={Math.min(duration, Math.max(0, now - started))}
    />
  )
}

const loadHistory = () => expeditionApi.history()

function progressFraction(entry: { started_at: string; due_at: string }, now: number) {
  const started = Date.parse(entry.started_at)
  const duration = Date.parse(entry.due_at) - started
  return duration > 0 ? Math.max(0, Math.min(1, (now - started) / duration)) : 0
}

function statusLabel(expedition: Pick<Expedition, 'status' | 'outcome'>) {
  return expedition.status === 'pending' ? 'On expedition' : expedition.outcome === 'victory' ? 'Victory' : 'Defeat'
}

export function ExpeditionHistory({ activeExpeditions }: { activeExpeditions: Guild['active_expeditions'] }) {
  const activeExpeditionKey = activeExpeditions.map(({ id }) => id).join(',')

  const [pageCount, setPageCount] = useState(1)

  const load = useCallback(async () => {
    const first = await loadHistory()
    const entries = [...first.data]
    let cursor = first.meta.next_cursor

    for (let page = 1; page < pageCount && cursor; page++) {
      const result = await expeditionApi.history(cursor)
      entries.push(...result.data)
      cursor = result.meta.next_cursor
    }

    return {
      ...first,
      data: [...new Map(entries.map((entry) => [entry.id, entry])).values()],
      meta: {
        ...first.meta,
        next_cursor: cursor,
      },
    }
  }, [activeExpeditionKey, pageCount])

  const { data, error, retry } = useGuildRead(load, {
    keepDataOnRetry: true,
  })
  const cursor = data?.meta.next_cursor
  const now = useServerClock(activeExpeditions.length > 0)
  const activeIds = new Set(activeExpeditions.map((entry) => entry.id))
  const entries = [
    ...[...activeExpeditions]
      .sort(
        (a, b) => progressFraction(b, now) - progressFraction(a, now) || Date.parse(a.due_at) - Date.parse(b.due_at),
      )
      .map((entry) => ({ ...entry, status: 'pending' as const, outcome: null })),
    ...(data?.data ?? []).filter((entry) => !activeIds.has(entry.id)),
  ]

  return (
    <>
      {!data && <ReadState error={error} retry={retry} />}
      {data && !entries.length && (
        <div className="flex flex-wrap items-center gap-3">
          <p className="text-stone-300">No expeditions yet.</p>
          <Link to="/contract-board" className={buttonClass}>
            Browse Quests
          </Link>
        </div>
      )}
      {entries.length > 0 && (
        <ul className="grid gap-3 sm:grid-cols-2">
          {entries.map((entry) => {
            const dueAt = Date.parse(entry.due_at)
            const remaining = Math.ceil((dueAt - now) / 1000)
            return (
              <li className={panelClass} key={entry.id}>
                <Link
                  to={'/expeditions/' + entry.id}
                  state={{ returnTo: '/contract-board?tab=expeditions' }}
                  className="ui-title-link font-semibold"
                >
                  {entry.quest_title}
                </Link>
                <div className="parchment-inset mt-2 px-3 py-2">
                  <p className="break-words text-stone-300">
                    {entry.party_name && entry.party_name + ' · '}
                    <span className={entry.status === 'pending' ? 'availability-status' : undefined}>
                      {statusLabel(entry)}
                    </span>
                  </p>
                  {entry.status === 'pending' ? (
                    <>
                      <span role="timer" className="text-sm text-stone-400 tabular-nums">
                        {remaining > 0 ? formatCountdown(remaining) + ' remaining' : 'Resolving…'}
                      </span>
                      <ExpeditionProgress startedAt={entry.started_at} dueAt={dueAt} now={now} />
                    </>
                  ) : (
                    'completed_at' in entry && (
                      <time className="text-sm text-stone-400" dateTime={entry.completed_at ?? entry.started_at}>
                        {new Date(entry.completed_at ?? entry.started_at).toLocaleString()}
                      </time>
                    )
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}
      {error && data && <ReadState error={error} retry={retry} />}

      {cursor && (
        <button
          type="button"
          className={buttonClass}
          disabled={Boolean(error)}
          onClick={() => setPageCount((previous) => previous + 1)}
        >
          Load More Expeditions
        </button>
      )}
    </>
  )
}

function Journal({ expedition }: { expedition: Expedition }) {
  const { id } = expedition
  const load = useCallback(() => expeditionApi.journal(id), [id])
  const { data, error, retry } = useGuildRead(load)

  if (!data) return <ReadState error={error} retry={retry} />

  const totalXp = data.rewards.xp_awards.reduce((total, award) => total + award.xp_gained, 0)
  const loot = data.rewards.loot
  const equipment = loot?.equipment

  return (
    <>
      <section className={panelClass}>
        <h2 className="panel-heading">{data.rewards.cleared_waves ? 'Siege Results' : 'Rewards'}</h2>
        {data.rewards.cleared_waves ? (
          <p className="mt-2 text-stone-300">{data.rewards.cleared_waves.length} / 8 areas cleared</p>
        ) : (
          <p className="mt-2 text-stone-300">
            {data.rewards.adventurer_pay
              ? formatGold(data.rewards.gold) + ' gold added to treasury'
              : formatGold(data.rewards.gold) + ' gold'}{' '}
            · {totalXp} XP earned by the party
            {loot && (
              <> · {equipment ? <EquipmentTooltip item={equipment} inline /> : equipmentDisplayName(loot.name)}</>
            )}
          </p>
        )}
        {!!data.rewards.adventurer_pay && (
          <details className="mt-2 text-sm text-stone-300">
            <summary className="cursor-pointer">
              {formatGold(data.rewards.gross_gold ?? data.rewards.gold + data.rewards.adventurer_pay)} gold earned
              &middot; {formatGold(data.rewards.adventurer_pay)} gold paid to adventurers
            </summary>
            <ul className="mt-2 space-y-1" aria-label="Adventurer pay">
              {data.rewards.pay_awards?.map((award) => (
                <li key={award.adventurer_id}>
                  {award.name} &middot; {formatGold(award.gold)} gold
                </li>
              ))}
            </ul>
          </details>
        )}
        {!!data.rewards.siege_loot?.length && (
          <ul aria-label="Siege equipment recovered" className="mt-2 text-stone-300">
            {data.rewards.siege_loot.map((item) => (
              <li key={item.item_id}>
                Wave {item.wave} ·{' '}
                {item.equipment ? <EquipmentTooltip item={item.equipment} inline /> : equipmentDisplayName(item.name)}
              </li>
            ))}
          </ul>
        )}
        {!!data.rewards.materials?.length && (
          <ul aria-label="Materials recovered" className="mt-2 text-stone-300">
            {data.rewards.materials.map((material) => (
              <li key={material.code}>
                {material.quantity} × {material.name}
              </li>
            ))}
          </ul>
        )}
      </section>
      <CombatJournal journal={data} />
    </>
  )
}

export function ExpeditionScreen({ id, onGuildChanged }: { id: string; onGuildChanged: () => void }) {
  const [expedition, setExpedition] = useState<Expedition>()
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)
  const refresh = useRef<() => void>(() => {})
  const previousStatus = useRef<Expedition['status'] | undefined>(undefined)
  const location = useLocation()
  const returnTo = location.state?.returnTo
  const fromLog = returnTo === '/contract-board?tab=expeditions' || returnTo === '/guild/hall?tab=expeditions'
  const fromBoard =
    !fromLog &&
    typeof returnTo === 'string' &&
    (returnTo === '/contract-board' || returnTo.startsWith('/contract-board?'))
  const returnToSiege = !fromLog && Boolean(expedition?.siege_formations)
  const backTo = fromBoard
    ? returnTo
    : returnToSiege
      ? '/contract-board?tab=siege'
      : !fromLog && expedition?.is_raid
        ? '/contract-board?tab=raids'
        : '/contract-board?tab=expeditions'
  const backLabel = fromBoard
    ? 'Back to Contract Board'
    : returnToSiege
      ? 'Back to Siege'
      : !fromLog && expedition?.is_raid
        ? 'Back to Dungeon Raids'
        : 'Back to Expedition Logs'
  const pending = expedition?.status === 'pending'
  const clock = useServerClock(pending)
  const deadline = expedition ? Date.parse(expedition.due_at) : 0
  const seconds = Math.max(0, Math.ceil((deadline - clock) / 1000))
  const formationName =
    expedition?.formation_type === 'vanguard'
      ? 'Vanguard'
      : expedition?.formation_type === 'rear_guard'
        ? 'Rear Guard'
        : expedition
          ? formationNames[expedition.formation_type]
          : ''

  useEffect(() => {
    const abort = new AbortController()
    let loading = false
    const load = async () => {
      if (loading) return
      loading = true
      try {
        const data = await expeditionApi.get(id, abort.signal)
        if (abort.signal.aborted) return
        setExpedition(data)
        setError('')
        if (data.status === 'completed' && previousStatus.current !== 'completed') onGuildChanged()
        previousStatus.current = data.status
      } catch (failure) {
        if (!abort.signal.aborted) setError(messageFor(failure))
      } finally {
        loading = false
      }
    }

    refresh.current = () => void load()
    const onVisible = () => {
      if (!document.hidden && previousStatus.current === 'pending') void load()
    }
    const interval = window.setInterval(onVisible, 5000)
    window.addEventListener('focus', onVisible)
    document.addEventListener('visibilitychange', onVisible)
    void load()

    return () => {
      abort.abort()
      window.clearInterval(interval)
      window.removeEventListener('focus', onVisible)
      document.removeEventListener('visibilitychange', onVisible)
    }
  }, [id, attempt, onGuildChanged])

  useEffect(() => {
    if (!pending) return
    const delay = deadline - serverNow()
    const due =
      delay > 0
        ? window.setTimeout(() => {
            if (!document.hidden) refresh.current()
          }, delay)
        : undefined
    return () => {
      window.clearTimeout(due)
    }
  }, [pending, deadline])

  return (
    <GuildPage
      title={expedition?.quest_title ?? 'Expedition'}
      art="expedition"
      actions={
        <Link className={buttonClass} to={backTo}>
          {backLabel}
        </Link>
      }
    >
      {!expedition ? (
        <ReadState
          error={error}
          retry={() => {
            setError('')
            setAttempt((value) => value + 1)
          }}
        />
      ) : (
        <>
          <section className={panelClass}>
            <p className="break-words text-stone-300">
              {expedition.party_name} ·{' '}
              <span className={pending ? 'availability-status' : undefined}>{statusLabel(expedition)}</span>
            </p>
            {expedition.siege_formations ? (
              <div className="mt-3 grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                {expedition.siege_formations.map((formation, index) => (
                  <section key={index} className="expedition-lane min-w-0">
                    <h2 className="text-sm font-semibold">Party {'ABCDEF'[index]}</h2>
                    <p className="text-sm text-stone-300">{formationNames[formation]} Formation</p>
                    <FormationList
                      members={expedition.members
                        .slice(index * 4, index * 4 + 4)
                        .map((member) => ({ ...member, slot: member.slot - index * 4 }))}
                    />
                  </section>
                ))}
              </div>
            ) : expedition.second_formation_type ? (
              <div className="mt-3 grid gap-4 lg:grid-cols-2">
                {[0, 4].map((start) => (
                  <section key={start} className="expedition-lane min-w-0">
                    <h2 className="text-sm font-semibold">
                      {expedition.lanes?.[start / 4] ?? (start === 0 ? 'Lane 1' : 'Lane 2')} · Party{' '}
                      {(start === 0) !== Boolean(expedition.swapped_lanes) ? 'A' : 'B'}
                    </h2>
                    <p className="text-sm text-stone-300">
                      {start === 0 ? formationName : formationNames[expedition.second_formation_type!]} Formation
                    </p>
                    <FormationList
                      members={expedition.members
                        .slice(start, start + 4)
                        .map((member) => ({ ...member, slot: member.slot - start }))}
                    />
                  </section>
                ))}
              </div>
            ) : (
              <>
                <p className="mt-1 text-sm text-stone-300">{formationName} Formation</p>
                <FormationList members={expedition.members} />
              </>
            )}
            {pending && (
              <div className="mt-2">
                {seconds > 0 ? (
                  <p role="timer" className="tabular-nums">
                    {formatCountdown(seconds)} remaining
                  </p>
                ) : (
                  <p role="status">Processing the expedition…</p>
                )}
                <ExpeditionProgress startedAt={expedition.started_at} dueAt={deadline} now={clock} />
              </div>
            )}
            {error && (
              <p className="mt-2 text-red-300" role="alert">
                {error}{' '}
                <button className={linkClass} onClick={() => refresh.current()}>
                  Try Again
                </button>
              </p>
            )}
          </section>
          {!pending && <Journal key={id} expedition={expedition} />}
        </>
      )}
    </GuildPage>
  )
}
