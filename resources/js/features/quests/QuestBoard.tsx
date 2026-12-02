import { formatGold } from '../../shared/utils/goldFormat'
import { useCallback, useRef, useState } from 'react'
import { recoveryDeadline } from '../adventurers/AdventurerRecovery'
import { useDeadlineClock } from '../../shared/hooks/serverClock'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { EquipmentTooltip } from '../inventory/EquipmentTooltip'
import { Tooltip } from '../../shared/components/Tooltip'
import { messageFor } from '../../shared/api/api'
import { questApi, type Quest } from './questApi'
import type { Guild } from '../guild/guildTypes'
import { expeditionApi } from '../expeditions/expeditionApi'
import { partyApi, type Party } from '../parties/partyApi'
import { GuildModal, ReadState, buttonClass, fieldClass, linkClass, panelClass } from '../../shared/components/guildUi'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { raidPhaseLabel } from '../combat/raidPhaseLabel'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { useGuildPagination } from '../../shared/hooks/useGuildPagination'
import { durationLabel, enemyList, itemLevelLabel, questEquipment, raidPressureDescriptions } from './questLabels'
import { ContractBoardTabs, type ContractBoardNotifications } from './ContractBoardTabs'
import { SiegeCard } from './SiegeCard'
import { LanePreview } from './LanePreview'
import { RaidPowerSummary } from './RaidPowerSummary'
import { isRecovering, isAway, hallLocked, lineupIssue } from './questEligibility'

const difficultyRank: Record<Quest['difficulty'], number> = { easy: 0, normal: 1, hard: 2 }

