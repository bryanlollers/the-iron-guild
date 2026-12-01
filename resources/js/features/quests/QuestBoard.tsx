import { formatGold } from '../../shared/utils/goldFormat'
import { NotificationDot } from '../notifications/GuildNotifications'
import { useCallback, useRef, useState } from 'react'
import { recoveryDeadline } from '../adventurers/AdventurerRecovery'
import { useDeadlineClock } from '../../shared/hooks/serverClock'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { EquipmentTooltip } from '../inventory/EquipmentTooltip'
import { Tooltip } from '../../shared/components/Tooltip'
import { request, messageFor } from '../../shared/api/api'
import type { Guild } from '../guild/guildTypes'
import { expeditionApi } from '../expeditions/expeditionApi'
import type { EquipmentTooltipItem } from '../inventory/inventoryApi'
import { partyApi, type Party } from '../parties/partyApi'
import { GuildModal, ReadState, buttonClass, fieldClass, linkClass, panelClass } from '../../shared/components/guildUi'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { raidPhaseLabel } from '../combat/raidPhaseLabel'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { useGuildPagination } from '../../shared/hooks/useGuildPagination'

interface Quest {
  code: string
  title: string
  briefing: string
  duration_seconds: number
  suggested_level: number
  required_hall_level: number
  victory_gold: number
  net_victory_gold: number
  victory_xp_per_member: number
  waves?: string[][]
  raid_size?: number
  lane_plan?: {
    lanes: [string, string]
    waves: [string, string]
    pressure: [[boolean, boolean], [boolean, boolean]]
    additional_pressures?: [RaidPressure, RaidPressure]
    objective: { lane: 0 | 1; deadline: number; failure: string; penalty: string; amount: number }
  }
  enrage_round?: number | null
  enrage_initial_healing?: number | null
  siege_wipe_turn?: number
  marked_strike_damage?: number
  normal_cleared?: boolean
  difficulty: 'easy' | 'normal' | 'hard'
  loot: {
    materials: { code: string; name: string; min: number; max: number }[]
    equipment: (EquipmentTooltipItem & {
      code: string
      weapon_alternative?: EquipmentTooltipItem & { code: string }
    })[]
  }
}

const loadBoard = () => Promise.all([request<Quest[]>('/quests'), partyApi.parties(), [] as Quest[]])
async function loadPartyPages(
  first: Awaited<ReturnType<typeof partyApi.parties>>,
  pageCount: number,
  kind: 'quest' | 'raid' | 'siege',
) {
  const parties = [...first.data]
  let cursor = first.meta.next_cursor

  for (let page = 1; page < pageCount && cursor; page++) {
    const result = await partyApi.parties(cursor, kind)
    parties.push(...result.data)
    cursor = result.meta.next_cursor
  }

  return {
    ...first,
    data: [...new Map(parties.map((party) => [party.id, party])).values()],
    meta: {
      ...first.meta,
      next_cursor: cursor,
    },
  }
}
const difficultyRank: Record<Quest['difficulty'], number> = { easy: 0, normal: 1, hard: 2 }

function durationLabel(seconds: number): string {
  if (seconds < 60) return seconds + ' sec'
  const minutes = Math.floor(seconds / 60)
  const remainder = seconds % 60
  if (minutes >= 60) return Math.floor(minutes / 60) + ' hr' + (minutes % 60 ? ' ' + (minutes % 60) + ' min' : '')
  return minutes + ' min' + (remainder ? ' ' + remainder + ' sec' : '')
}

const questEquipment = { easy: 'Accessories', normal: 'Armor', hard: 'Weapons' }

function enemyList(wave: string[]) {
  const counts = new Map<string, number>()
  for (const name of wave) counts.set(name, (counts.get(name) ?? 0) + 1)
  return Array.from(counts, ([name, count]) => (count > 1 ? count + ' × ' + name : name)).join(', ')
}

