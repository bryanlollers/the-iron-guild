import { serverNow, useServerClock } from '../../shared/hooks/serverClock'
import { formatGold } from '../../shared/utils/goldFormat'
import { useEffect, useState } from 'react'
import { formationNames, formationRanks, type FormationType } from '../parties/partyApi'
import { ReadState, buttonClass, panelClass } from '../../shared/components/guildUi'
import { formatCountdown, rankLabel } from '../../shared/utils/formatLabels'
import { messageFor } from '../../shared/api/api'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { type ResearchBoard, type ResearchProject, researchApi } from './researchApi'

const formationUnlocks = (Object.keys(formationRanks) as FormationType[]).filter(
  (formation) => formationRanks[formation] > 0,
)

export function ResearchPanel({ onGuildChanged }: { onGuildChanged: () => void }) {
  const { data, error, retry } = useGuildRead(researchApi.board)
  const [updated, setUpdated] = useState<ResearchBoard>()
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const board = updated ?? data
  const active = board?.active
  const deadline = active ? Date.parse(active.due_at) : null
  const now = useServerClock(Boolean(deadline))
  const secondsLeft = Math.max(0, Math.ceil(((deadline ?? now) - now) / 1000))

  useEffect(() => {
    if (deadline === null) return
    const refresh = window.setTimeout(
      () => {
        setUpdated(undefined)
        retry()
        onGuildChanged()
      },
      Math.max(0, deadline - serverNow()) + 250,
    )
    return () => {
      window.clearTimeout(refresh)
    }
  }, [deadline, retry, onGuildChanged])

  async function start(code: string, rank: number) {
    setBusy(true)
    setFailure('')
    try {
      setUpdated(await researchApi.start(code, rank))
      onGuildChanged()
    } catch (reason) {
      setFailure(messageFor(reason))
    } finally {
      setBusy(false)
    }
  }

  if (!board) return <ReadState error={error} retry={retry} />
  const effectLabel = (project: ResearchProject, rank: number, value: number) => {
    if (project.code === 'speed') {
      const formation = formationUnlocks.find((entry) => formationRanks[entry] === rank)
      return formation ? 'Unlocks ' + formationNames[formation] : project.description
    }
    if (project.code === 'workshop_queue') return `+${value} Workshop waiting slot${value === 1 ? '' : 's'}`
    return value + (project.description.startsWith('%') ? '' : ' ') + project.description
  }

  return (
    <>
      <section className={panelClass}>
        <h2 className="panel-heading">Research Status</h2>
        <p>{formatGold(board.gold)} gold available</p>
        {active && (
          <div className="parchment-inset mt-3 space-y-3 px-3 py-3">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
              <p className="text-sm font-semibold">
                {active.name} {rankLabel(active.rank)}
              </p>
              <span role="timer" aria-label="Research time remaining" className="text-sm font-semibold tabular-nums">
                {secondsLeft > 0 ? formatCountdown(secondsLeft) + ' remaining' : 'Completing research…'}
              </span>
            </div>
            <progress
              className="parchment-meter"
              aria-label="Research progress"
              max={active.duration_seconds}
              value={Math.max(0, active.duration_seconds - secondsLeft)}
            />
          </div>
        )}
        {failure && (
          <p role="alert" className="mt-2 text-red-300">
            {failure}
          </p>
        )}
      </section>
      <ul className="grid gap-2 sm:grid-cols-2" aria-label="Research projects">
        {board.projects.map((project) => {
          const next = project.next
          const locked = next && next.hall_level > board.hall_level
          const inProgress = active?.name === project.name && active.rank === next?.rank
          const displayedRank = inProgress ? active.rank : project.rank || next?.rank || 1
          return (
            <li key={project.code} className={panelClass + ' research-card flex flex-col gap-1'}>
              <h2 className="font-serif text-base font-semibold">
                {project.name} {rankLabel(displayedRank)}
              </h2>
              {project.rank > 0 && project.effect !== null && (
                <p className="text-sm text-stone-300">
                  Current benefit &middot; {effectLabel(project, project.rank, project.effect)}
                </p>
              )}
              {next ? (
                <div className="mt-auto flex flex-wrap items-end justify-between gap-x-3 gap-y-1">
                  <div className="min-w-0">
                    <p className="text-sm">
                      Rank {rankLabel(next.rank)} &middot; {effectLabel(project, next.rank, next.effect)}
                    </p>
                    <p className="text-xs text-stone-300">
                      {formatGold(next.gold)} gold &middot; {next.seconds / 3600} hr
                      {locked && ' · Requires Guild Hall ' + next.hall_level}
                    </p>
                  </div>
                  {inProgress ? (
                    <span className="ml-auto text-sm font-semibold text-stone-300">Research in progress</span>
                  ) : (
                    <button
                      type="button"
                      className={buttonClass + ' ml-auto shrink-0'}
                      disabled={busy || !!active || !!locked || board.gold < next.gold}
                      onClick={() => void start(project.code, next.rank)}
                    >
                      Research
                    </button>
                  )}
                </div>
              ) : (
                <p className="text-xs text-stone-300">Research complete</p>
              )}
            </li>
          )
        })}
      </ul>
    </>
  )
}
