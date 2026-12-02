import { partyApi } from './partyApi'
import { useRef, useState } from 'react'
import { recoveryDeadline } from '../adventurers/AdventurerRecovery'
import { useDeadlineClock } from '../../shared/hooks/serverClock'
import { type Party, type PartyKind } from './partyApi'
import { formationNames, type FormationType } from '../combat/formations'
import { adventurerApi, type Adventurer } from '../adventurers/adventurerApi'
import { GuildModal, ReadState, buttonClass } from '../../shared/components/guildUi'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { suggestParty } from './partySuggestion'

async function readLineups(kind: PartyKind) {
  const lineups: Party[] = []
  let cursor: string | undefined
  do {
    const page = await partyApi.parties(cursor, kind)
    lineups.push(...page.data)
    cursor = page.meta.next_cursor ?? undefined
  } while (cursor)
  return lineups
}

const readOptions = () => Promise.all([adventurerApi.roster(), readLineups('quest'), readLineups('raid')])

interface AutoFillProps {
  slots: string[]
  formation: FormationType
  partyId?: string
  roster: Adventurer[]
  onApply: (slots: string[]) => void
}

export function PartyAutoFill({ onApply, ...props }: AutoFillProps) {
  const dialog = useRef<HTMLDialogElement>(null)
  const [open, setOpen] = useState(false)
  function close() {
    dialog.current?.close()
  }

  return (
    <>
      <button
        type="button"
        className={buttonClass}
        disabled={props.slots.every(Boolean) || !props.roster.length}
        onClick={() => {
          setOpen(true)
          dialog.current?.showModal()
        }}
      >
        Auto-Fill Party
      </button>
      <GuildModal dialogRef={dialog} title="Auto-Fill Party" busy={false} wide onClose={() => setOpen(false)}>
        {open && (
          <AutoFillReview
            {...props}
            onCancel={close}
            onApply={(slots) => {
              onApply(slots)
              close()
            }}
          />
        )}
      </GuildModal>
    </>
  )
}

function AutoFillReview({
  slots,
  formation,
  partyId,
  roster,
  onApply,
  onCancel,
}: AutoFillProps & { onCancel: () => void }) {
  const { data, error, retry } = useGuildRead(readOptions)
  const [allowShared, setAllowShared] = useState(false)
  const freshRoster = data?.[0].filter((member) => roster.some((listed) => listed.id === member.id)) ?? []
  const now = useDeadlineClock(freshRoster.map(recoveryDeadline))
  const memberships = new Map<string, Set<string>>()
  const questPartyMembers = new Set<string>()
  for (const lineup of [...(data?.[1] ?? []), ...(data?.[2] ?? [])]) {
    if (lineup.id === partyId) continue
    for (const member of lineup.members) {
      if (lineup.kind === 'quest') questPartyMembers.add(member.adventurer_id)
      if (!memberships.has(member.adventurer_id)) memberships.set(member.adventurer_id, new Set())
      memberships.get(member.adventurer_id)?.add(lineup.name)
    }
  }
  const suggestion = suggestParty(freshRoster, slots, formation, questPartyMembers, allowShared, now)
  const members = suggestion.flatMap((entry) => (entry ? [entry.member] : []))
  const gained = suggestion.some((entry, index) => entry && !slots[index])
  const hasUnfilledSlot = suggestion.some((entry, index) => !entry && !slots[index])
  const totalPower = members.reduce((sum, member) => sum + member.combat_power, 0)
  const unavailable = members.some((member) => member.busy || recoveryDeadline(member) > now)

  return (
    <>
      {!data ? (
        <div className="mt-3">
          <ReadState error={error} retry={retry} />
        </div>
      ) : (
        <>
          <label className="mt-3 flex items-center gap-2 py-2 text-sm">
            <input
              className="ui-checkbox"
              type="checkbox"
              checked={allowShared}
              onChange={(event) => setAllowShared(event.target.checked)}
            />
            Allow adventurers from other saved quest parties
          </label>
          <div className="mt-3 flex flex-wrap justify-between gap-x-3 text-sm font-semibold">
            <span>
              {formationNames[formation]} · {members.length} / {slots.length} members
            </span>
            <span>Total CP {totalPower.toLocaleString()}</span>
          </div>
          <ol aria-label="Suggested lineup" className="mt-2 grid gap-2 sm:grid-cols-2">
            {suggestion.map((entry, index) => {
              const shared = entry ? memberships.get(entry.member.id) : undefined
              return (
                <li key={index} className="parchment-inset min-w-0 p-2 [overflow-wrap:anywhere]">
                  <p className="text-sm font-semibold">
                    Slot {index + 1} · {entry?.member.name ?? 'Empty'}
                  </p>
                  {entry && (
                    <p className="text-sm">
                      Lv. {entry.member.level} <span className="capitalize">{entry.member.class_code}</span>
                      {shared?.size ? ` · Also in ${[...shared].join(', ')}` : ''}
                    </p>
                  )}
                </li>
              )
            })}
          </ol>
          {hasUnfilledSlot && (
            <p className="mt-2 text-sm">
              {allowShared
                ? 'No more available adventurers to fill the empty slots.'
                : 'No more available adventurers outside other saved quest parties. Allow sharing to consider their available members.'}
            </p>
          )}
          {members.length > 0 && (
            <ul className="mt-2 space-y-1 text-sm">
              {!members.some((member) => member.class_code === 'warrior') && <li>No Warrior to draw Taunt.</li>}
              {!members.some((member) => member.class_code === 'cleric') && (
                <li>No Cleric to provide healing or barriers.</li>
              )}
              {members.some((member) => memberships.has(member.id)) && (
                <li>Lineups that share a member can only dispatch one at a time.</li>
              )}
              {unavailable && <li>A selected adventurer is away or recovering.</li>}
            </ul>
          )}
        </>
      )}
      <div className="mt-4 flex flex-wrap justify-end gap-2">
        <button type="button" autoFocus className={buttonClass} onClick={onCancel}>
          Cancel
        </button>
        <button
          type="button"
          className={buttonClass}
          disabled={!gained}
          onClick={() => onApply(slots.map((id, index) => id || suggestion[index]?.member.id || ''))}
        >
          Use Lineup
        </button>
      </div>
    </>
  )
}