export function QuestBoard({
  guild,
  onGuildChanged,
  mode = 'quests',
  ...notifications
}: ContractBoardNotifications & {
  guild: Guild
  onGuildChanged: () => void
  mode?: 'quests' | 'raids' | 'siege'
}) {
  const raid = mode !== 'quests'
  const siege = mode === 'siege'
  const [params] = useSearchParams()
  const hardUnlocked = guild.hall.level >= guild.hall.max_level
  const [raidModes, setRaidModes] = useState<Record<string, 'normal' | 'hard'>>({})
  const activeExpeditionKey = guild.active_expeditions.map(({ id }) => id).join(',')

  const loadQuests = useCallback(
    async (signal: AbortSignal): Promise<[Quest[], Quest[]]> => [await questApi.quests(signal), []],
    [activeExpeditionKey, guild.hall.level],
  )

  const loadRaids = useCallback(
    async (signal: AbortSignal): Promise<[Quest[], Quest[]]> =>
      Promise.all([questApi.raids('normal', signal), hardUnlocked ? questApi.raids('hard', signal) : []]),
    [hardUnlocked, activeExpeditionKey, guild.hall.level],
  )

  const loadSiege = useCallback(
    async (signal: AbortSignal): Promise<[Quest[], Quest[]]> => [
      hardUnlocked ? [await questApi.siege(signal)] : [],
      [],
    ],
    [hardUnlocked, activeExpeditionKey],
  )

  const {
    data,
    error: contractError,
    loading: contractLoading,
    retry: retryContracts,
  } = useGuildRead(siege ? loadSiege : raid ? loadRaids : loadQuests, { keepDataOnRetry: true })

  const partyKind = siege ? 'siege' : raid ? 'raid' : 'quest'

  const loadParties = useCallback(
    (cursor?: string, signal?: AbortSignal) => {
      if (siege && !hardUnlocked) {
        return Promise.resolve({
          data: [] as Party[],
          meta: { next_cursor: null },
        })
      }

      return partyApi.parties(cursor, partyKind, signal)
    },
    [siege, hardUnlocked, partyKind],
  )

  const {
    data: parties,
    error: partyError,
    loading: partyLoading,
    loadingMore,
    hasMore,
    loadMore,
    refresh: refreshParties,
  } = useGuildPagination(loadParties, `${partyKind}:${guild.hall.level}:${activeExpeditionKey}`)

  const loading = contractLoading || partyLoading || loadingMore
  const error = contractError || partyError
  const partyName = siege ? 'Siege Group' : raid ? 'Raid Group' : 'Party'
  const requirements = (quest: Quest) =>
    `Requires ${quest.raid_size} adventurers, all level ${quest.suggested_level}${siege ? '' : ' or higher'}.`
  const dialog = useRef<HTMLDialogElement>(null)
  const [dispatchQuestCode, setDispatchQuestCode] = useState<string>()
  const [selected, setSelected] = useState('')
  const [swapLanes, setSwapLanes] = useState(false)
  const [level, setLevel] = useState(raid ? 'all' : (params.get('level') ?? 'all'))
  const requestedDifficulty = params.get('difficulty')
  const [difficulty, setDifficulty] = useState(
    !raid && requestedDifficulty && ['easy', 'normal', 'hard'].includes(requestedDifficulty)
      ? requestedDifficulty
      : 'all',
  )
  const [questPage, setQuestPage] = useState(1)
  const [dispatching, setDispatching] = useState(false)
  const [failure, setFailure] = useState('')
  const navigate = useNavigate()
  const quests = data?.[0]
  const hardQuests = data?.[1]

  const dispatchQuest = dispatchQuestCode
    ? [...(quests ?? []), ...(hardQuests ?? [])].find((quest) => quest.code === dispatchQuestCode)
    : undefined
  const lanePlan = dispatchQuest?.lane_plan
  const dispatchedQuests = new Set(guild.active_expeditions.map((expedition) => expedition.quest_code))
  const members = parties?.flatMap((party) => party.members) ?? []
  const now = useDeadlineClock(members.map(recoveryDeadline))
  const hasParty = Boolean(parties?.some((party) => !isAway(party) && !isRecovering(party, now))) || hasMore
  const selectedParty = parties?.find((party) => party.id === selected)
  const unlocked = quests
    ?.filter((quest) => !hallLocked(quest, guild.hall.level))
    .sort(
      (first, second) =>
        second.suggested_level - first.suggested_level ||
        difficultyRank[second.difficulty] - difficultyRank[first.difficulty],
    )
  const levels = [...new Set(unlocked?.map((quest) => String(quest.suggested_level)))]
  const selectedLevel = levels.includes(level) ? level : 'all'
  const requestedRaid = mode === 'raids' ? params.get('raid') : null
  const listed = unlocked?.filter(
    (quest) =>
      (selectedLevel === 'all' || String(quest.suggested_level) === selectedLevel) &&
      (difficulty === 'all' || quest.difficulty === difficulty) &&
      (!requestedRaid || quest.code === requestedRaid),
  )
  const pageSize = 12
  const lastPage = Math.max(1, Math.ceil((listed?.length ?? 0) / pageSize))
  const page = Math.min(questPage, lastPage)
  const canDispatch =
    !loading &&
    !error &&
    dispatchQuest &&
    dispatchQuest.normal_cleared !== false &&
    selectedParty &&
    !dispatchedQuests.has(dispatchQuest.code) &&
    !isAway(selectedParty) &&
    !hallLocked(dispatchQuest, guild.hall.level) &&
    !isRecovering(selectedParty, now) &&
    !lineupIssue(selectedParty, dispatchQuest)

  function refreshAvailability() {
    retryContracts()
    refreshParties()
  }

  function chooseParty(quest: Quest) {
    const firstEligible = parties?.find(
      (party) => !isAway(party) && !isRecovering(party, now) && !lineupIssue(party, quest),
    )

    setSelected(firstEligible?.id ?? '')
    setSwapLanes(false)
    setFailure('')
    setDispatchQuestCode(quest.code)
    refreshAvailability()
    dialog.current?.showModal()
  }

  function loadMoreParties() {
    if (!hasMore || loading || dispatching || error) return

    setFailure('')
    retryContracts()
    loadMore()
  }

  async function dispatch() {
    if (!dispatchQuest || !canDispatch || dispatching) return
    setDispatching(true)
    setFailure('')
    try {
      const storageKey = 'dispatch:' + guild.id + ':' + selected + ':' + dispatchQuest.code + (swapLanes ? ':swap' : '')
      const key = sessionStorage.getItem(storageKey) ?? crypto.randomUUID()
      sessionStorage.setItem(storageKey, key)
      const expedition = await expeditionApi.dispatch(selected, dispatchQuest.code, key, swapLanes)
      sessionStorage.removeItem(storageKey)
      const returnParams = new URLSearchParams(params)
      if (!raid) {
        if (selectedLevel !== 'all') returnParams.set('level', selectedLevel)
        else returnParams.delete('level')
        if (difficulty !== 'all') returnParams.set('difficulty', difficulty)
        else returnParams.delete('difficulty')
      }
      navigate('/expeditions/' + expedition.id, {
        state: { returnTo: '/contract-board' + (returnParams.size ? '?' + returnParams.toString() : '') },
      })
    } catch (error) {
      setFailure(messageFor(error))
      refreshAvailability()
      onGuildChanged()
    } finally {
      setDispatching(false)
    }
  }

  const tabs = (
    <ContractBoardTabs
      tab={mode}
      hallLevel={guild.hall.level}
      maxHallLevel={guild.hall.max_level}
      raidUnlockLevel={guild.hall.raid_unlock_level}
      {...notifications}
    />
  )
  if (siege && !hardUnlocked)
    return (
      <GuildPage title="Contract Board" art="raids">
        {tabs}
        <p className={panelClass}>Siege unlocks at Guild Hall level {guild.hall.max_level}.</p>
      </GuildPage>
    )
  if (raid && guild.hall.level < guild.hall.raid_unlock_level)
    return (
      <GuildPage title="Contract Board" art="raids">
        {tabs}
        <p className={panelClass}>Dungeon Raids unlock at Guild Hall level {guild.hall.raid_unlock_level}.</p>
      </GuildPage>
    )

  return (
    <GuildPage title="Contract Board" art={raid ? 'raids' : 'quests'}>
      {tabs}
      {requestedRaid && (
        <Link className={linkClass} to="/contract-board?tab=raids">
          Show all raids
        </Link>
      )}
      {parties?.length === 0 && (
        <div className="flex flex-wrap justify-end gap-x-4 gap-y-1 text-right">
          <p>
            {siege
              ? 'Form a Siege Group to start the Siege.'
              : raid
                ? 'Form a raid group to enter a dungeon.'
                : 'Create a party to dispatch an expedition.'}
          </p>
        </div>
      )}
      {quests && !raid && (
        <div
          className={panelClass + ' grid items-center gap-3 sm:grid-cols-2 xl:grid-cols-4'}
          role="group"
          aria-label="Quest filters"
        >
          <label className="flex items-center gap-2">
            <span className="shrink-0 text-sm font-semibold">Quest Level</span>
            <select
              className={fieldClass}
              value={selectedLevel}
              onChange={(event) => {
                setLevel(event.target.value)
                setQuestPage(1)
              }}
            >
              <option value="all">All Levels</option>
              {levels.map((value) => (
                <option key={value}>{value}</option>
              ))}
            </select>
          </label>
          <label className="flex items-center gap-2">
            <span className="text-sm font-semibold">Difficulty</span>
            <select
              className={fieldClass}
              value={difficulty}
              onChange={(event) => {
                setDifficulty(event.target.value)
                setQuestPage(1)
              }}
            >
              <option value="all">All Difficulties</option>
              <option value="easy">Easy</option>
              <option value="normal">Normal</option>
              <option value="hard">Hard</option>
            </select>
          </label>
        </div>
      )}
      {siege ? (
        quests?.[0] ? (
          <SiegeCard
            quest={quests[0]}
            canStart={hasParty}
            onStart={() => chooseParty(quests[0])}
            activeId={guild.active_expeditions.find((expedition) => expedition.quest_code === quests[0].code)?.id}
          />
        ) : (
          <ReadState error={contractError} retry={retryContracts} />
        )
      ) : !listed ? (
        <ReadState error={contractError} retry={retryContracts} />
      ) : listed.length === 0 ? (
        <p className="text-stone-300">
          {requestedRaid ? 'This raid is unavailable.' : 'No quests match these filters.'}
        </p>
      ) : (
        <ul
          aria-label={raid ? 'Repeatable dungeon raids' : 'Repeatable quests'}
          className={raid ? 'grid gap-3' : 'grid gap-4 sm:grid-cols-2'}
        >
          {listed.slice((page - 1) * pageSize, page * pageSize).map((baseQuest) => {
            const hardQuest = raid ? hardQuests?.find(({ code }) => code === baseQuest.code + '-hard') : undefined
            const mode = raidModes[baseQuest.code] ?? (params.get('mode') === 'hard' ? 'hard' : 'normal')
            const quest = mode === 'hard' && hardQuest ? hardQuest : baseQuest
            return (
              <li key={baseQuest.code} className={panelClass + ' flex flex-col'}>
                <div className="flex items-start justify-between gap-3">
                  <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                    <h2 className="min-w-0 font-serif text-xl font-semibold [overflow-wrap:anywhere]">
                      {baseQuest.title}
                    </h2>
                    {raid && (
                      <div className="raid-mode-toggle" role="group" aria-label={baseQuest.title + ' difficulty'}>
                        <button
                          type="button"
                          aria-pressed={quest === baseQuest}
                          onClick={() => setRaidModes((previous) => ({ ...previous, [baseQuest.code]: 'normal' }))}
                        >
                          Normal
                        </button>
                        {!hardUnlocked ? (
                          <Tooltip locked description="Requires the maximum Guild Hall level.">
                            Hard
                          </Tooltip>
                        ) : (
                          <button
                            type="button"
                            aria-pressed={quest === hardQuest}
                            disabled={!hardQuest}
                            onClick={() => setRaidModes((previous) => ({ ...previous, [baseQuest.code]: 'hard' }))}
                          >
                            Hard
                          </button>
                        )}
                      </div>
                    )}
                  </div>
                  <span
                    className="shrink-0 text-xl font-semibold tabular-nums"
                    aria-label={`Suggested level ${quest.suggested_level}`}
                  >
                    Lv. {quest.suggested_level}
                  </span>
                </div>
                <p className="mt-1 font-story text-base leading-snug text-stone-300">{quest.briefing}</p>
                <dl
                  className={`panel-divider parchment-inset mt-3 grid gap-x-4 gap-y-2 py-2 text-sm [&_dd]:font-semibold ${raid ? 'grid-cols-[repeat(auto-fit,minmax(min(100%,8rem),1fr))]' : 'grid-cols-2'}`}
                >
                  <div>
                    <dt className="text-stone-400">Duration</dt>
                    <dd>{durationLabel(quest.duration_seconds)}</dd>
                  </div>
                  {!raid && (
                    <div>
                      <dt className="text-stone-400">Difficulty</dt>
                      <dd className="capitalize">{quest.difficulty}</dd>
                    </div>
                  )}
                  <div>
                    <dt className="text-stone-400">
                      {quest.net_victory_gold < quest.victory_gold ? 'Treasury Reward' : 'Gold Reward'}
                    </dt>
                    <dd>{formatGold(quest.net_victory_gold)} gold</dd>
                  </div>
                  <div>
                    <dt className="text-stone-400">XP per Member</dt>
                    <dd>{quest.victory_xp_per_member} XP</dd>
                  </div>
                </dl>
                {raid && <p className="mt-2 text-sm text-amber-200">{requirements(quest)}</p>}
                {quest.raid_size === 8 ? (
                  <LanePreview quest={quest} />
                ) : (
                  quest.waves && (
                    <ol
                      aria-label="Raid areas and boss"
                      className="mt-3 divide-y divide-[var(--panel-divider)] text-sm"
                    >
                      {quest.waves.map((wave, index, waves) => (
                        <li key={index} className="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-x-2 py-1.5">
                          <span className="font-semibold">{raidPhaseLabel(index, waves.length)}</span>
                          <span className="text-stone-300">{enemyList(wave)}</span>
                        </li>
                      ))}
                    </ol>
                  )
                )}
                {quest.raid_size !== 8 && quest.enrage_round && (
                  <p className="mt-2 text-sm text-amber-200">
                    Enrage starts at Turn {quest.enrage_round} of the boss fight. Each pulse deals more damage.
                    {quest.enrage_initial_healing == null
                      ? ' Healing weakens with each pulse.'
                      : ` Healing drops to ${quest.enrage_initial_healing}% on enrage and falls by 25 percentage points per pulse.`}
                  </p>
                )}
                {raid && quest.suggested_level < 20 && (
                  <p className="mt-2 text-sm text-amber-200">Guaranteed rare equipment on victory.</p>
                )}
                <div className="mt-auto pt-3">
                  <div className="panel-divider flex flex-wrap items-start justify-between gap-x-4 gap-y-2 pt-2">
                    <details className="min-w-0 flex-1 text-sm">
                      <summary className="cursor-pointer text-amber-200">
                        {raid ? 'Possible Loot' : 'Possible Loot · ' + questEquipment[quest.difficulty]}
                        {itemLevelLabel(quest)}
                      </summary>
                      <ul className="mt-2 space-y-1 text-stone-300">
                        {quest.loot.materials.map((material) => (
                          <li key={material.code}>{material.name}</li>
                        ))}
                        {quest.loot.equipment
                          .flatMap((item) => [item, ...(item.weapon_alternative ? [item.weapon_alternative] : [])])
                          .map((item) => (
                            <li key={item.code}>
                              <EquipmentTooltip item={item} />
                            </li>
                          ))}
                      </ul>
                    </details>
                    <div className="ms-auto flex justify-end">
                      {dispatchedQuests.has(quest.code) ? (
                        <p className="text-sm font-semibold text-amber-100">{partyName} Already Dispatched</p>
                      ) : quest.normal_cleared === false ? (
                        <p className="text-sm font-semibold text-amber-100">
                          Clear this dungeon on Normal to unlock Hard.
                        </p>
                      ) : (
                        <button
                          type="button"
                          className={buttonClass}
                          disabled={!hasParty}
                          onClick={() => chooseParty(quest)}
                        >
                          {raid ? 'Enter Dungeon' : 'Dispatch'}
                        </button>
                      )}
                    </div>
                  </div>
                </div>
              </li>
            )
          })}
        </ul>
      )}
      {lastPage > 1 && (
        <nav aria-label="Quest pages" className="flex flex-wrap items-center justify-center gap-3">
          <button type="button" className={buttonClass} disabled={page === 1} onClick={() => setQuestPage(page - 1)}>
            Previous
          </button>
          <span>
            Page {page} of {lastPage}
          </span>
          <button
            type="button"
            className={buttonClass}
            disabled={page === lastPage}
            onClick={() => setQuestPage(page + 1)}
          >
            Next
          </button>
        </nav>
      )}
      <GuildModal dialogRef={dialog} title={'Select a ' + partyName} busy={dispatching}>
        <p className="mt-1 text-stone-300">{dispatchQuest?.title}</p>
        {dispatchQuestCode && !dispatchQuest && (
          <p className="mt-2 text-sm text-red-300" role="alert">
            This contract is no longer available.
          </p>
        )}
        {raid && dispatchQuest && <p className="mt-2 text-sm">{requirements(dispatchQuest)}</p>}
        <form
          className="mt-4 space-y-3"
          onSubmit={(event) => {
            event.preventDefault()
            void dispatch()
          }}
        >
          <label htmlFor="expedition-party" className="block">
            {partyName}
            <select
              autoFocus
              id="expedition-party"
              className={fieldClass + ' mt-1 block'}
              value={selected}
              onChange={(event) => setSelected(event.target.value)}
              disabled={dispatching || loading || Boolean(error)}
            >
              <option value="">Choose a {partyName.toLowerCase()}</option>
              {parties?.map((party) => {
                const recovering = isRecovering(party, now)
                const away = isAway(party)
                const issue = dispatchQuest ? lineupIssue(party, dispatchQuest) : undefined
                return (
                  <option
                    key={party.id}
                    value={party.id}
                    disabled={
                      away ||
                      recovering ||
                      Boolean(issue)
                    }
                  >
                    {party.name}
                    {dispatchQuest?.raid_size ? ' (' + party.members.length + '/' + dispatchQuest.raid_size + ')' : ''}
                    {away ? ' · Members Away' : recovering ? ' · Recovering' : ''}
                    {issue ? ' · ' + issue : ''}
                  </option>
                )
              })}
            </select>
          </label>
          {raid && dispatchQuest && !loading && dispatchQuest.party_issues === undefined && (
            <p className="text-sm text-red-300" role="alert">
              Lineup eligibility is unavailable. Refresh the contract before dispatching.
            </p>
          )}
          {dispatchQuest && selectedParty && lineupIssue(selectedParty, dispatchQuest) && (
            <p className="text-sm text-red-300" role="alert">
              {lineupIssue(selectedParty, dispatchQuest)}
            </p>
          )}
          {lanePlan && (
            <div className="parchment-inset space-y-2 px-3 py-2 text-sm">
              {lanePlan.lanes.map((lane, index) => {
                return (
                  <div key={lane}>
                    <strong>
                      Party {(index === 0) !== swapLanes ? 'A' : 'B'} &middot; {lane}
                    </strong>
                    <p>
                      Area 1 &middot;{' '}
                      {lanePlan.pressure[0][index]
                        ? 'One enemy ignores Taunt and attacks a random adventurer in this lane.'
                        : lanePlan.additional_pressures
                          ? raidPressureDescriptions[lanePlan.additional_pressures[0]]
                          : 'Enemies target this party.'}
                    </p>
                    {lanePlan.objective.lane === index ? (
                      <p>Area 2 &middot; Clear this lane by the end of turn {lanePlan.objective.deadline}.</p>
                    ) : (
                      lanePlan.additional_pressures && (
                        <p>Area 2 &middot; {raidPressureDescriptions[lanePlan.additional_pressures[1]]}</p>
                      )
                    )}
                  </div>
                )
              })}
              <label className="flex items-center gap-2">
                <input
                  type="checkbox"
                  className="ui-checkbox"
                  checked={swapLanes}
                  onChange={(event) => setSwapLanes(event.target.checked)}
                  disabled={dispatching}
                />
                Swap Lane Assignments
              </label>
            </div>
          )}
          {raid && selectedParty && <RaidPowerSummary party={selectedParty} />}
          {!raid && selectedParty && (
            <p className="parchment-inset px-3 py-2 text-sm font-semibold">
              Total CP {selectedParty.total_combat_power.toLocaleString()}
            </p>
          )}
          {hasMore && (
            <button
              type="button"
              className={buttonClass}
              disabled={loading || dispatching || Boolean(error)}
              onClick={loadMoreParties}
            >
              {loadingMore ? 'Loading…' : loading ? 'Refreshing…' : 'Load More Parties'}
            </button>
          )}
          {loading && (
            <p className="text-sm text-stone-400" role="status">
              {loadingMore ? 'Loading more parties…' : 'Refreshing availability…'}
            </p>
          )}

          {error && <ReadState error={error} retry={refreshAvailability} />}
          {failure && (
            <p role="alert" className="text-red-300">
              {failure}
            </p>
          )}
          <div className="flex flex-wrap justify-end gap-2">
            <button
              type="button"
              className={buttonClass}
              disabled={loading || dispatching}
              onClick={refreshAvailability}
            >
              Refresh Availability
            </button>
            <button
              type="button"
              className={buttonClass}
              disabled={dispatching}
              onClick={() => dialog.current?.close()}
            >
              Cancel
            </button>
            <button type="submit" className={buttonClass} disabled={!canDispatch || dispatching}>
              {dispatching ? 'Dispatching…' : loading ? 'Refreshing…' : 'Dispatch ' + partyName}
            </button>
          </div>
        </form>
      </GuildModal>
    </GuildPage>
  )
}
