import { recruitmentApi } from './recruitmentApi'
import { serverNow, useServerClock } from '../../shared/hooks/serverClock'
import { formatGold } from '../../shared/utils/goldFormat'
import { AttributeBreakdown, TraitBadges } from '../adventurers/AdventurerTraits'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { ApiError, messageFor } from '../../shared/api/api'
import type { Guild } from '../guild/guildTypes'
import type { ClassCode } from '../combat/combatProfile'
import type { ToastMessage } from '../notifications/GuildNotifications'
import { ClassFilter } from '../combat/ClassFilter'
import { GuildModal, ReadState, buttonClass, fieldClass, linkClass, panelClass } from '../../shared/components/guildUi'
import { formatCountdown } from '../../shared/utils/formatLabels'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

function cleanAdventurerName(value: string) {
  return (value.match(/\p{L}\p{M}*| /gu) ?? []).join('')
}

export function RecruitmentScreen({
  guild,
  onGuildChanged,
  showToast,
}: {
  guild: Guild
  onGuildChanged: () => void
  showToast: (message: ToastMessage) => void
}) {
  const loadOffers = useCallback((signal: AbortSignal) => recruitmentApi.offers(signal), [guild.hall.level])
  const { data, error, retry } = useGuildRead(loadOffers, {
    keepDataOnRetry: true,
  })
  const [selectedClass, setSelectedClass] = useState<ClassCode | 'all'>('all')
  const candidates = data?.data.filter((candidate) => selectedClass === 'all' || candidate.class_code === selectedClass)
  const [hiring, setHiring] = useState<string>()
  const [failure, setFailure] = useState('')
  const [hireError, setHireError] = useState('')
  const dialog = useRef<HTMLDialogElement>(null)
  const [offerId, setOfferId] = useState<string>()
  const offer = data?.data.find((candidate) => candidate.id === offerId)
  const [name, setName] = useState('')
  const [updatingLock, setUpdatingLock] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  const busy = Boolean(hiring) || updatingLock || refreshing
  const now = useServerClock(Boolean(data))
  const locked = data?.data.some((candidate) => candidate.locked)
  const seconds = data ? Math.max(0, Math.ceil((Date.parse(data.meta.refresh_at) - now) / 1000)) : 0
  const full = guild.roster_count >= guild.hall.roster_capacity
  const canHire =
    !!offer &&
    !error &&
    !full &&
    !busy &&
    guild.gold >= offer.cost_gold &&
    (seconds > 0 || offer.locked) &&
    !!name.trim()

  useEffect(() => {
    if (!data) return
    const remaining = Date.parse(data.meta.refresh_at) - serverNow()
    const refresh = window.setTimeout(retry, Math.max(0, remaining) + 150)
    window.addEventListener('focus', retry)

    return () => {
      window.clearTimeout(refresh)
      window.removeEventListener('focus', retry)
    }
  }, [data, retry])

  async function toggleLock(id: string, next: boolean) {
    setUpdatingLock(true)
    setFailure('')
    try {
      await recruitmentApi.lockOffer(id, next)
    } catch (reason) {
      setFailure(
        reason instanceof ApiError && reason.status === 404
          ? 'That candidate is no longer available.'
          : messageFor(reason),
      )
    } finally {
      retry()
      setUpdatingLock(false)
    }
  }

  async function refreshOffers() {
    setRefreshing(true)
    setFailure('')
    try {
      await recruitmentApi.refreshOffers()
      retry()
    } catch (reason) {
      setFailure(messageFor(reason))
    } finally {
      setRefreshing(false)
    }
  }

  function chooseName(candidate: NonNullable<typeof candidates>[number]) {
    setOfferId(candidate.id)
    setName(cleanAdventurerName(candidate.name).trim())
    setHireError('')
    setFailure('')
    dialog.current?.showModal()
  }

  async function hire() {
    if (!offer || !canHire) return
    setHiring(offer.id)
    setHireError('')
    try {
      const hired = await recruitmentApi.recruit(offer.id, name.trim())
      dialog.current?.close()
      showToast({
        title: 'Adventurer Hired',
        message: hired.name + ' joined the guild.',
        destination: '/roster/' + hired.id,
      })
      retry()
      onGuildChanged()
    } catch (reason) {
      if (reason instanceof ApiError && reason.status === 404) {
        dialog.current?.close()
        setFailure('That candidate is no longer available. The board has been refreshed.')
        retry()
      } else {
        setHireError(reason instanceof ApiError ? (reason.fields.name?.[0] ?? messageFor(reason)) : messageFor(reason))
      }
      onGuildChanged()
    } finally {
      setHiring(undefined)
    }
  }

  return (
    <>
      <div className="flex w-full flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2">
          {data?.meta.can_refresh && (
            <button type="button" className={buttonClass} disabled={busy} onClick={() => void refreshOffers()}>
              {refreshing ? 'Refreshing…' : 'Refresh Recruits'}
            </button>
          )}
        </div>
        {data && (
          <p className="ml-auto text-right text-stone-300">
            Next refresh in{' '}
            <span role="timer" className="font-semibold tabular-nums">
              {seconds > 0 ? formatCountdown(seconds) : 'Refreshing?'}
            </span>{' '}
            · {locked ? '1' : '0'} / 1 candidate locked
          </p>
        )}
      </div>
      <div className={panelClass + ' flex flex-wrap items-center justify-between gap-3'}>
        <p>
          {formatGold(guild.gold)} gold{' '}
          <span className="text-stone-400">
            · {guild.roster_count} / {guild.hall.roster_capacity} roster slots filled
          </span>
        </p>
        <ClassFilter value={selectedClass} onChange={setSelectedClass} />
      </div>
      {full && <p className="text-stone-300">Your roster is full.</p>}
      {failure && (
        <p role="alert" className="text-red-300">
          {failure}
        </p>
      )}
      {error && data && <ReadState error={error} retry={retry} />}

      {!candidates ? (
        <ReadState error={error} retry={retry} />
      ) : candidates.length === 0 ? (
        <p className="text-stone-300">
          {selectedClass === 'all' ? 'No recruits are available.' : 'No recruits match this class.'}
        </p>
      ) : (
        <ul aria-label="Recruitment candidates" className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
          {candidates.map((candidate) => (
            <li
              key={candidate.id}
              className={
                panelClass +
                ' flex min-w-0 flex-col gap-1.5 p-2.5' +
                (candidate.special_recruit ? ' special-recruit-card' : '')
              }
            >
              <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                <div className="flex shrink-0 items-baseline gap-2">
                  <h2 className="font-serif text-base font-semibold capitalize">{candidate.class_code}</h2>
                  <p className="text-xs text-stone-300">Lv. {candidate.level}</p>
                </div>

                <TraitBadges traits={candidate.traits} />
              </div>

              <AttributeBreakdown profile={candidate.combat_profile} traits={candidate.traits} compact />

              <div className="mt-auto flex flex-wrap items-center justify-between gap-2">
                <button
                  type="button"
                  className={linkClass + ' text-sm disabled:opacity-50'}
                  aria-pressed={candidate.locked}
                  disabled={busy || Boolean(locked && !candidate.locked)}
                  onClick={() => void toggleLock(candidate.id, !candidate.locked)}
                >
                  {candidate.locked ? 'Unlock' : 'Lock'}
                </button>

                <button
                  type="button"
                  className={buttonClass + ' text-sm'}
                  disabled={busy || full || guild.gold < candidate.cost_gold}
                  onClick={() => chooseName(candidate)}
                >
                  {'Hire · ' + formatGold(candidate.cost_gold) + ' gold'}
                </button>
              </div>
            </li>
          ))}
        </ul>
      )}
      <GuildModal dialogRef={dialog} title="Name Your Adventurer" busy={Boolean(hiring)}>
        {offer && (
          <p className="mt-1 capitalize text-stone-300">
            Level {offer.level} {offer.class_code} · {formatGold(offer.cost_gold)} gold
          </p>
        )}
        {offerId && !offer && (
          <p role="alert" className="mt-2 text-red-300">
            This candidate is no longer available.
          </p>
        )}
        <form
          className="mt-4 space-y-4"
          onSubmit={(event) => {
            event.preventDefault()
            void hire()
          }}
        >
          <label className="block font-semibold">
            Adventurer Name
            <input
              className={fieldClass + ' mt-1 block font-normal'}
              value={name}
              required
              maxLength={60}
              disabled={Boolean(hiring)}
              onChange={(event) => setName(cleanAdventurerName(event.target.value))}
            />
          </label>
          {hireError && (
            <p role="alert" className="text-red-300">
              {hireError}
            </p>
          )}
          <div className="flex flex-wrap justify-end gap-2">
            <button
              type="button"
              className={buttonClass}
              disabled={Boolean(hiring)}
              onClick={() => dialog.current?.close()}
            >
              Cancel
            </button>
            <button type="submit" className={buttonClass} disabled={!canHire}>
              {hiring ? 'Hiring…' : 'Confirm Hire'}
            </button>
          </div>
        </form>
      </GuildModal>
    </>
  )
}
