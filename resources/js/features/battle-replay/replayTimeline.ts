export interface ReplayCombatant {
  id: string
  name: string
  side: 'ally' | 'enemy'
  slot: number
  class: string | null
  max_hp: number
  max_mp: number
}

export interface ReplayState {
  hp: number
  mp: number
  barrier: number
  stunned: boolean
  healing_received_percent: number
  effects: { code: string }[]
}

interface ReplayEvent {
  type: string
  seq: number
  wave: number
  turn?: number
  action_id?: number | null
  actor_id?: string | null
  target_id?: string | null
  combatant_id?: string
  fight?: 'split_lanes' | 'shared'
  lanes?: { combatant_id: string; lane: number }[]
  states?: Record<string, ReplayState>
  after?: Partial<ReplayState>
  order?: string[]
  skill?: string
  skill_code?: string
  move?: string
  cause?: string
  reason?: string
  amount?: number
  barrier_amount?: number
  blocked_damage?: number
  mp_restored?: number
  stun_applied?: boolean
  impact_turn?: number
  lane?: number
  cleared?: boolean
  met?: boolean
  deadline?: number
  text?: string
}

export interface ReplayData {
  schema_version: number
  encounter: { title: string }
  outcome: 'victory' | 'defeat'
  raid?: { lanes: string[] }
  combatants: ReplayCombatant[]
  events: ReplayEvent[]
}

export interface ReplayFrame {
  wave: number
  turn: number
  split: boolean
  lanes: Record<string, number>
  laneResults: Record<number, boolean>
  states: Record<string, ReplayState>
  order: string[]
  remaining: string[]
  actor?: string | null
  targets: string[]
  mark: { target: string; turn: number } | null
  events: ReplayEvent[]
}

export function buildReplayFrames(events: ReplayEvent[]) {
  const frames: ReplayFrame[] = []
  let frame: ReplayFrame = {
    wave: 1,
    turn: 0,
    split: false,
    lanes: {},
    laneResults: {},
    states: {},
    order: [],
    remaining: [],
    targets: [],
    mark: null,
    events: [],
  }
  for (const event of events) {
    const last = frame.events[0]
    if (event.type === 'state_changed' && event.combatant_id) {
      const id = event.combatant_id
      if (frame.states[id]) frame.states = { ...frame.states, [id]: { ...frame.states[id], ...event.after } }
      continue
    }
    const sameAction = event.action_id != null && last?.action_id === event.action_id
    const samePressure =
      (last?.type === 'enrage' || last?.cause === 'enrage_pulse') &&
      last.turn === event.turn &&
      (event.cause === 'enrage_pulse' || event.type === 'defeat' || event.type === 'opening_skill')
    const strikeAftermath =
      last?.cause === 'marked_strike' &&
      last.turn === event.turn &&
      (event.type === 'defeat' || event.type === 'opening_skill')
    if (!sameAction && !samePressure && !strikeAftermath) {
      frame = { ...frame, events: [], actor: event.actor_id, targets: [] }
      frames.push(frame)
    }
    frame.events.push(event)
    if (event.target_id && !frame.targets.includes(event.target_id)) frame.targets.push(event.target_id)

    switch (event.type) {
      case 'wave_started':
        frame.wave = event.wave
        frame.turn = 0
        frame.states = event.states ?? {}
        frame.lanes = Object.fromEntries((event.lanes ?? []).map(({ combatant_id, lane }) => [combatant_id, lane]))
        frame.split = event.fight === 'split_lanes'
        frame.laneResults = {}
        frame.order = []
        frame.remaining = []
        frame.mark = null
        break
      case 'turn_started':
        frame.turn = event.turn ?? 0
        frame.order = event.order ?? []
        frame.remaining = frame.order
        break
      case 'lanes_changed':
        frame.lanes = Object.fromEntries((event.lanes ?? []).map(({ combatant_id, lane }) => [combatant_id, lane]))
        frame.laneResults = {}
        break
      case 'action':
        frame.remaining = frame.remaining.slice(frame.remaining.indexOf(event.actor_id ?? '') + 1)
        break
      case 'lane_ended':
        if (event.lane !== undefined) frame.laneResults = { ...frame.laneResults, [event.lane]: Boolean(event.cleared) }
        break
      case 'marked':
        if (event.target_id && event.impact_turn !== undefined)
          frame.mark = { target: event.target_id, turn: event.impact_turn }
        break
      case 'mark_expired':
        frame.mark = null
        break
      case 'damage':
        if (event.cause === 'marked_strike') frame.mark = null
        break
    }
  }
  return frames
}

export function replayLabel(code: string) {
  const label = code.replaceAll('_', ' ')
  return label.charAt(0).toUpperCase() + label.slice(1)
}

export function replayEventText(event: ReplayEvent, name: (id: string) => string, lane: (number: number) => string) {
  if (event.text) return event.text
  const actor = event.actor_id ? name(event.actor_id) : ''
  const target = event.target_id ? name(event.target_id) : ''
  const skill = replayLabel(event.skill ?? event.skill_code ?? event.move ?? 'skill')
  switch (event.type) {
    case 'wave_started':
      return ''
    case 'lanes_changed':
      return ''
    case 'turn_started':
      return 'Turn ' + event.turn + ' begins'
    case 'action':
      return event.skill === 'stun_skip' ? actor + ' skips an action while stunned' : actor + ' uses ' + skill
    case 'skill':
      return ''
    case 'damage':
      return (
        target +
        ' takes ' +
        event.amount +
        ' damage' +
        (event.cause === 'marked_strike'
          ? ' from Marked Strike'
          : event.cause === 'enrage_pulse'
            ? ' from Enrage'
            : event.cause === 'critical'
              ? ' (critical)'
              : '') +
        (event.blocked_damage ? ' · ' + event.blocked_damage + ' blocked' : '')
      )
    case 'healing':
      return target + ' recovers ' + event.amount + ' HP'
    case 'miss':
      return target + ' avoids the attack'
    case 'immune':
      return target + ' is immune to the attack'
    case 'defeat':
      return target + ' falls'
    case 'opening_skill':
      return event.reason === 'expiration' ? skill + ' fades' : actor + ' activates ' + skill
    case 'mp_restore':
      return actor + ' recovers ' + event.mp_restored + ' MP'
    case 'stun_skip':
      return ''
    case 'stun':
    case 'cleric_stun':
      return target + (event.stun_applied ? ' is stunned' : ' resists the stun')
    case 'action_delay':
      return target + ' is affected by an initiative delay'
    case 'enrage':
      return actor + ' enrages'
    case 'marked':
      return target + ' is marked for Turn ' + event.impact_turn
    case 'mark_expired':
      return 'Marked Strike expires after ' + target + ' falls'
    case 'lane_ended':
      return lane(event.lane ?? 0) + (event.cleared ? ' clears' : ' fails')
    case 'objective_resolved':
      return lane(event.lane ?? 0) + (event.met ? ' meets' : ' misses') + ' the Turn ' + event.deadline + ' objective'
    default:
      return [actor || target, replayLabel(event.type)].filter(Boolean).join(' · ')
  }
}
