import type { JournalEvent } from './expeditionApi'

const damageEvents = ['attack', 'critical', 'enrage_pulse']
const skillResults = ['attack', 'critical', 'heal', 'miss']
const defensiveSkills = ['Guard', 'Stand Together', 'Sanctuary']

function actionText(event: JournalEvent, skill?: JournalEvent) {
  if (event.hp_before === null || event.hp_after === null) return event.text
  const change = event.hp_after - event.hp_before
  const cast = skill?.text.replace(/\.$/, '')
  if (cast && event.kind === 'miss') return cast + ', but ' + event.target + ' avoids the attack.'
  if (cast && event.kind === 'heal' && change === 0) return cast + ', restoring 0 HP to ' + event.target + '.'
  if (event.kind === 'heal' && change > 0) {
    const transition = '. HP rises from ' + event.hp_before + ' to ' + event.hp_after + '.'
    return cast
      ? cast + ', restoring ' + change + ' HP to ' + event.target + transition
      : event.text.replace(transition, ', restoring ' + change + ' HP' + transition)
  }
  if (damageEvents.includes(event.kind)) {
    const transition = '. HP falls from ' + event.hp_before + ' to ' + event.hp_after + '.'
    const damage = Math.max(0, -change) + ' damage'
    if (cast) {
      const blocked = event.blocked_damage ? ' ' + event.target + ' blocks ' + event.blocked_damage + ' damage.' : ''
      return (
        cast +
        ' on ' +
        event.target +
        ', dealing ' +
        damage +
        (event.kind === 'critical' ? ' (critical)' : '') +
        transition +
        blocked
      )
    }
    return event.text.replace(transition, ' for ' + damage + transition)
  }
  return event.text
}

export function journalLines(events: JournalEvent[]) {
  const lines: JournalEvent[] = []
  for (let index = 0; index < events.length; index++) {
    const event = events[index]
    const next = events[index + 1]
    const skill = event.move ?? event.text.slice((event.actor?.length ?? 0) + ' uses '.length).split(' for ')[0]
    if (
      event.kind === 'skill' &&
      / for \d+ MP\.$/.test(event.text) &&
      !defensiveSkills.includes(skill) &&
      next &&
      skillResults.includes(next.kind) &&
      next.round === event.round &&
      next.actor === event.actor &&
      next.target === event.target &&
      next.actor_slot === event.actor_slot &&
      next.target_slot === event.target_slot &&
      next.actor_ally === event.actor_ally &&
      next.target_ally === event.target_ally
    ) {
      const scaling = event.scaling
        ? {
            execute: ' Finishing damage bonus.',
            single_target: ' Single-target damage bonus.',
            two_targets: ' Two-target damage bonus.',
          }[event.scaling]
        : ''
      lines.push({ ...event, text: actionText(next, event) + scaling })
      index++
    } else {
      lines.push({ ...event, text: actionText(event) })
    }
  }
  return lines
}