const raidPressureDescriptions = {
  cleric_stun:
    'One enemy uses its turn for a 30% chance to stun a Cleric in this lane. Ignores Taunt and deals no damage.',
  magic_immunity: 'One enemy takes no damage from magic attacks.',
  physical_immunity: 'One enemy takes no damage from physical attacks.',
  damage_resistance: 'One enemy takes 30% less damage from all attacks.',
}

type RaidPressure = keyof typeof raidPressureDescriptions

function LanePreview({ quest }: { quest: Quest }) {
  const plan = quest.lane_plan
  if (!plan || !quest.waves) return null
  const waves = quest.waves
  const enrage = quest.enrage_round
  const objective = plan.objective

  return (
    <section className="parchment-inset mt-3 px-3 py-2 text-sm">
      <h3 className="font-serif font-semibold">What to Expect</h3>
      <p className="mt-1">
        Bring two parties of four and assign one to each lane. Each party fights its own enemies, and both lanes must
        clear to advance. Initiative Skills, healing, and support stay within each fight. Both parties share those
        effects during the boss fight. HP and MP carry between areas and into the boss fight.
      </p>
      <ol className="mt-2 divide-y divide-[var(--panel-divider)]">
        {plan.waves.map((name, wave) => (
          <li key={name} className="py-2">
            <h4 className="font-semibold">
              {raidPhaseLabel(wave, waves.length)} &middot; {name}
            </h4>
            {plan.lanes.map((lane, index) => (
              <p key={lane}>
                <strong>{lane}:</strong> {enemyList(waves[wave].slice(index * 2, index * 2 + 2))}.
                {plan.pressure[wave][index] && ' One enemy ignores Taunt and attacks a random adventurer in this lane.'}
                {index === 1 - wave && plan.additional_pressures && (
                  <> {raidPressureDescriptions[plan.additional_pressures[wave]]}</>
                )}
                {wave === 1 && index === objective.lane && (
                  <>
                    {' '}
                    Clear this lane by the end of turn {objective.deadline}. {objective.failure}
                  </>
                )}
              </p>
            ))}
          </li>
        ))}
        <li className="py-2">
          <h4 className="font-semibold">Boss &middot; {enemyList(waves[2])}</h4>
          <p>
            Both parties attack together. The boss alternates between {plan.lanes[0]} and {plan.lanes[1]}, starting with{' '}
            {plan.lanes[0]}.
          </p>
          {quest.marked_strike_damage !== undefined && (
            <p>
              <strong>Marked Strike</strong> marks one adventurer at the end of Turn 2 and hits them at the end of Turn
              3 for {quest.marked_strike_damage}% of the boss’s base attack damage before mitigation. It repeats every
              three turns until enrage.
            </p>
          )}
          {enrage != null && (
            <p>
              Enrage starts in turn {enrage}
              {objective.penalty === 'enrage' &&
                `, or turn ${Math.max(1, enrage - objective.amount)} if the objective is missed`}
              . Each pulse hits both parties and grows stronger. Healing drops to {quest.enrage_initial_healing ?? 75}%
              when enrage begins, then falls by 25 percentage points each turn.
            </p>
          )}
        </li>
      </ol>
    </section>
  )
}

function itemLevelLabel(quest: Quest) {
  const levels = quest.loot.equipment.map((item) => item.item_level)
  if (!levels.length) return ''
  const lowest = Math.min(...levels)
  const highest = Math.max(...levels)
  return ` · Item Level ${lowest}${lowest === highest ? '' : '–' + highest}`
}

