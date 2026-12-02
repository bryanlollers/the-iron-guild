import { serverNow, useDeadlineClock } from '../../shared/hooks/serverClock'
import { formatGold } from '../../shared/utils/goldFormat'
import { useCallback, useEffect, useState } from 'react'
import { Link, NavLink } from 'react-router-dom'
import { accountApi, type Session } from '../auth/accountApi'
import { ApiError } from '../../shared/api/api'
import type { Guild } from './guildTypes'
import { formatCountdown, rankLabel } from '../../shared/utils/formatLabels'
import { GuildPageHeader } from '../../shared/layouts/GuildPage'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { recoveryDeadline } from '../adventurers/AdventurerRecovery'
import { workshopApi } from '../workshop/workshopApi'
import { adventurerApi, type Adventurer } from '../adventurers/adventurerApi'
import { GuildActivityFeed } from './GuildActivityFeed'
import { NotificationDot, type NotificationSection } from '../notifications/GuildNotifications'
import guildCrest from '../../../images/guild-crest.png'

const guildLinks = [
  { to: '/guild', label: 'Overview' },
  { to: '/adventurers', label: 'Adventurers' },
  { to: '/parties', label: 'Lineups' },
  { to: '/contract-board', label: 'Contract Board' },
  { to: '/inventory', label: 'Inventory' },
  { to: '/workshop', label: 'Workshop' },
  { to: '/guild/hall', label: 'Guild Hall' },
]

const notificationSections: Record<string, NotificationSection[]> = {
  '/adventurers': ['roster'],
  '/workshop': ['workshop'],
  '/guild/hall': ['hall'],
}

export function GuildBrand() {
  return (
    <span className="guild-brand">
      <img className="guild-mark" src={guildCrest} width="40" height="40" alt="" />
      The Iron Guild
    </span>
  )
}

export function GuildSidebar({
  session,
  onLogout,
  unread,
  markSectionsRead,
}: {
  session: Session
  onLogout: () => void
  unread: Partial<Record<NotificationSection, number>>
  markSectionsRead: (sections: NotificationSection[]) => Promise<void>
}) {
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  async function logout() {
    setSubmitting(true)
    setError('')
    try {
      await accountApi.logout()
      onLogout()
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 401) onLogout()
      else setError('Could not sign out. Try again.')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <aside className="guild-sidebar">
      <Link to="/guild" className="sidebar-brand">
        <GuildBrand />
      </Link>
      <nav aria-label="Guild navigation" className="guild-navigation">
        {guildLinks.map(({ to, label }) => {
          const sections = notificationSections[to] ?? []
          const hasUnread =
            sections.some((section) => unread[section]) ||
            (to === '/guild/hall' && !!unread.achievements) ||
            (to === '/adventurers' && !!unread.recruitment) ||
            (to === '/contract-board' && !!(unread.expeditions || unread.raids))
          return (
            <NavLink key={to} end={to === '/guild'} to={to} onClick={() => void markSectionsRead(sections)}>
              {label}
              {hasUnread && <NotificationDot />}
            </NavLink>
          )
        })}
      </nav>
      <div className="guild-account">
        <div className="account-identity">
          <span className="account-avatar" aria-hidden="true">
            {Array.from(session.user.display_name)[0]?.toUpperCase()}
          </span>
          <div className="min-w-0">
            <p className="truncate font-semibold">{session.user.display_name}</p>
            <p className="text-xs text-stone-400">Guildmaster</p>
          </div>
        </div>
        <button type="button" className="guild-sign-out" onClick={() => void logout()} disabled={submitting}>
          {submitting ? 'Signing Out…' : 'Sign Out'}
        </button>
        {error && (
          <p className="account-error text-xs text-red-300" role="alert">
            {error}
          </p>
        )}
      </div>
    </aside>
  )
}

const loadWorkshop = (signal?: AbortSignal) => workshopApi.board(undefined, false, signal)

type OverviewTimer = {
  id: string
  title: string
  detail: string
  to: string
  deadline: number
  finishing: string
  hideWhenElapsed?: boolean
}

