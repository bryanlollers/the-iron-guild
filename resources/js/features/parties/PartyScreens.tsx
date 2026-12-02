import { partyApi } from './partyApi'
import { useCallback, useEffect, useId, useRef, useState, type FormEvent } from 'react'
import { AttributeBreakdown } from '../adventurers/AdventurerTraits'
import { AdventurerStatus, recoveryDeadline } from '../adventurers/AdventurerRecovery'
import { useDeadlineClock } from '../../shared/hooks/serverClock'
import type { ToastMessage } from '../notifications/GuildNotifications'
import { PartyAutoFill } from './PartyAutoFill'
import { Tooltip } from '../../shared/components/Tooltip'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { type Party, type PartyInput, type PartyKind, type LineupStructure } from './partyApi'
import { formationBonusLabel, formationNames, type Formation, type FormationType } from '../combat/formations'
import { adventurerApi, type Adventurer } from '../adventurers/adventurerApi'
import { FormationList } from './FormationList'
import { GuildModal, ReadState, buttonClass, fieldClass, linkClass, panelClass } from '../../shared/components/guildUi'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { messageFor } from '../../shared/api/api'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

const availableFormation = (formation: FormationType, guildFormations: Formation[]): FormationType =>
  guildFormations.find((entry) => entry.type === formation)?.unlocked ? formation : 'standard'

function slotBonusLabel(guildFormations: Formation[], formation: FormationType, slotIndex: number) {
  const bonus = guildFormations.find((entry) => entry.type === formation)?.slot_bonuses[slotIndex]
  return bonus ? formationBonusLabel(bonus) : 'No formation bonus'
}

function formationOptions(guildFormations: Formation[]) {
  return guildFormations.map(({ type, required_rank: rank, unlocked }) => (
    <option key={type} value={type} disabled={!unlocked}>
      {formationNames[type]}
      {!unlocked && ' (Rank ' + ['I', 'II', 'III'][rank - 1] + ')'}
    </option>
  ))
}

const lineupLabels = { quest: 'Party', raid: 'Raid Group', siege: 'Siege Group' }
const savedLineupLabels = { quest: 'parties', raid: 'raid groups', siege: 'siege groups' }
const partyName = (index: number) => 'Party ' + 'ABCDEF'[index]
const partiesPath = (kind?: PartyKind) => (kind && kind !== 'quest' ? '/parties?kind=' + kind : '/parties')

function savedFormations(party: Party, partyCount: number): FormationType[] {
  if (party.kind === 'siege') return party.siege_formations ?? Array<FormationType>(partyCount).fill('standard')
  return party.second_formation_type ? [party.formation_type, party.second_formation_type] : [party.formation_type]
}

