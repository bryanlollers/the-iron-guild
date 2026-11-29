import { useServerClock } from '../../shared/hooks/serverClock'
import { formatGold } from '../../shared/utils/goldFormat'
import { AchievementPanel } from '../achievements/AchievementScreen'
import { NotificationDot, type NotificationSection } from '../notifications/GuildNotifications'
import { Tooltip } from '../../shared/components/Tooltip'
import { useState } from 'react'
import { Link, Navigate, useSearchParams } from 'react-router-dom'
import type { Guild } from './guildTypes'
import { guildApi } from './guildApi'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { buttonClass, linkClass, panelClass } from '../../shared/components/guildUi'
import { formatCountdown } from '../../shared/utils/formatLabels'
import { messageFor } from '../../shared/api/api'
import { ResearchPanel } from '../research/ResearchPanel'

type HallNavigation = {
  unread: Partial<Record<NotificationSection, number>>
  markSectionsRead: (sections: NotificationSection[]) => Promise<void>
}

function HallTabs({
  tab = 'hall',
  level,
  unread,
  markSectionsRead,
}: HallNavigation & { tab?: 'hall' | 'research' | 'achievements'; level: number }) {
  return (
    <nav className="page-tabs" aria-label="Guild Hall sections">
      <Link
        className="relative"
        to="/guild/hall"
        aria-current={tab === 'hall' ? 'page' : undefined}
        onClick={() => void markSectionsRead(['hall'])}
      >
        Guild Hall {unread.hall ? <NotificationDot /> : null}
      </Link>
      {level >= 5 ? (
        <Link to="/guild/hall?tab=research" aria-current={tab === 'research' ? 'page' : undefined}>
          Research
        </Link>
      ) : (
        <Tooltip locked description="Unlocks at Guild Hall level 5.">
          Research
        </Tooltip>
      )}
      <Link
        className="relative"
        to="/guild/hall?tab=achievements"
        aria-current={tab === 'achievements' ? 'page' : undefined}
        onClick={() => void markSectionsRead(['achievements'])}
      >
        Achievements {unread.achievements ? <NotificationDot /> : null}
      </Link>
    </nav>
  )
}

function constructionTime(seconds: number): string {
  const minutes = Math.ceil(seconds / 60)
  const days = Math.floor(minutes / 1440)
  const hours = Math.floor(minutes / 60) % 24
  return (
    [days && days + 'd', hours && hours + 'h', minutes % 60 && (minutes % 60) + 'm'].filter(Boolean).join(' ') ||
    'Under 1 min'
  )
}