function ActiveTimers({
  guild,
  roster,
  onGuildChanged,
}: {
  guild: Guild
  roster: Adventurer[] | null
  onGuildChanged: () => void
}) {
  const activeExpeditionKey = guild.active_expeditions.map(({ id }) => id).join(',')

  const loadWorkshopData = useCallback((signal: AbortSignal) => loadWorkshop(signal), [activeExpeditionKey])

  const workshop = useGuildRead(loadWorkshopData, {
    keepDataOnRetry: true,
  })
  const job = workshop.data?.jobs.find((entry) => !entry.completed_at)
  const construction = guild.hall.upgrade_in_progress
  const research = guild.hall.research_in_progress
  const jobDue = job ? Date.parse(job.due_at) : undefined
  const researchDue = research ? Date.parse(research.due_at) : undefined

  useEffect(() => {
    const refreshes = [
      [jobDue, workshop.retry],
      [researchDue, onGuildChanged],
    ] as const
    const timeouts = refreshes.flatMap(([deadline, refresh]) =>
      deadline !== undefined && Number.isFinite(deadline)
        ? [window.setTimeout(refresh, Math.max(0, deadline - serverNow()) + 250)]
        : [],
    )
    return () => timeouts.forEach((timeout) => window.clearTimeout(timeout))
  }, [jobDue, researchDue, workshop.retry, onGuildChanged])

  const timers: OverviewTimer[] = guild.active_expeditions.map((expedition) => ({
    id: 'expedition:' + expedition.id,
    title: expedition.quest_title,
    detail: expedition.party_name
      ? (expedition.is_raid ? 'Raid Group' : 'Party') + ' · ' + expedition.party_name
      : 'Expedition',
    to: '/expeditions/' + expedition.id,
    deadline: Date.parse(expedition.due_at),
    finishing: 'Resolving…',
  }))

  if (construction)
    timers.push({
      id: 'construction',
      title: 'Guild Hall Upgrade',
      detail: 'Level ' + construction.target_level,
      to: '/guild/hall',
      deadline: Date.parse(construction.due_at),
      finishing: 'Completing…',
    })
  if (research && researchDue !== undefined)
    timers.push({
      id: 'research',
      title: research.name + ' ' + rankLabel(research.rank),
      detail: 'Guild Research',
      to: '/guild/hall?tab=research',
      deadline: researchDue,
      finishing: 'Completing…',
    })
  if (job && jobDue !== undefined)
    timers.push({
      id: 'workshop:' + job.id,
      title: job.quantity + ' × ' + job.name,
      detail: job.kind === 'forge' ? 'Crafting' : 'Processing Materials',
      to: job.kind === 'forge' ? '/workshop' : '/workshop?tab=process',
      deadline: jobDue,
      finishing: 'Finishing…',
    })
  for (const member of roster ?? []) {
    const deadline = recoveryDeadline(member)
    if (deadline > 0)
      timers.push({
        id: 'recovery:' + member.id,
        title: member.name,
        detail: 'Recovering',
        to: '/roster/' + member.id,
        deadline,
        finishing: '',
        hideWhenElapsed: true,
      })
  }

  const now = useDeadlineClock(timers.map(({ deadline }) => deadline))
  const visibleTimers = timers
    .filter(({ deadline, hideWhenElapsed }) => Number.isFinite(deadline) && (!hideWhenElapsed || deadline > now))
    .sort((left, right) => left.deadline - right.deadline)

  if (!visibleTimers.length) return null

  return (
    <section className="ui-panel mb-6" aria-labelledby="overview-timers-title">
      <h2 id="overview-timers-title" className="panel-heading">
        Ongoing
      </h2>
      <ul className="overview-expedition-list mt-2">
        {visibleTimers.map(({ id, title, detail, to, deadline, finishing }) => {
          const remaining = Math.ceil((deadline - now) / 1000)
          return (
            <li key={id} className="overview-expedition-row">
              <div className="min-w-0 break-words">
                <Link className="ui-title-link font-semibold" to={to}>
                  {title}
                </Link>
                <p className="text-sm text-stone-400">{detail}</p>
              </div>
              <span role="timer" className="shrink-0 text-sm tabular-nums">
                {remaining > 0 ? formatCountdown(remaining) + ' remaining' : finishing}
              </span>
            </li>
          )
        })}
      </ul>
    </section>
  )
}