function RaidPowerSummary({ party }: { party: Party }) {
  if (party.members.length === 0) return null
  const members = [...party.members].sort((first, second) => first.combat_power - second.combat_power)

  return (
    <div className="parchment-inset px-3 py-2 text-sm">
      <p className="font-semibold">Total Combat Power {party.total_combat_power.toLocaleString()}</p>
      <p className="mt-1">Lowest Member Scores</p>
      <ul>
        {members.slice(0, 3).map((member) => (
          <li className="flex justify-between gap-2" key={member.adventurer_id}>
            <span>{member.name}</span>
            <span className="shrink-0 tabular-nums">{member.combat_power.toLocaleString()} CP</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

type ContractBoardNotifications = {
  raidUnread: boolean
  logUnread: boolean
  onRaidsOpened: () => void
  onLogOpened: () => void
}

export function ContractBoardTabs({
  tab,
  hallLevel,
  maxHallLevel,
  raidUnread,
  logUnread,
  onRaidsOpened,
  onLogOpened,
}: ContractBoardNotifications & {
  tab: 'quests' | 'raids' | 'siege' | 'expeditions'
  hallLevel: number
  maxHallLevel: number
}) {
  return (
    <nav className="page-tabs" aria-label="Contract Board sections">
      <Link to="/contract-board" aria-current={tab === 'quests' ? 'page' : undefined}>
        Quests
      </Link>
      {hallLevel >= 3 ? (
        <Link
          className="relative"
          to="/contract-board?tab=raids"
          aria-current={tab === 'raids' ? 'page' : undefined}
          onClick={onRaidsOpened}
        >
          Dungeon Raids {raidUnread && <NotificationDot />}
        </Link>
      ) : (
        <Tooltip locked description="Unlocks at Guild Hall level 3.">
          Dungeon Raids
        </Tooltip>
      )}
      {hallLevel >= maxHallLevel ? (
        <Link to="/contract-board?tab=siege" aria-current={tab === 'siege' ? 'page' : undefined}>
          Siege
        </Link>
      ) : (
        <Tooltip locked description={`Unlocks at Guild Hall level ${maxHallLevel}.`}>
          Siege
        </Tooltip>
      )}
      <Link
        className="relative"
        to="/contract-board?tab=expeditions"
        aria-current={tab === 'expeditions' ? 'page' : undefined}
        onClick={onLogOpened}
      >
        Expedition Logs {logUnread && <NotificationDot />}
      </Link>
    </nav>
  )
}

const siegeWaves = [
  {
    name: 'The Gate Watch',
    lanes: [
      [
        'Lanes 1–3 · Parties 1+2, 3+4, and 5+6',
        'Each pair shares support while fighting two Gate Guards and four Watch Attackers. Clear all three lanes to advance.',
      ],
    ],
  },
  {
    name: 'The Siege Engines',
    lanes: [
      [
        'Lanes 1–6 · One party per lane',
        'The engine hits its lane for 12% Max HP at the end of Turn 3 and every two turns after that. Destroy it by the end of the turn to cancel the volley.',
      ],
    ],
  },
  {
    name: 'The Iron Gatekeeper',
    lanes: [
      [
        'Shared fight · All parties',
        'The Gatekeeper is immune to magic. Heavy strikes rotate between party leads and apply a mark even on a miss. A repeat hit instantly kills the marked adventurer, and the mark passes to the next living member of that party.',
      ],
    ],
  },
  {
    name: 'The Three Bastions',
    lanes: [
      ['Lane 1 · Parties 1 and 2', 'The Bastion takes 20% less physical damage.'],
      ['Lane 2 · Parties 3 and 4', 'The Bastion takes 20% less magic damage.'],
      ['Lane 3 · Parties 5 and 6', 'The Bastion takes 30% less damage from attacks.'],
    ],
    note: 'From Turn 4, each Bastion gains a shield each turn worth 10% of its Max HP per other surviving Bastion. Cleared parties reinforce the lowest-HP surviving Bastion on the next turn.',
  },
  {
    name: 'The Crown Forgebinder',
    lanes: [
      [
        'Lanes 1–3 · Parties 1+2, 3+4, and 5+6',
        'Each living attendant grants the boss +10% Defense and +10% Magic Defense. Defeat the attendant to remove its bonus and free the pair to join the boss fight.',
      ],
      [
        'Forgebinder · Shared fight',
        'Each cleared pair joins the boss fight on the next turn. The Forgebinder’s normal attacks target living adventurers in that fight and can be redirected by Taunt.',
      ],
    ],
  },
  {
    name: 'The Hollow Guard',
    lanes: [
      [
        'Lanes 1–6 · One party per lane',
        'Odd turns target the first living adventurer with a physical strike. Even turns target the second with a magical strike. Both bypass Taunt. A sole survivor takes either strike.',
      ],
    ],
  },
  {
    name: 'The Crown’s Twin Regents',
    lanes: [
      ['Lane 1 · Parties 1, 2, and 3', 'Defeat the first Regent.'],
      ['Lane 2 · Parties 4, 5, and 6', 'Defeat the second Regent.'],
    ],
    note: 'When one Regent falls, its parties reinforce the other lane on the next turn. Defeat the surviving Regent by the end of the second turn after the first falls, or the raid wipes.',
  },
  {
    name: 'The Iron Sovereign',
    lanes: [
      [
        'Shared fight · All parties',
        'The Sovereign shields itself at 70% and 35% HP. Excess damage carries through each threshold, and every triggered guard phase must clear.',
      ],
      [
        'Guard lanes · Parties 1+2, 3+4, and 5+6',
        'Each lane faces one guard. While shielded, the living Sovereign spends its action stunning one random adventurer across the raid. Parties that clear early wait for all guard lanes to finish.',
      ],
    ],
  },
]

function SiegeCard({
  quest,
  activeId,
  canStart,
  onStart,
}: {
  quest: Quest
  activeId?: string
  canStart: boolean
  onStart: () => void
}) {
  return (
    <article className={panelClass}>
      <div className="flex items-start justify-between gap-3">
        <h2 className="font-serif text-xl font-semibold">{quest.title}</h2>
        <span className="shrink-0 text-xl font-semibold tabular-nums">Lv. {quest.suggested_level}</span>
      </div>
      <p className="mt-1 font-story text-base leading-snug text-stone-300">{quest.briefing}</p>
      <dl className="panel-divider parchment-inset mt-3 grid grid-cols-2 gap-x-4 gap-y-2 py-2 text-sm sm:grid-cols-4 [&_dd]:font-semibold">
        <div>
          <dt className="text-stone-400">Duration</dt>
          <dd>{durationLabel(quest.duration_seconds)}</dd>
        </div>
        <div>
          <dt className="text-stone-400">Guild Hall</dt>
          <dd>Level {quest.required_hall_level}</dd>
        </div>
        <div>
          <dt className="text-stone-400">Raid Size</dt>
          <dd>{quest.raid_size ?? 24} adventurers</dd>
        </div>
        <div>
          <dt className="text-stone-400">Lineup</dt>
          <dd>6 parties of 4</dd>
        </div>
      </dl>
      <section className="parchment-inset mt-3 px-3 py-2 text-sm">
        <h3 className="font-serif font-semibold">What to Expect</h3>
        <p className="mt-1">
          Surviving adventurers recover 30% of their maximum HP and MP after each cleared wave. Fallen adventurers sit
          out the rest of the Siege.
        </p>
        <ol className="mt-2 divide-y divide-[var(--panel-divider)]">
          {siegeWaves.map(({ name, lanes, note }, index) => (
            <li key={name} className="py-2">
              <h4 className="font-semibold">
                {raidPhaseLabel(index, siegeWaves.length)} &middot; {name}
              </h4>
              {lanes.map(([assignment, pressure]) => (
                <p key={assignment} className="mt-1">
                  <strong>{assignment}</strong> &mdash; {pressure}
                </p>
              ))}
              {note && <p className="mt-1">{note}</p>}
              {index === siegeWaves.length - 1 && (
                <p className="mt-1">
                  Enrage hits the entire raid from Turn {quest.enrage_round ?? 9}. Healing received drops to{' '}
                  {quest.enrage_initial_healing ?? 25}% on the first pulse and zero on the next turn. If the encounter
                  remains unresolved when Turn {quest.siege_wipe_turn ?? 12} begins, the entire raid wipes.
                </p>
              )}
            </li>
          ))}
        </ol>
      </section>
      <div className="panel-divider mt-4 flex flex-wrap items-start justify-between gap-x-4 gap-y-2 pt-2">
        <details className="min-w-0 flex-1 text-sm">
          <summary className="cursor-pointer text-amber-200">
            Possible Loot
            {itemLevelLabel(quest)}
          </summary>

          <ul className="mt-2 space-y-1 text-stone-300">
            {quest.loot.materials.map((material) => (
              <li key={material.code}>{material.name}</li>
            ))}

            {quest.loot.equipment.map((item) => (
              <li key={item.code}>
                <EquipmentTooltip item={item} />
              </li>
            ))}
          </ul>
        </details>
        {activeId ? (
          <Link
            className={buttonClass}
            to={'/expeditions/' + activeId}
            state={{ returnTo: '/contract-board?tab=siege' }}
          >
            View Active Siege
          </Link>
        ) : (
          <button type="button" className={buttonClass} disabled={!canStart} onClick={onStart}>
            Start Siege
          </button>
        )}
      </div>
    </article>
  )
}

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
    async (signal: AbortSignal) =>
      [await request<Quest[]>('/quests', 'GET', undefined, false, { signal }), [] as Quest[]] as const,
    [activeExpeditionKey, guild.hall.level],
  )

  const loadRaids = useCallback(
    async (signal: AbortSignal) =>
      Promise.all([
        request<Quest[]>('/dungeon-raids', 'GET', undefined, false, { signal }),
        hardUnlocked ? request<Quest[]>('/dungeon-raids?mode=hard', 'GET', undefined, false, { signal }) : [],
      ]),
    [hardUnlocked, activeExpeditionKey],
  )

  const loadSiege = useCallback(
    async (signal: AbortSignal) =>
      [
        hardUnlocked
          ? await request<Quest>('/siege', 'GET', undefined, false, { signal }).then((quest) => [quest])
          : [],
        [] as Quest[],
      ] as const,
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
    retry: retryParties,
    refresh: refreshParties,
  } = useGuildPagination(loadParties, `${partyKind}:${guild.hall.level}:${activeExpeditionKey}`)

  const loading = contractLoading || partyLoading || loadingMore
  const error = contractError || partyError
  const memberCount = (quest: Quest) => quest.raid_size ?? 4
  const partyName = siege ? 'Siege Group' : raid ? 'Raid Group' : 'Party'
  const requirements = (quest: Quest) =>
    `Requires ${memberCount(quest)} adventurers, all level ${quest.suggested_level} or higher.`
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
  const dispatchedQuests = new Set(guild.active_expeditions.map((expedition) => expedition.quest_code))
  const members = parties?.flatMap((party) => party.members) ?? []
  const now = useDeadlineClock(members.map(recoveryDeadline))
  const isRecovering = (party: Party) => party.members.some((member) => recoveryDeadline(member) > now)
  const isAway = (party: Party) => party.locked || party.members.some((member) => member.busy)
  const hasParty = Boolean(parties?.some((party) => !isAway(party) && !isRecovering(party))) || hasMore
  const selectedParty = parties?.find((party) => party.id === selected)
  const hallLocked = (quest: Quest) => guild.hall.level < quest.required_hall_level
  const unlocked = quests
    ?.filter((quest) => !hallLocked(quest))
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
  const meetsRequirements = (party: Party, quest: Quest) => {
    if (!raid) return true
    if (
      party.members.length !== memberCount(quest) ||
      !party.members.every((member) => member.level >= quest.suggested_level)
    )
      return false
    return siege
      ? party.kind === 'siege' && party.siege_formations?.length === 6
      : (party.second_formation_type != null) === (quest.raid_size === 8)
  }
  const canDispatch =
    !loading &&
    !error &&
    dispatchQuest &&
    dispatchQuest.normal_cleared !== false &&
    selectedParty &&
    !dispatchedQuests.has(dispatchQuest.code) &&
    !isAway(selectedParty) &&
    !hallLocked(dispatchQuest) &&
    !isRecovering(selectedParty) &&
    meetsRequirements(selectedParty, dispatchQuest)

  function chooseParty(quest: Quest) {
    const firstEligible = parties?.find(
      (party) => !isAway(party) && !isRecovering(party) && meetsRequirements(party, quest),
    )

    setSelected(firstEligible?.id ?? '')
    setSwapLanes(false)
    setFailure('')
    setDispatchQuestCode(quest.code)
    dialog.current?.showModal()
  }

  function loadMoreParties() {
    if (!hasMore || loading || dispatching || error) return

    setFailure('')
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
      onGuildChanged()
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
      retryContracts()
      refreshParties()
      onGuildChanged()
    } finally {
      setDispatching(false)
    }
  }

  const tabs = (
    <ContractBoardTabs tab={mode} hallLevel={guild.hall.level} maxHallLevel={guild.hall.max_level} {...notifications} />
  )
  if (siege && !hardUnlocked)
    return (
      <GuildPage title="Contract Board" art="raids">
        {tabs}
        <p className={panelClass}>Siege unlocks at Guild Hall level {guild.hall.max_level}.</p>
      </GuildPage>
    )
  if (raid && guild.hall.level < 3)
    return (
      <GuildPage title="Contract Board" art="raids">
        {tabs}
        <p className={panelClass}>Dungeon Raids unlock at Guild Hall level 3.</p>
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
              disabled={dispatching}
            >
              <option value="">Choose a {partyName.toLowerCase()}</option>
              {parties?.map((party) => {
                const recovering = isRecovering(party)
                const away = isAway(party)
                return (
                  <option
                    key={party.id}
                    value={party.id}
                    disabled={
                      away ||
                      recovering ||
                      (raid && dispatchQuest !== undefined && !meetsRequirements(party, dispatchQuest))
                    }
                  >
                    {party.name}
                    {raid &&
                      ' (' + party.members.length + '/' + (dispatchQuest ? memberCount(dispatchQuest) : 10) + ')'}
                    {away ? ' · Members Away' : recovering ? ' · Recovering' : ''}
                  </option>
                )
              })}
            </select>
          </label>
          {dispatchQuest?.lane_plan && (
            <div className="parchment-inset space-y-2 px-3 py-2 text-sm">
              {dispatchQuest.lane_plan.lanes.map((lane, index) => {
                const plan = dispatchQuest.lane_plan!
                return (
                  <div key={lane}>
                    <strong>
                      Party {(index === 0) !== swapLanes ? 'A' : 'B'} &middot; {lane}
                    </strong>
                    <p>
                      Area 1 &middot;{' '}
                      {plan.pressure[0][index]
                        ? 'One enemy ignores Taunt and attacks a random adventurer in this lane.'
                        : plan.additional_pressures
                          ? raidPressureDescriptions[plan.additional_pressures[0]]
                          : 'Enemies target this party.'}
                    </p>
                    {plan.objective.lane === index ? (
                      <p>Area 2 &middot; Clear this lane by the end of turn {plan.objective.deadline}.</p>
                    ) : (
                      plan.additional_pressures && (
                        <p>Area 2 &middot; {raidPressureDescriptions[plan.additional_pressures[1]]}</p>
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

          {data && contractError && <ReadState error={contractError} retry={retryContracts} />}
          {contractError && <ReadState error={contractError} retry={retryContracts} />}

          {partyError && <ReadState error={partyError} retry={retryParties} />}
          {failure && (
            <p role="alert" className="text-red-300">
              {failure}
            </p>
          )}
          <div className="flex flex-wrap justify-end gap-2">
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
