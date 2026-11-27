import { partyApi } from './partyApi'
import { useCallback, useEffect, useId, useRef, useState, type FormEvent } from 'react'
import { AttributeBreakdown } from '../adventurers/AdventurerTraits'
import { AdventurerStatus, recoveryDeadline } from '../adventurers/AdventurerRecovery'
import { useDeadlineClock } from '../../shared/hooks/serverClock'
import type { ToastMessage } from '../notifications/GuildNotifications'
import { PartyAutoFill } from './PartyAutoFill'
import { Tooltip } from '../../shared/components/Tooltip'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { formationNames, formationRanks, type FormationType, type Party, type PartyKind } from './partyApi'
import { adventurerApi, type Adventurer } from '../adventurers/adventurerApi'
import { FormationList } from './FormationList'
import { GuildModal, ReadState, buttonClass, fieldClass, linkClass, panelClass } from '../../shared/components/guildUi'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { messageFor } from '../../shared/api/api'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

const formationBonuses: Record<FormationType, string[]> = {
  standard: [],
  shield_wall: ['+10% Damage Reduction', '+5% Damage Reduction', '+5% Attack', '+5% Attack'],
  spearhead: ['+10% Damage Reduction', '+5% Attack', '+5% Attack', '+5% Attack'],
  assault: ['+5% Attack', '+5% Attack', '+5% Attack', '+10% Attack'],
}

const availableFormation = (formation: FormationType, rank: number) => formationRanks[formation] <= rank ? formation : 'standard'

function formationOptions(researchRank: number) {
  return (Object.keys(formationNames) as FormationType[]).map((formation) => {
    const rank = formationRanks[formation]
    const locked = rank > researchRank
    return <option key={formation} value={formation} disabled={locked}>
      {formationNames[formation]}{locked && ' (Rank ' + ['I', 'II', 'III'][rank - 1] + ')'}
    </option>
  })
}

const partiesPath = (kind?: PartyKind) => kind === 'raid' ? '/parties?kind=raid' : '/parties'