export function GuildOverview({ session, onGuildChanged }: { session: Session; onGuildChanged: () => void }) {
  const { guild } = session
  const loadRoster = useCallback((signal: AbortSignal) => adventurerApi.roster(signal), [guild])
  const roster = useGuildRead(loadRoster, { keepDataOnRetry: true })
  const totalCombatPower = roster.data?.reduce((total, member) => total + member.combat_power, 0)
  const openSlots = guild.hall.roster_capacity - guild.roster_count
  const upgrade = guild.hall.next_upgrade
  const construction = guild.hall.upgrade_in_progress
  const hallStatus = construction
    ? 'Building Level ' + construction.target_level
    : upgrade
      ? 'Next Upgrade: Level ' + upgrade.target_level + ' · ' + formatGold(upgrade.cost_gold) + ' gold'
      : 'Maximum Hall Level'
  const shortcuts = [
    { to: '/adventurers', title: 'Adventurer Roster', description: 'Review combat power, class skills, and recovery.' },
    {
      to: '/adventurers?tab=recruitment',
      title: 'Recruit Adventurers',
      description: 'Compare candidates and hire new adventurers.',
      status:
        openSlots > 0
          ? openSlots + (openSlots === 1 ? ' roster slot available' : ' roster slots available')
          : 'Roster full',
    },
    {
      to: '/inventory',
      title: 'Inventory',
      description: 'Browse equipment in the stash and materials brought back from expeditions.',
    },
    { to: '/parties', title: 'Quest Parties', description: 'Arrange up to four adventurers for quest expeditions.' },
    {
      to: '/parties?kind=raid',
      title: 'Raid Groups',
      description: 'Assemble eight adventurers for dungeon raids.',
      locked: guild.hall.level < guild.hall.raid_unlock_level,
      status:
        guild.hall.level < guild.hall.raid_unlock_level
          ? `Unlocks at Guild Hall Level ${guild.hall.raid_unlock_level}`
          : undefined,
    },
    {
      to: '/guild/hall',
      title: 'Guild Hall',
      description: 'Review upgrade requirements and upcoming unlocks.',
      status: hallStatus,
    },
  ]

  return (
    <section className="guild-page">
      <GuildPageHeader title="Guild Overview" art="overview" />
      <div className="page-parchment">
        <section className="ui-panel overview-ledger" aria-labelledby="overview-guild-name">
          <div className="overview-identity">
            <h2 id="overview-guild-name">{guild.name}</h2>
            <p>Guildmaster {session.user.display_name}</p>
            {guild.achievement_title && <p className="font-semibold">{guild.achievement_title}</p>}
          </div>
          <dl className="overview-metrics parchment-inset">
            <div className="metric">
              <dt>Treasury</dt>
              <dd>
                {formatGold(guild.gold)}
                <span> gold</span>
              </dd>
            </div>
            <div className="metric">
              <dt>Adventurers</dt>
              <dd>
                {guild.roster_count}
                <span> / {guild.hall.roster_capacity}</span>
              </dd>
            </div>
            <div className="metric">
              <dt>Total Combat Power</dt>
              <dd>
                {totalCombatPower !== undefined ? (
                  totalCombatPower.toLocaleString()
                ) : roster.error ? (
                  <button type="button" className="text-sm underline" onClick={roster.retry}>
                    Retry
                  </button>
                ) : (
                  <span role="status">Loading…</span>
                )}
              </dd>
            </div>
            <div className="metric">
              <dt>Guild Hall</dt>
              <dd>Level {guild.hall.level}</dd>
            </div>
          </dl>
        </section>
        <ActiveTimers key={guild.id} guild={guild} roster={roster.data} onGuildChanged={onGuildChanged} />
        <section className="guild-actions" aria-labelledby="guild-actions-title">
          <h2 id="guild-actions-title" className="panel-heading">
            Manage Your Guild
          </h2>
          <div className="action-grid">
            {shortcuts.map(({ to, title, description, status, locked }) => {
              const content = (
                <>
                  <span className="guild-action-copy">
                    <strong>{title}</strong>
                    <span className="action-description">{description}</span>
                  </span>
                  {status && <span className="guild-action-status parchment-inset">{status}</span>}
                </>
              )

              return locked ? (
                <div key={to} className="ui-panel guild-action" aria-disabled="true">
                  {content}
                </div>
              ) : (
                <Link key={to} to={to} className="ui-panel guild-action">
                  {content}
                </Link>
              )
            })}
          </div>
        </section>
        <GuildActivityFeed
          key={guild.id}
          refreshKey={[
            guild.roster_count,
            guild.active_expeditions.map((expedition) => expedition.id).join(','),
            guild.hall.level,
            construction?.target_level,
          ].join(':')}
        />
      </div>
    </section>
  )
}
