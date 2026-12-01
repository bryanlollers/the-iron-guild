import { AttributeBreakdown, CombatProfilePanel, TraitBadges } from './AdventurerTraits'
import { Tooltip } from '../../shared/components/Tooltip'
import { AdventurerStatus } from './AdventurerRecovery'
import { EquipmentPanel } from './EquipmentPanel'
import { ClassSkillsPanel } from './ClassSkillsPanel'
import { useCallback, useId, useRef, useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { ApiError, messageFor } from '../../shared/api/api'
import type { Guild } from '../guild/guildTypes'
import { adventurerApi, type Adventurer } from './adventurerApi'
import type { ClassCode } from '../combat/combatProfile'
import { ClassFilter } from '../combat/ClassFilter'
import { GuildModal, ReadState, buttonClass, fieldClass, linkClass, panelClass } from '../../shared/components/guildUi'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

function progressLabel(adventurer: Adventurer) {
  return adventurer.next_level_xp === null
    ? 'Level Cap Reached'
    : adventurer.xp + ' / ' + adventurer.next_level_xp + ' XP'
}

const rosterClassOrder: ClassCode[] = ['warrior', 'ranger', 'mage', 'cleric']

export function RosterScreen({ guild }: { guild: Guild }) {
  const activeExpeditionKey = guild.active_expeditions.map(({ id }) => id).join(',')

  const loadRoster = useCallback(
    (signal: AbortSignal) => adventurerApi.roster(signal),
    [guild.hall.level, guild.roster_count, activeExpeditionKey],
  )

  const { data, error, retry } = useGuildRead(loadRoster, {
    keepDataOnRetry: true,
  })
  const [selectedClass, setSelectedClass] = useState<ClassCode | 'all'>('all')
  const classGroups = rosterClassOrder
    .filter((classCode) => selectedClass === 'all' || classCode === selectedClass)
    .map((classCode) => ({
      classCode,
      members: (data ?? [])
        .filter((member) => member.class_code === classCode)
        .sort((first, second) => second.combat_power - first.combat_power),
    }))
    .filter(({ members }) => members.length > 0)

  return (
    <>
      <div className={panelClass + ' flex flex-wrap items-center justify-between gap-3'}>
        <p>
          {guild.roster_count} / {guild.hall.roster_capacity} roster slots filled
        </p>
        <ClassFilter value={selectedClass} onChange={setSelectedClass} />
      </div>
      {error && data && <ReadState error={error} retry={retry} />}

      {!data ? (
        <ReadState error={error} retry={retry} />
      ) : classGroups.length ? (
        classGroups.map(({ classCode, members }) => (
          <section key={classCode} aria-labelledby={'roster-' + classCode}>
            <div className="achievement-section-header mb-3 pb-2">
              <h2 id={'roster-' + classCode} className="panel-heading capitalize">
                {classCode}
              </h2>
            </div>
            <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
              {members.map((adventurer) => (
                <li
                  key={adventurer.id}
                  className={
                    panelClass + ' flex flex-col gap-2' + (adventurer.special_recruit ? ' special-recruit-card' : '')
                  }
                >
                  <div className="min-w-0 [overflow-wrap:anywhere]">
                    <h3 className="font-serif text-lg font-semibold leading-tight">
                      <Link className="ui-title-link" to={'/roster/' + adventurer.id}>
                        {adventurer.name}
                      </Link>
                    </h3>
                    <div className="flex items-center gap-2">
                      <p className="min-w-0 text-sm capitalize text-stone-300">
                        Level {adventurer.level} {adventurer.class_code} ·{' '}
                        <span className="whitespace-nowrap font-semibold text-amber-100">
                          {adventurer.combat_power.toLocaleString()} CP
                        </span>
                      </p>
                      <TraitBadges traits={adventurer.traits} />
                    </div>
                  </div>
                  <AttributeBreakdown profile={adventurer.combat_profile} traits={adventurer.traits} compact />
                  <div className="flex flex-wrap items-baseline justify-between gap-x-2 [&>span]:mt-0">
                    <p className="text-xs text-stone-300">{progressLabel(adventurer)}</p>
                    <AdventurerStatus member={adventurer} />
                  </div>
                </li>
              ))}
            </ul>
          </section>
        ))
      ) : (
        <p className="text-stone-300">{data.length ? 'No adventurers match this class.' : 'Your roster is empty.'}</p>
      )}
    </>
  )
}

export function AdventurerScreen({
  id,
  hallLevel,
  activeExpeditionKey,
}: {
  id: string
  hallLevel: number
  activeExpeditionKey: string | undefined
}) {
  const load = useCallback(
    (signal: AbortSignal) => adventurerApi.adventurer(id, signal),
    [id, hallLevel, activeExpeditionKey],
  )

  const { data, error, retry } = useGuildRead(load, {
    keepDataOnRetry: true,
  })
  const navigate = useNavigate()
  const dismissDialog = useRef<HTMLDialogElement>(null)
  const confirmationId = useId()
  const [confirmation, setConfirmation] = useState('')
  const [dismissing, setDismissing] = useState(false)
  const [dismissError, setDismissError] = useState('')

  async function dismiss(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!data || data.busy || dismissing || confirmation !== 'DISMISS') return

    setDismissing(true)
    setDismissError('')
    try {
      await adventurerApi.dismissAdventurer(id, confirmation)
      dismissDialog.current?.close()
      navigate('/adventurers', { replace: true })
    } catch (failure) {
      setDismissError(messageFor(failure))
      if (failure instanceof ApiError && failure.status === 409) retry()
      setDismissing(false)
    }
  }

  return (
    <GuildPage
      title={data?.name ?? 'Adventurer'}
      art="adventurer"
      actions={
        <Link to="/adventurers" className={buttonClass}>
          Back to Roster
        </Link>
      }
    >
      {error && data && <ReadState error={error} retry={retry} />}
      {!data ? (
        <ReadState error={error} retry={retry} />
      ) : (
        <>
          <div className={panelClass}>
            <div className="flex items-start gap-2">
              <div className="min-w-0 [overflow-wrap:anywhere]">
                <p className="capitalize text-lg">
                  Level {data.level} {data.class_code}
                </p>
                <p className="mt-1 text-sm text-stone-300">{progressLabel(data)}</p>
                <AdventurerStatus member={data} />
              </div>
              <TraitBadges traits={data.traits} />
            </div>
            <dl className="parchment-inset mt-4 flex flex-wrap items-baseline justify-between gap-2 px-3 py-2">
              <dt className="font-serif font-semibold">
                <Tooltip
                  className="stat-tooltip-trigger"
                  description="A readiness score based on level, permanent attributes, equipment, and combat stats."
                >
                  Combat Power
                </Tooltip>
              </dt>
              <dd className="text-lg font-semibold tabular-nums">{data.combat_power.toLocaleString()}</dd>
            </dl>
            <section className="panel-divider mt-5 pt-4">
              <h2 className="panel-heading mb-3">Character Stats</h2>
              <AttributeBreakdown profile={data.combat_profile} traits={data.traits} />
            </section>
            <div className="mt-5">
              <CombatProfilePanel profile={data.combat_profile} />
            </div>
          </div>
          {error && (
            <p role="alert" className="text-sm text-red-300">
              Could not refresh the adventurer.{' '}
              <button type="button" className={linkClass} onClick={retry}>
                Try Again
              </button>
            </p>
          )}
          <EquipmentPanel adventurer={data} onChanged={retry} />
          <ClassSkillsPanel skills={data.combat_profile.skills} opening={data.combat_profile.opening_skill} />
          {!data.busy && (
            <div className="flex justify-end">
              <button
                type="button"
                className={linkClass}
                onClick={() => {
                  setConfirmation('')
                  setDismissError('')
                  dismissDialog.current?.showModal()
                }}
              >
                Dismiss Adventurer
              </button>
            </div>
          )}
        </>
      )}
      <GuildModal dialogRef={dismissDialog} title="Dismiss Adventurer?" busy={dismissing}>
        <p className="mt-2 break-words">
          {data?.name} will leave the roster, their quest parties, and their raid groups. Their equipment will return to
          the stash, and their name will be retired. Empty parties and raid groups will be removed.
        </p>
        <form onSubmit={(event) => void dismiss(event)}>
          <label className="mt-4 block" htmlFor={confirmationId}>
            Type <strong>DISMISS</strong> to confirm.
          </label>
          <input
            id={confirmationId}
            className={fieldClass + ' mt-1'}
            value={confirmation}
            onChange={(event) => setConfirmation(event.target.value)}
            disabled={dismissing}
            autoComplete="off"
            spellCheck={false}
          />
          {dismissError && (
            <p role="alert" className="mt-3 text-red-300">
              {dismissError}
            </p>
          )}
          <div className="mt-5 flex flex-wrap justify-end gap-2">
            <button
              type="button"
              className={buttonClass}
              autoFocus
              disabled={dismissing}
              onClick={() => dismissDialog.current?.close()}
            >
              Cancel
            </button>
            <button
              type="submit"
              className={buttonClass}
              disabled={dismissing || !data || data.busy || confirmation !== 'DISMISS'}
            >
              {dismissing ? 'Dismissing…' : 'Dismiss Adventurer'}
            </button>
          </div>
        </form>
      </GuildModal>
    </GuildPage>
  )
}