export function HallScreen({
  guild,
  onGuildChanged,
  ...navigation
}: HallNavigation & { guild: Guild; onGuildChanged: () => void }) {
  const [params] = useSearchParams()
  const [updatedHall, setUpdatedHall] = useState<Guild['hall']>()
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const hall =
    updatedHall?.upgrade_in_progress && updatedHall.level === guild.hall.level && !guild.hall.upgrade_in_progress
      ? updatedHall
      : guild.hall
  const upgrade = hall.next_upgrade
  const construction = hall.upgrade_in_progress
  const now = useServerClock(Boolean(construction))
  const secondsLeft = construction ? Math.ceil((Date.parse(construction.due_at) - now) / 1000) : 0
  const requirementsMet = upgrade?.requirements.filter(({ met }) => met).length ?? 0
  const goldShortfall = upgrade ? Math.max(0, upgrade.cost_gold - guild.gold) : 0
  const canUpgrade = upgrade && requirementsMet === upgrade.requirements.length && goldShortfall === 0

  async function improve(target: number) {
    setBusy(true)
    setError('')
    try {
      setUpdatedHall(await guildApi.upgrade(target))
      onGuildChanged()
    } catch (reason) {
      setError(messageFor(reason))
      onGuildChanged()
    } finally {
      setBusy(false)
    }
  }

  if (params.get('tab') === 'expeditions') return <Navigate to="/contract-board?tab=expeditions" replace />

  if (params.get('tab') === 'achievements') {
    return (
      <GuildPage title="Achievements" art="achievements">
        <HallTabs tab="achievements" level={hall.level} {...navigation} />
        <AchievementPanel onGuildChanged={onGuildChanged} />
      </GuildPage>
    )
  }

  if (params.get('tab') === 'research' && guild.hall.level >= 5) {
    return (
      <GuildPage title="Guild Research" art="hall">
        <HallTabs tab="research" level={hall.level} {...navigation} />
        <ResearchPanel onGuildChanged={onGuildChanged} />
      </GuildPage>
    )
  }

  return (
    <GuildPage title="Guild Hall" art="hall">
      <HallTabs level={hall.level} {...navigation} />
      <section className={panelClass} aria-label="Current guild hall">
        <dl className="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
          <div>
            <dt className="text-sm text-stone-300">Guild Hall</dt>
            <dd className="font-serif text-xl font-semibold">Level {hall.level}</dd>
          </div>
          <div>
            <dt className="text-sm text-stone-300">Roster Slots Filled</dt>
            <dd className="font-semibold tabular-nums">
              {guild.roster_count} / {hall.roster_capacity}
            </dd>
          </div>
          <div>
            <dt className="text-sm text-stone-300">Treasury</dt>
            <dd className="font-semibold tabular-nums">{formatGold(guild.gold)} gold</dd>
          </div>
        </dl>
      </section>

      <section className={panelClass} aria-labelledby="hall-upgrade-title">
        <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2">
          <h2 id="hall-upgrade-title" className="panel-heading">
            {construction ? 'Under Construction' : upgrade ? 'Next Upgrade' : 'Guild Hall Fully Upgraded'}
          </h2>
          {(construction || upgrade) && (
            <p className="font-semibold tabular-nums">
              Level {hall.level} → {construction?.target_level ?? upgrade?.target_level}
            </p>
          )}
        </div>

        {construction ? (
          <div className="parchment-inset mt-3 space-y-2 px-3 py-3">
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 text-sm font-semibold">
              <span id="hall-construction-progress">Guild Hall Level {construction.target_level}</span>
              <p role="timer" aria-label="Construction time remaining" className="ml-auto text-right tabular-nums">
                {secondsLeft > 0 ? formatCountdown(secondsLeft) + ' remaining' : 'Completing construction…'}
              </p>
            </div>
            {upgrade && (
              <progress
                className="parchment-meter"
                aria-labelledby="hall-construction-progress"
                max={upgrade.duration_seconds}
                value={Math.min(upgrade.duration_seconds, Math.max(0, upgrade.duration_seconds - secondsLeft))}
              />
            )}
          </div>
        ) : (
          upgrade && (
            <dl className="parchment-inset mt-3 grid grid-cols-2 gap-3 px-3 py-2 text-sm">
              <div>
                <dt className="text-stone-300">Upgrade Cost</dt>
                <dd className="font-semibold tabular-nums">{formatGold(upgrade.cost_gold)} gold</dd>
              </div>
              <div>
                <dt className="text-stone-300">Build Time</dt>
                <dd className="font-semibold">{constructionTime(upgrade.duration_seconds)}</dd>
              </div>
            </dl>
          )
        )}

        {upgrade && (
          <div className={'mt-4 grid gap-4' + (construction ? '' : ' md:grid-cols-2')}>
            {!construction && (
              <section aria-labelledby="hall-requirements-title">
                <div className="mb-2 flex flex-wrap items-baseline justify-between gap-x-3">
                  <h3 id="hall-requirements-title" className="font-semibold">
                    Prerequisites
                  </h3>
                  <span className="text-xs tabular-nums text-stone-300">
                    {requirementsMet} / {upgrade.requirements.length} met
                  </span>
                </div>
                <ul className="parchment-inset divide-y divide-[var(--panel-divider)]">
                  {upgrade.requirements.map(({ code, encounters, current, required, met }) => (
                    <li key={code} className="flex items-baseline justify-between gap-x-3 px-3 py-2 text-sm">
                      <div className="min-w-0 break-words">
                        <p>{hallRequirementLabels[code]}</p>
                        {encounters && encounters.length > 0 && (
                          <ul className="mt-1 space-y-1">
                            {encounters.map((encounter) => (
                              <li key={encounter.code}>
                                <Link
                                  className={linkClass}
                                  to={
                                    code === 'normal_raid_win'
                                      ? '/contract-board?tab=raids&raid=' + encodeURIComponent(encounter.code)
                                      : `/contract-board?level=${encounter.suggested_level}&difficulty=${code === 'normal_quest_win' ? 'normal' : 'hard'}`
                                  }
                                >
                                  {encounter.title} · Lv. {encounter.suggested_level}
                                </Link>
                              </li>
                            ))}
                          </ul>
                        )}
                      </div>
                      {met ? (
                        <span className="shrink-0 text-amber-200">
                          <span aria-hidden="true">✓</span>
                          <span className="sr-only">Met</span>
                        </span>
                      ) : (
                        <span className="shrink-0 tabular-nums text-stone-300">
                          {current.toLocaleString()} / {required.toLocaleString()}
                        </span>
                      )}
                    </li>
                  ))}
                </ul>
              </section>
            )}
            <section aria-labelledby="hall-unlocks-title">
              <h3 id="hall-unlocks-title" className="mb-2 font-semibold">
                Unlocks on Completion
              </h3>
              <dl className={'grid gap-2' + (construction ? ' sm:grid-cols-2 xl:grid-cols-3' : '')}>
                <HallUpgradeUnlocks upgrade={upgrade} maxLevel={hall.max_level} />
              </dl>
            </section>
          </div>
        )}

        {!construction && upgrade && (
          <div className="panel-divider mt-4 flex flex-wrap items-center justify-between gap-3 pt-3">
            <div className="text-sm text-stone-300">
              {canUpgrade && <p>Ready to build</p>}
              {goldShortfall > 0 && <p>{formatGold(goldShortfall)} more gold needed</p>}
              {requirementsMet < upgrade.requirements.length && <p>Prerequisites still unmet</p>}
            </div>
            <button
              type="button"
              className={buttonClass + ' ml-auto'}
              disabled={busy || !canUpgrade}
              onClick={() => void improve(upgrade.target_level)}
            >
              {busy ? 'Starting Upgrade…' : 'Upgrade to Level ' + upgrade.target_level}
            </button>
          </div>
        )}
        {error && (
          <p role="alert" className="mt-3 text-red-300">
            {error}
          </p>
        )}
      </section>
    </GuildPage>
  )
}