function PartyForm({ roster, party, kind, formationDrillsRank, onSave, onDelete }: {
  roster: Adventurer[]
  kind: PartyKind
  formationDrillsRank: number
  party?: Party
  onSave: (name: string, memberIds: string[], formationType: FormationType, split?: { second_formation_type: FormationType; first_party_size: number }) => Promise<void>
  onDelete?: () => void
}) {
  const split = kind === 'raid'
  const [secondFormation, setSecondFormation] = useState<FormationType>(party?.second_formation_type ?? 'standard')
  const [savedParties, setSavedParties] = useState<Party[]>([])
  const limit = split ? 8 : 4
  const slotPrefix = useId()
  const [slots, setSlots] = useState(() => Array.from({ length: limit }, (_, index) => party?.members.find((member) => member.slot === index + 1)?.adventurer_id ?? ''))
  const [selectedFormation, setFormation] = useState<FormationType>(party?.formation_type ?? 'standard')
  const formation = availableFormation(selectedFormation, formationDrillsRank)
  const secondPartyFormation = availableFormation(secondFormation, formationDrillsRank)
  const lineupLabel = kind === 'raid' ? 'Raid Group' : 'Party'
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  useEffect(() => {
    if (!split) return
    let cancelled = false
    async function loadSavedParties() {
      try {
        const entries: Party[] = []
        let cursor: string | undefined
        do {
          const page = await partyApi.parties(cursor, 'quest')
          entries.push(...page.data)
          cursor = page.meta.next_cursor ?? undefined
        } while (cursor && !cancelled)
        if (!cancelled) setSavedParties(entries)
      } catch (failure) {
        if (!cancelled) setError(messageFor(failure))
      }
    }
    void loadSavedParties()
    return () => { cancelled = true }
  }, [split])
  const memberIds = slots.filter(Boolean)
  const lineup = roster.filter((member) => memberIds.includes(member.id))
  const totalPower = lineup.length
    ? lineup.reduce((total, member) => total + member.combat_power, 0)
    : null

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy || memberIds.length === 0) return
    const form = new FormData(event.currentTarget)
    const name = String(form.get('name'))
    const formationType = form.get('formation_type') as FormationType
    setBusy(true)
    setError('')
    try {
      const first = slots.slice(0, 4).filter(Boolean)
      const second = slots.slice(4, 8).filter(Boolean)
      await onSave(name, memberIds, formationType, split ? {
        second_formation_type: secondPartyFormation, first_party_size: first.length,
      } : undefined)
      setSlots(Array.from({ length: limit }, (_, index) => split
        ? (index < 4 ? first[index] : second[index - 4]) ?? ''
        : memberIds[index] ?? ''))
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
        <label className="block max-w-md font-semibold">{kind === 'raid' ? 'Raid Group Name' : 'Party Name'}
          <input name="name" maxLength={60} defaultValue={party?.name} required className={fieldClass + ' mt-1 block font-normal'} />
        </label>
        {totalPower !== null && (
          <p className="mt-2 text-sm font-semibold text-amber-100 tabular-nums">Total CP {totalPower.toLocaleString()}</p>
        )}
        {split && party && party.members.length > limit && <p className="mt-2 text-sm text-stone-300">Review both lineups before saving. Adventurers left out of the raid group stay in your roster.</p>}
        <div className="panel-divider mt-5 pt-4">
          <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h3 className="text-xl font-semibold">Formation</h3>
            <div className="flex flex-wrap items-center gap-3">
              <p className="text-sm text-stone-300">{memberIds.length} / {limit} members</p>
              {!split && <PartyAutoFill roster={roster} slots={slots} formation={formation} partyId={party?.id} onApply={setSlots} />}
            </div>
          </div>
          {!split && <label className="mt-3 block max-w-md font-semibold">Formation Type
            <select name="formation_type" value={formation} onChange={(event) => setFormation(event.target.value as FormationType)} className={fieldClass + ' mt-1 block font-normal'}>
              {formationOptions(formationDrillsRank)}
            </select>
          </label>}
          {!roster.length && <p className="mt-2 text-sm"><Link className={linkClass} to="/adventurers?tab=recruitment">Find Recruits</Link> to fill the formation.</p>}
          {memberIds.some((id, index) => id !== slots[index]) && <p className="mt-2 text-sm text-stone-300">Saving moves adventurers up to fill empty slots in order.</p>}
          {(formation !== 'standard' || (split && secondPartyFormation !== 'standard')) && <p className="mt-1 text-sm text-stone-300">
            Bonuses require at least two members.
          </p>}
          <div className="mt-4 grid gap-4 lg:grid-cols-2">
          {(split ? [0, 4] : [0]).map((start) => <section key={start} className={!split ? 'lg:col-span-2' : undefined}>
            {split && <>
              <h4 className="font-semibold">Party {start === 0 ? 'A' : 'B'}{(() => {
                const members = lineup.filter((member) => slots.slice(start, start + 4).includes(member.id))
                return members.length ? ' · Total CP ' + members.reduce((total, member) => total + member.combat_power, 0) : ''
              })()}</h4>
              <label className="mt-2 block text-sm font-semibold">
                Party {start === 0 ? 'A' : 'B'} Formation
                <select name={start === 0 ? 'formation_type' : 'second_formation_type'}
                  className={fieldClass + ' mt-1 block font-normal'}
                  value={start === 0 ? formation : secondPartyFormation}
                  onChange={(event) => (start === 0 ? setFormation : setSecondFormation)(event.target.value as FormationType)}>
                  {formationOptions(formationDrillsRank)}
                </select>
              </label>
              <label className="mt-3 block text-sm">Copy a saved party
                <select className={fieldClass} value="" disabled={!savedParties.length} onChange={(event) => {
                  const source = savedParties.find((candidate) => candidate.id === event.target.value)
                  if (!source) return
                  const other = slots.slice(start === 0 ? 4 : 0, start === 0 ? 8 : 4)
                  const ids = source.members.map((member) => member.adventurer_id)
                  if (ids.some((id) => other.includes(id))) {
                    setError('That party shares an adventurer with the other lineup.')
                    return
                  }
                  setError('')
                  setSlots((previous) => previous.map((id, index) => index >= start && index < start + 4 ? ids[index - start] ?? '' : id))
                  if (start === 0) setFormation(source.formation_type)
                  else setSecondFormation(source.formation_type)
                }}>
                  <option value="">Choose a saved quest party</option>
                  {savedParties.map((candidate) => <option key={candidate.id} value={candidate.id}>{candidate.name}</option>)}
                </select>
              </label>
            </>}
          <ol className={'mt-2 grid gap-3 ' + (split ? '' : 'md:grid-cols-2')}>
            {slots.slice(start, split ? start + 4 : limit).map((selected, localIndex) => {
              const index = start + localIndex
              const slotFormation = split && start === 4 ? secondPartyFormation : formation
              const member = roster.find((adventurer) => adventurer.id === selected)
              return (
                <li key={index} className="parchment-inset min-w-0 p-3">
                  <div className="parchment-inset-title -mx-3 -mt-3 flex items-baseline justify-between gap-2 px-3 py-2 text-sm">
                    <label className="font-serif font-semibold" htmlFor={slotPrefix + index}>Slot {localIndex + 1}</label>
                    {selected && (
                      <button type="button" className={linkClass} aria-label={'Remove adventurer from slot ' + (index + 1)} onClick={() => setSlots(slots.map((id, position) => position === index ? '' : id))}>Remove</button>
                    )}
                  </div>
                  <select
                    id={slotPrefix + index}
                    disabled={!roster.length}
                    className={fieldClass + ' mt-2'}
                    value={selected}
                    onChange={(event) => {
                      const value = event.target.value
                      setSlots(slots.map((id, position) => position === index ? value : id))
                    }}
                  >
                    <option value="">Choose an adventurer</option>
                    {roster.filter((adventurer) => adventurer.id === selected || !slots.includes(adventurer.id)).map((adventurer) => (
                      <option key={adventurer.id} value={adventurer.id}>{adventurer.name} · Level {adventurer.level} {adventurer.class_code} · {adventurer.combat_power.toLocaleString()} CP</option>
                    ))}
                  </select>
                  <p className="mt-2 text-sm text-stone-300">{formationBonuses[slotFormation][localIndex] ?? 'No formation bonus'}</p>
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
          </section>)}
          </div>
        </div>
      </fieldset>
      {error && <p role="alert" className="text-red-300">{error}</p>}
      <div className="flex flex-wrap items-center justify-end gap-3">
        {onDelete && <button type="button" className={linkClass} disabled={busy} onClick={onDelete}>{kind === 'raid' ? 'Delete Raid Group' : 'Delete Party'}</button>}
        <button className={buttonClass} disabled={busy || memberIds.length === 0}>{busy ? 'Saving…' : (party ? 'Save ' : 'Create ') + lineupLabel}</button>
      </div>
    </form>
  )
}

export function PartiesScreen({ hallLevel, formationDrillsRank }: { hallLevel: number; formationDrillsRank: number }) {
  const [params] = useSearchParams()
  const raidsUnlocked = hallLevel >= 3
  const kind = raidsUnlocked && params.get('kind') === 'raid' ? 'raid' : 'quest'
  return (
    <GuildPage title="Lineups" art="parties">
      <nav className="page-tabs" aria-label="Lineup types">
        <Link aria-current={kind === 'quest' ? 'page' : undefined} to={partiesPath('quest')}>Quest Parties</Link>
        {raidsUnlocked ? (
          <Link aria-current={kind === 'raid' ? 'page' : undefined} to={partiesPath('raid')}>Raid Groups</Link>
        ) : (
          <Tooltip locked description="Unlocks at Guild Hall level 3.">Raid Groups</Tooltip>
        )}
      </nav>
      <PartyList key={kind} kind={kind} formationDrillsRank={formationDrillsRank} />
    </GuildPage>
  )
}

function PartyCard({ party, formationDrillsRank }: { party: Party; formationDrillsRank: number }) {
  const capacity = party.kind === 'raid' ? 8 : 4
  const now = useDeadlineClock(party.members.map(recoveryDeadline))
  const hasMembersAway = party.members.some((member) => member.busy)
  const hasMembersRecovering = party.members.some((member) => recoveryDeadline(member) > now)

  return (
    <li className={panelClass}>
      <h2 className="break-words font-serif text-xl font-semibold">
        <Link className="ui-title-link" to={'/parties/' + party.id}>{party.name}</Link>
      </h2>
      <div className="mt-1 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 text-sm">
        <span className="text-stone-300">{party.kind === 'raid' && party.second_formation_type == null ? `${party.members.length} members` : `${party.members.length} / ${capacity} members`}</span>
        {party.members.length > 0 && <span className="font-semibold tabular-nums text-amber-100">Total CP {party.total_combat_power.toLocaleString()}</span>}
      </div>
      {(party.locked || hasMembersAway || hasMembersRecovering) && (
        <div className="mt-2 break-words text-sm text-stone-400">
          {party.locked ? <p className="availability-status">Dispatched on an expedition.</p> : hasMembersAway && <p className="availability-status">Members on expedition.</p>}
          {hasMembersRecovering && <p className="availability-status">Members recovering.</p>}
        </div>
      )}
      {party.second_formation_type != null ? [0, 4].map((start) => <div key={start} className="mt-2">
        <p className="text-sm text-stone-300">Party {start === 0 ? 'A' : 'B'} · {formationNames[availableFormation(start === 0 ? party.formation_type : party.second_formation_type!, formationDrillsRank)]}</p>
        <FormationList members={party.members.filter((member) => member.slot > start && member.slot <= start + 4).map((member) => ({ ...member, slot: member.slot - start }))} />
      </div>) : <>
        <p className="mt-2 text-sm text-stone-300">{formationNames[availableFormation(party.formation_type, formationDrillsRank)]} Formation</p>
        <FormationList members={party.members} />
      </>}
    </li>
  )
}

function PartyList({ kind, formationDrillsRank }: { kind: PartyKind; formationDrillsRank: number }) {
  const load = useCallback(() => Promise.all([partyApi.parties(undefined, kind), adventurerApi.roster()]), [kind])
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
      {!data ? <ReadState error={error} retry={retry} /> : (
        <>
          <div className={panelClass}>
            <h2 className="panel-heading mb-4">{kind === 'raid' ? 'New Raid Group' : 'New Party'}</h2>
            <PartyForm roster={data[1]} kind={kind} formationDrillsRank={formationDrillsRank} onSave={async (name, member_ids, formation_type, split) => {
              const party = await partyApi.createParty({ name, member_ids, kind, formation_type, ...split })
              navigate('/parties/' + party.id)
            }} />
          </div>
          {data[0].data.length ? (
            <ul className="grid items-start gap-3 md:grid-cols-2">
              {[...data[0].data, ...added].map((party) => <PartyCard key={party.id} party={party} formationDrillsRank={formationDrillsRank} />)}
            </ul>
          ) : <p className="text-stone-300">{kind === 'raid' ? 'You have no saved raid groups.' : 'You have no saved parties.'}</p>}
          {pageError && <p role="alert" className="text-red-300">{pageError}</p>}
          {cursor && <button className={buttonClass} disabled={loadingMore} onClick={() => void loadMore()}>{loadingMore ? 'Loading…' : 'Load More Parties'}</button>}
        </>
      )}
    </>
  )
}

export function PartyScreen({ id, formationDrillsRank, showToast }: { id: string; formationDrillsRank: number; showToast: (message: ToastMessage) => void }) {
  const load = useCallback(() => Promise.all([partyApi.party(id), adventurerApi.roster()]), [id])
  const { data, error, retry } = useGuildRead(load)
  const [saved, setSaved] = useState<Party>()
  const [deleting, setDeleting] = useState(false)
  const [deleteError, setDeleteError] = useState('')
  const [deleteConfirmation, setDeleteConfirmation] = useState('')
  const deleteDialog = useRef<HTMLDialogElement>(null)
  const deleteInputId = useId()
  const navigate = useNavigate()
  const party = saved ?? data?.[0]
  const subtitle = party?.locked && party.members.length > 0
    ? 'Total CP ' + party.total_combat_power.toLocaleString()
    : undefined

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
    <GuildPage title={party?.name ?? 'Party'} art="party" subtitle={subtitle} actions={<Link className={buttonClass} to={partiesPath(party?.kind)}>Back to Lineups</Link>}>
      {!data || !party ? <ReadState error={error} retry={retry} /> : (
        <div className={panelClass}>
          {party.locked ? <p className="availability-status">This party is away on an expedition.</p> : (
            <PartyForm roster={data[1]} kind={party.kind} party={party} formationDrillsRank={formationDrillsRank} onSave={async (name, member_ids, formation_type, split) => {
              const result = await partyApi.updateParty(id, { name, member_ids, formation_type, ...split })
              setSaved(result)
              showToast({ title: result.kind === 'raid' ? 'Raid Group Saved' : 'Party Saved', message: result.name })
            }} onDelete={() => {
              setDeleteError('')
              setDeleteConfirmation('')
              deleteDialog.current?.showModal()
            }} />
          )}
        </div>
      )}
      <GuildModal dialogRef={deleteDialog} title={party?.kind === 'raid' ? 'Delete Raid Group?' : 'Delete Party?'} busy={deleting}>
        <p className="mt-2 [overflow-wrap:anywhere]">Delete {party?.name} from your saved {party?.kind === 'raid' ? 'raid groups' : 'parties'}? Its adventurers will stay in your roster.</p>
        <label className="mt-4 block" htmlFor={deleteInputId}>Type <strong>DELETE</strong> to confirm.</label>
        <input id={deleteInputId} className={fieldClass + ' mt-1'} value={deleteConfirmation}
          onChange={(event) => setDeleteConfirmation(event.target.value)} disabled={deleting} autoComplete="off" spellCheck={false} />
        {deleteError && <p role="alert" className="mt-3 text-red-300">{deleteError}</p>}
        <div className="mt-5 flex flex-wrap justify-end gap-2">
          <button type="button" className={buttonClass} autoFocus disabled={deleting} onClick={() => deleteDialog.current?.close()}>Cancel</button>
          <button type="button" className={buttonClass} disabled={deleting || !party || party.locked || deleteConfirmation !== 'DELETE'} onClick={() => void remove()}>
            {deleting ? 'Deleting…' : party?.kind === 'raid' ? 'Delete Raid Group' : 'Delete Party'}
          </button>
        </div>
      </GuildModal>
    </GuildPage>
  )
}