function PartyForm({
  roster,
  party,
  kind,
  guildFormations,
  lineupStructure,
  onSave,
  onDelete,
}: {
  roster: Adventurer[]
  kind: PartyKind
  guildFormations: Formation[]
  lineupStructure: LineupStructure
  party?: Party
  onSave: (input: PartyInput) => Promise<void>
  onDelete?: () => void
}) {
  const partyCount = lineupStructure.party_counts[kind]
  const slotsPerParty = lineupStructure.slots_per_party
  const split = partyCount > 1
  const [savedParties, setSavedParties] = useState<Party[]>([])
  const limit = partyCount * slotsPerParty
  const slotPrefix = useId()
  const [slots, setSlots] = useState(() =>
    Array.from(
      { length: limit },
      (_, index) => party?.members.find((member) => member.slot === index + 1)?.adventurer_id ?? '',
    ),
  )
  const [selectedFormations, setSelectedFormations] = useState(() => {
    const saved = party ? savedFormations(party, partyCount) : []
    return Array.from({ length: partyCount }, (_, index) => saved[index] ?? 'standard')
  })
  const formations = selectedFormations.map((value) => availableFormation(value, guildFormations))
  const formation = formations[0]
  const lineupLabel = lineupLabels[kind]
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  useEffect(() => {
    if (!split) return
    const controller = new AbortController()
    async function loadSavedParties() {
      try {
        const entries: Party[] = []
        let cursor: string | undefined
        do {
          const page = await partyApi.parties(cursor, 'quest', controller.signal)
          entries.push(...page.data)
          cursor = page.meta.next_cursor ?? undefined
        } while (cursor && !controller.signal.aborted)
        if (!controller.signal.aborted) setSavedParties(entries)
      } catch (failure) {
        if (!controller.signal.aborted) setError(messageFor(failure))
      }
    }
    void loadSavedParties()
    return () => controller.abort()
  }, [split])
  const memberIds = slots.filter(Boolean)
  const lineup = roster.filter((member) => memberIds.includes(member.id))
  const totalPower = lineup.length ? lineup.reduce((total, member) => total + member.combat_power, 0) : null

  function setFormation(index: number, value: FormationType) {
    setSelectedFormations((previous) => previous.map((selection, position) => (position === index ? value : selection)))
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy || memberIds.length === 0) return
    const form = new FormData(event.currentTarget)
    const name = String(form.get('name'))
    setBusy(true)
    setError('')
    try {
      const parties = formations.map((formation_type, index) => ({
        formation_type,
        member_ids: slots.slice(index * slotsPerParty, index * slotsPerParty + slotsPerParty).filter(Boolean),
      }))
      await onSave(
        kind === 'siege'
          ? { name, siege_parties: parties }
          : {
              name,
              member_ids: memberIds,
              formation_type: formation,
              ...(split
                ? { second_formation_type: formations[1], first_party_size: parties[0].member_ids.length }
                : {}),
            },
      )
      setSlots(
        parties.flatMap(({ member_ids }) =>
          Array.from({ length: slotsPerParty }, (_, index) => member_ids[index] ?? ''),
        ),
      )
    } catch (failure) {
      setError(messageFor(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={save} className="space-y-5">
      <fieldset disabled={busy}>
        <legend className="sr-only">Party Formation</legend>
        <label className="block max-w-md font-semibold">
          {lineupLabel} Name
          <input
            name="name"
            maxLength={60}
            defaultValue={party?.name}
            required
            className={fieldClass + ' mt-1 block font-normal'}
          />
        </label>
        {totalPower !== null && (
          <p className="mt-2 text-sm font-semibold text-amber-100 tabular-nums">
            Total CP {totalPower.toLocaleString()}
          </p>
        )}
        {split && party && party.members.length > limit && (
          <p className="mt-2 text-sm text-stone-300">
            Review both lineups before saving. Adventurers left out of the raid group stay in your roster.
          </p>
        )}
        <div className="panel-divider mt-5 pt-4">
          <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h3 className="text-xl font-semibold">Formation</h3>
            <div className="flex flex-wrap items-center gap-3">
              <p className="text-sm text-stone-300">
                {memberIds.length} / {limit} members
              </p>
              {!split && (
                <PartyAutoFill
                  roster={roster}
                  slots={slots}
                  formation={formation}
                  partyId={party?.id}
                  onApply={setSlots}
                />
              )}
            </div>
          </div>
          {!split && (
            <label className="mt-3 block max-w-md font-semibold">
              Formation Type
              <select
                name="formation_type"
                value={formation}
                onChange={(event) => setFormation(0, event.target.value as FormationType)}
                className={fieldClass + ' mt-1 block font-normal'}
              >
                {formationOptions(guildFormations)}
              </select>
            </label>
          )}
          {!roster.length && (
            <p className="mt-2 text-sm">
              <Link className={linkClass} to="/adventurers?tab=recruitment">
                Find Recruits
              </Link>{' '}
              to fill the formation.
            </p>
          )}
          {slots.some((id, index) => id && index % slotsPerParty !== 0 && !slots[index - 1]) && (
            <p className="mt-2 text-sm text-stone-300">
              Saving moves adventurers up to fill empty slots within each party.
            </p>
          )}
          {formations.some((value) => value !== 'standard') && (
            <p className="mt-1 text-sm text-stone-300">Bonuses require at least two members.</p>
          )}
          <div className="mt-4 grid gap-4 lg:grid-cols-2">
            {formations.map((slotFormation, partyIndex) => {
              const start = partyIndex * slotsPerParty
              return (
                <section key={start} className={!split ? 'lg:col-span-2' : undefined}>
                  {split && (
                    <>
                      <h4 className="font-semibold">
                        {partyName(partyIndex)}
                        {(() => {
                          const members = lineup.filter((member) =>
                            slots.slice(start, start + slotsPerParty).includes(member.id),
                          )
                          return members.length
                            ? ' · Total CP ' + members.reduce((total, member) => total + member.combat_power, 0)
                            : ''
                        })()}
                      </h4>
                      <label className="mt-2 block text-sm font-semibold">
                        {partyName(partyIndex)} Formation
                        <select
                          className={fieldClass + ' mt-1 block font-normal'}
                          value={slotFormation}
                          onChange={(event) => setFormation(partyIndex, event.target.value as FormationType)}
                        >
                          {formationOptions(guildFormations)}
                        </select>
                      </label>
                      <label className="mt-3 block text-sm">
                        Copy a saved party
                        <select
                          className={fieldClass}
                          value=""
                          disabled={!savedParties.length}
                          onChange={(event) => {
                            const source = savedParties.find((candidate) => candidate.id === event.target.value)
                            if (!source) return
                            const other = [...slots.slice(0, start), ...slots.slice(start + slotsPerParty)]
                            const ids = source.members.map((member) => member.adventurer_id)
                            if (ids.some((id) => other.includes(id))) {
                              setError('That party shares an adventurer with another party in this lineup.')
                              return
                            }
                            setError('')
                            setSlots((previous) =>
                              previous.map((id, index) =>
                                index >= start && index < start + slotsPerParty ? (ids[index - start] ?? '') : id,
                              ),
                            )
                            setFormation(partyIndex, source.formation_type)
                          }}
                        >
                          <option value="">Choose a saved quest party</option>
                          {savedParties.map((candidate) => (
                            <option key={candidate.id} value={candidate.id}>
                              {candidate.name}
                            </option>
                          ))}
                        </select>
                      </label>
                    </>
                  )}
                  <ol className={'mt-2 grid gap-3 ' + (split ? '' : 'md:grid-cols-2')}>
                    {slots.slice(start, split ? start + slotsPerParty : limit).map((selected, localIndex) => {
                      const index = start + localIndex
                      const member = roster.find((adventurer) => adventurer.id === selected)
                      return (
                        <li key={index} className="parchment-inset min-w-0 p-3">
                          <div className="parchment-inset-title -mx-3 -mt-3 flex items-baseline justify-between gap-2 px-3 py-2 text-sm">
                            <label className="font-serif font-semibold" htmlFor={slotPrefix + index}>
                              Slot {localIndex + 1}
                            </label>
                            {selected && (
                              <button
                                type="button"
                                className={linkClass}
                                aria-label={'Remove adventurer from slot ' + (index + 1)}
                                onClick={() => setSlots(slots.map((id, position) => (position === index ? '' : id)))}
                              >
                                Remove
                              </button>
                            )}
                          </div>
                          <select
                            id={slotPrefix + index}
                            disabled={!roster.length}
                            className={fieldClass + ' mt-2'}
                            value={selected}
                            onChange={(event) => {
                              const value = event.target.value
                              setSlots(slots.map((id, position) => (position === index ? value : id)))
                            }}
                          >
                            <option value="">Choose an adventurer</option>
                            {roster
                              .filter((adventurer) => adventurer.id === selected || !slots.includes(adventurer.id))
                              .map((adventurer) => (
                                <option key={adventurer.id} value={adventurer.id}>
                                  {adventurer.name} · Level {adventurer.level} {adventurer.class_code} ·{' '}
                                  {adventurer.combat_power.toLocaleString()} CP
                                </option>
                              ))}
                          </select>
                          <p className="mt-2 text-sm text-stone-300">
                            {slotBonusLabel(guildFormations, slotFormation, localIndex)}
                          </p>
                          {member && (
                            <div className="mt-2">
                              <AttributeBreakdown profile={member.combat_profile} traits={member.traits} />
                              <AdventurerStatus member={member} />
                            </div>
                          )}
                        </li>
                      )
                    })}
                  </ol>
                </section>
              )
            })}
          </div>
        </div>
      </fieldset>
      {error && (
        <p role="alert" className="text-red-300">
          {error}
        </p>
      )}
      <div className="flex flex-wrap items-center justify-end gap-3">
        {onDelete && (
          <button type="button" className={linkClass} disabled={busy} onClick={onDelete}>
            Delete {lineupLabel}
          </button>
        )}
        <button className={buttonClass} disabled={busy || memberIds.length === 0}>
          {busy ? 'Saving…' : (party ? 'Save ' : 'Create ') + lineupLabel}
        </button>
      </div>
    </form>
  )
}

export function PartiesScreen({
  hallLevel,
  maxHallLevel,
  raidUnlockLevel,
  guildFormations,
  lineupStructure,
}: {
  hallLevel: number
  maxHallLevel: number
  raidUnlockLevel: number
  guildFormations: Formation[]
  lineupStructure: LineupStructure
}) {
  const [params] = useSearchParams()
  const raidsUnlocked = hallLevel >= raidUnlockLevel
  const siegeUnlocked = hallLevel >= maxHallLevel
  const requested = params.get('kind')
  let kind: PartyKind = 'quest'
  if ((requested === 'raid' && raidsUnlocked) || (requested === 'siege' && siegeUnlocked)) {
    kind = requested
  }
  return (
    <GuildPage title="Lineups" art="parties">
      <nav className="page-tabs" aria-label="Lineup types">
        <Link aria-current={kind === 'quest' ? 'page' : undefined} to={partiesPath('quest')}>
          Quest Parties
        </Link>
        {raidsUnlocked ? (
          <Link aria-current={kind === 'raid' ? 'page' : undefined} to={partiesPath('raid')}>
            Raid Groups
          </Link>
        ) : (
          <Tooltip locked description={`Unlocks at Guild Hall level ${raidUnlockLevel}.`}>
            Raid Groups
          </Tooltip>
        )}
        {siegeUnlocked ? (
          <Link aria-current={kind === 'siege' ? 'page' : undefined} to={partiesPath('siege')}>
            Siege Groups
          </Link>
        ) : (
          <Tooltip locked description={`Unlocks at Guild Hall level ${maxHallLevel}.`}>
            Siege Groups
          </Tooltip>
        )}
      </nav>
      <PartyList key={kind} kind={kind} guildFormations={guildFormations} lineupStructure={lineupStructure} />
    </GuildPage>
  )
}

function PartyCard({
  party,
  guildFormations,
  lineupStructure,
}: {
  party: Party
  guildFormations: Formation[]
  lineupStructure: LineupStructure
}) {
  const slotsPerParty = lineupStructure.slots_per_party
  const partyCount = lineupStructure.party_counts[party.kind]
  const capacity = partyCount * slotsPerParty
  const formations = savedFormations(party, partyCount)
  const now = useDeadlineClock(party.members.map(recoveryDeadline))
  const hasMembersAway = party.members.some((member) => member.busy)
  const hasMembersRecovering = party.members.some((member) => recoveryDeadline(member) > now)

  return (
    <li className={panelClass}>
      <h2 className="break-words font-serif text-xl font-semibold">
        <Link className="ui-title-link" to={'/parties/' + party.id}>
          {party.name}
        </Link>
      </h2>
      <div className="mt-1 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 text-sm">
        <span className="text-stone-300">
          {party.kind === 'raid' && party.second_formation_type == null
            ? `${party.members.length} members`
            : `${party.members.length} / ${capacity} members`}
        </span>
        {party.members.length > 0 && (
          <span className="font-semibold tabular-nums text-amber-100">
            Total CP {party.total_combat_power.toLocaleString()}
          </span>
        )}
      </div>
      {(party.locked || hasMembersAway || hasMembersRecovering) && (
        <div className="mt-2 break-words text-sm text-stone-400">
          {party.locked ? (
            <p className="availability-status">Dispatched on an expedition.</p>
          ) : (
            hasMembersAway && <p className="availability-status">Members on expedition.</p>
          )}
          {hasMembersRecovering && <p className="availability-status">Members recovering.</p>}
        </div>
      )}
      {formations.length > 1 ? (
        formations.map((formation, partyIndex) => {
          const start = partyIndex * slotsPerParty
          return (
            <div key={start} className="mt-2">
              <p className="text-sm text-stone-300">
                {partyName(partyIndex)} · {formationNames[availableFormation(formation, guildFormations)]}
              </p>
              <FormationList
                members={party.members
                  .filter((member) => member.slot > start && member.slot <= start + slotsPerParty)
                  .map((member) => ({ ...member, slot: member.slot - start }))}
              />
            </div>
          )
        })
      ) : (
        <>
          <p className="mt-2 text-sm text-stone-300">
            {formationNames[availableFormation(party.formation_type, guildFormations)]} Formation
          </p>
          <FormationList members={party.members} />
        </>
      )}
    </li>
  )
}

function PartyList({
  kind,
  guildFormations,
  lineupStructure,
}: {
  kind: PartyKind
  guildFormations: Formation[]
  lineupStructure: LineupStructure
}) {
  const load = useCallback(
    (signal: AbortSignal) => Promise.all([partyApi.parties(undefined, kind, signal), adventurerApi.roster(signal)]),
    [kind],
  )
  const { data, error, retry } = useGuildRead(load)
  const [added, setAdded] = useState<Party[]>([])
  const [nextCursor, setNextCursor] = useState<string | null>()
  const [loadingMore, setLoadingMore] = useState(false)
  const [pageError, setPageError] = useState('')
  const navigate = useNavigate()
  const cursor = nextCursor === undefined ? data?.[0].meta.next_cursor : nextCursor

  async function loadMore() {
    if (!cursor) return
    setLoadingMore(true)
    setPageError('')
    try {
      const page = await partyApi.parties(cursor, kind)
      setAdded((previous) => [...previous, ...page.data])
      setNextCursor(page.meta.next_cursor)
    } catch (failure) {
      setPageError(messageFor(failure))
    } finally {
      setLoadingMore(false)
    }
  }

  return (
    <>
      {!data ? (
        <ReadState error={error} retry={retry} />
      ) : (
        <>
          <div className={panelClass}>
            <h2 className="panel-heading mb-4">New {lineupLabels[kind]}</h2>
            <PartyForm
              roster={data[1]}
              kind={kind}
              guildFormations={guildFormations}
              lineupStructure={lineupStructure}
              onSave={async (input) => {
                const party = await partyApi.createParty({ ...input, kind })
                navigate('/parties/' + party.id)
              }}
            />
          </div>
          {data[0].data.length ? (
            <ul className="grid items-start gap-3 md:grid-cols-2">
              {[...data[0].data, ...added].map((party) => (
                <PartyCard
                  key={party.id}
                  party={party}
                  guildFormations={guildFormations}
                  lineupStructure={lineupStructure}
                />
              ))}
            </ul>
          ) : (
            <p className="text-stone-300">You have no saved {savedLineupLabels[kind]}.</p>
          )}
          {pageError && (
            <p role="alert" className="text-red-300">
              {pageError}
            </p>
          )}
          {cursor && (
            <button className={buttonClass} disabled={loadingMore} onClick={() => void loadMore()}>
              {loadingMore ? 'Loading…' : 'Load More Parties'}
            </button>
          )}
        </>
      )}
    </>
  )
}

export function PartyScreen({
  id,
  guildFormations,
  lineupStructure,
  showToast,
}: {
  id: string
  guildFormations: Formation[]
  lineupStructure: LineupStructure
  showToast: (message: ToastMessage) => void
}) {
  const load = useCallback(
    (signal: AbortSignal) => Promise.all([partyApi.party(id, signal), adventurerApi.roster(signal)]),
    [id],
  )
  const { data, error, retry } = useGuildRead(load)
  const [saved, setSaved] = useState<Party>()
  const [deleting, setDeleting] = useState(false)
  const [deleteError, setDeleteError] = useState('')
  const [deleteConfirmation, setDeleteConfirmation] = useState('')
  const deleteDialog = useRef<HTMLDialogElement>(null)
  const deleteInputId = useId()
  const navigate = useNavigate()
  const party = saved ?? data?.[0]
  const subtitle =
    party?.locked && party.members.length > 0 ? 'Total CP ' + party.total_combat_power.toLocaleString() : undefined

  async function remove() {
    if (!party || party.locked || deleting || deleteConfirmation !== 'DELETE') return

    setDeleting(true)
    setDeleteError('')
    try {
      await partyApi.deleteParty(id)
      navigate(partiesPath(party.kind))
    } catch (failure) {
      setDeleteError(messageFor(failure))
      setDeleting(false)
    }
  }

  return (
    <GuildPage
      title={party?.name ?? 'Party'}
      art="party"
      subtitle={subtitle}
      actions={
        <Link className={buttonClass} to={partiesPath(party?.kind)}>
          Back to Lineups
        </Link>
      }
    >
      {!data || !party ? (
        <ReadState error={error} retry={retry} />
      ) : (
        <div className={panelClass}>
          {party.locked ? (
            <p className="availability-status">This party is away on an expedition.</p>
          ) : (
            <PartyForm
              roster={data[1]}
              kind={party.kind}
              party={party}
              guildFormations={guildFormations}
              lineupStructure={lineupStructure}
              onSave={async (input) => {
                const result = await partyApi.updateParty(id, input)
                setSaved(result)
                showToast({ title: lineupLabels[result.kind] + ' Saved', message: result.name })
              }}
              onDelete={() => {
                setDeleteError('')
                setDeleteConfirmation('')
                deleteDialog.current?.showModal()
              }}
            />
          )}
        </div>
      )}
      <GuildModal
        dialogRef={deleteDialog}
        title={'Delete ' + lineupLabels[party?.kind ?? 'quest'] + '?'}
        busy={deleting}
      >
        <p className="mt-2 [overflow-wrap:anywhere]">
          Delete {party?.name} from your saved {savedLineupLabels[party?.kind ?? 'quest']}? Its adventurers will stay in
          your roster.
        </p>
        <label className="mt-4 block" htmlFor={deleteInputId}>
          Type <strong>DELETE</strong> to confirm.
        </label>
        <input
          id={deleteInputId}
          className={fieldClass + ' mt-1'}
          value={deleteConfirmation}
          onChange={(event) => setDeleteConfirmation(event.target.value)}
          disabled={deleting}
          autoComplete="off"
          spellCheck={false}
        />
        {deleteError && (
          <p role="alert" className="mt-3 text-red-300">
            {deleteError}
          </p>
        )}
        <div className="mt-5 flex flex-wrap justify-end gap-2">
          <button
            type="button"
            className={buttonClass}
            autoFocus
            disabled={deleting}
            onClick={() => deleteDialog.current?.close()}
          >
            Cancel
          </button>
          <button
            type="button"
            className={buttonClass}
            disabled={deleting || !party || party.locked || deleteConfirmation !== 'DELETE'}
            onClick={() => void remove()}
          >
            {deleting ? 'Deleting…' : 'Delete ' + lineupLabels[party?.kind ?? 'quest']}
          </button>
        </div>
      </GuildModal>
    </GuildPage>
  )
}