const hallRequirementLabels = {
  recruits: 'Adventurers recruited',
  hard_quest_win: 'Win the tier’s highest Hard quest',
  normal_quest_win: 'Win one of these Normal quests',
  additional_hard_quest_win: 'Win one more Hard quest',
  normal_raid_win: 'Win the previous tier’s Normal raid',
}

function HallUpgradeUnlocks({
  upgrade,
  maxLevel,
}: {
  upgrade: NonNullable<Guild['hall']['next_upgrade']>
  maxLevel: number
}) {
  return (
    <>
      <div className="parchment-inset px-3 py-2.5">
        <dt className="font-semibold">Quests</dt>
        <dd className="text-stone-300">Max quest level {upgrade.quest_unlocks.to}</dd>
        <dd className="text-stone-300">{upgrade.target_level} simultaneous quest expeditions</dd>
      </div>
      {upgrade.raid_unlock && (
        <div className="parchment-inset px-3 py-2.5">
          <dt className="font-semibold">Dungeon Raid</dt>
          <dd className="text-stone-300">
            {upgrade.raid_unlock.title} · Level {upgrade.raid_unlock.suggested_level}
          </dd>
        </div>
      )}
      <div className="parchment-inset px-3 py-2.5">
        <dt className="font-semibold">Roster Capacity</dt>
        <dd className="text-stone-300">{upgrade.roster_capacity} slots</dd>
      </div>
      <div className="parchment-inset px-3 py-2.5">
        <dt className="font-semibold">New Recruits</dt>
        <dd className="text-stone-300">Level {upgrade.recruitment.level}</dd>
      </div>
      <div className="parchment-inset px-3 py-2.5">
        <dt className="font-semibold">Craft Equipment</dt>
        <dd className="text-stone-300">Craft up to item level {upgrade.quest_unlocks.to}</dd>
        {upgrade.workshop_rarities.length > 0 && (
          <dd className="capitalize text-stone-300">{upgrade.workshop_rarities.join(', ')} recipes unlock</dd>
        )}
      </div>
      {upgrade.research_unlock && (
        <div className="parchment-inset px-3 py-2.5">
          <dt className="font-semibold">Guild Research</dt>
          <dd className="text-stone-300">{upgrade.research_unlock}</dd>
        </div>
      )}
      {upgrade.target_level === maxLevel && (
        <div className="parchment-inset px-3 py-2.5">
          <dt className="font-semibold">Hard Mode Dungeon Raids</dt>
          <dd className="text-stone-300">Requires a Normal clear of each dungeon and eight level 60 adventurers.</dd>
        </div>
      )}
    </>
  )
}
