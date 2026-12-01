import { useCallback, useEffect, useId, useRef, useState } from 'react'
import { EquipmentTooltip, equipmentBonusLabels, equipmentClassLabel, equipmentDisplayName } from './EquipmentTooltip'
import { Link, useSearchParams } from 'react-router-dom'
import { request, messageFor } from '../../shared/api/api'
import {
  inventoryApi,
  type AutoEquipPlan,
  type EquipmentSalvagePayout,
  type Item,
  type EquipmentSlot,
  type EquipmentTooltipItem,
} from './inventoryApi'
import type { ClassCode } from '../combat/combatProfile'
import type { ToastMessage } from '../notifications/GuildNotifications'
import { buttonClass, fieldClass, GuildModal, linkClass, panelClass, ReadState } from '../../shared/components/guildUi'
import { ClassFilter } from '../combat/ClassFilter'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { rarityLabel, slots, formatPowerDelta } from './equipmentLabels'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

const rarities = ['Common', 'Uncommon', 'Rare', 'Epic', 'Legendary']

interface InventoryScreenProps {
  showToast: (message: ToastMessage) => void
}

export function InventoryScreen({ showToast }: InventoryScreenProps) {
  const [params] = useSearchParams()
  const lookup = params.get('tab') === 'gear-sources'
  return (
    <GuildPage title="Inventory" art="inventory">
      <nav className="page-tabs" aria-label="Inventory sections">
        <Link aria-current={!lookup ? 'page' : undefined} to="/inventory">
          Stash
        </Link>
        <Link aria-current={lookup ? 'page' : undefined} to="/inventory?tab=gear-sources">
          Gear Sources
        </Link>
      </nav>
      {lookup ? <GearSourceLookup /> : <InventoryContents showToast={showToast} />}
    </GuildPage>
  )
}

function InventoryContents({ showToast }: InventoryScreenProps) {
  const [slot, setSlot] = useState('all')
  const [rarity, setRarity] = useState('all')
  const [classCode, setClassCode] = useState<ClassCode | 'all'>('all')
  const [location, setLocation] = useState<'stash' | 'equipped' | 'all'>('all')
  const materials = useGuildRead(inventoryApi.materials)
  const dialog = useRef<HTMLDialogElement>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  const [salvageItem, setSalvageItem] = useState<Item | null>(null)

  function handleSalvaged(payout: EquipmentSalvagePayout) {
    setSalvageItem(null)
    setRevision((previous) => previous + 1)
    materials.retry()
    showToast({ title: 'Equipment Salvaged', message: `You received ${salvagePayoutLabel(payout)}.` })
  }

  async function unequipAll() {
    setBusy(true)
    setError('')
    try {
      const { unequipped, locked } = await inventoryApi.unequipAll()
      setRevision((previous) => previous + 1)
      dialog.current?.close()
      const returned = unequipped === 1 ? '1 item returned to the stash.' : `${unequipped} items returned to the stash.`
      const remaining =
        locked === 1
          ? '1 item is still equipped on an expedition.'
          : `${locked} items are still equipped on expeditions.`
      showToast({
        title: 'Unequip All',
        message: locked ? `${returned} ${remaining}` : unequipped ? returned : 'No equipment is currently worn.',
      })
    } catch (failure) {
      setError(messageFor(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <div className="flex flex-wrap justify-end gap-2">
        <AutoEquipControls
          onEquipped={(count) => {
            setRevision((previous) => previous + 1)
            showToast({
              title: 'Auto Equip All',
              message: count === 1 ? '1 item equipped.' : `${count} items equipped.`,
            })
          }}
        />
        <button
          type="button"
          className={buttonClass}
          onClick={() => {
            setError('')
            dialog.current?.showModal()
          }}
        >
          Unequip All
        </button>
      </div>
      <div
        className={panelClass + ' grid gap-3 sm:grid-cols-2 xl:grid-cols-4'}
        role="group"
        aria-label="Equipment filters"
      >
        <label className="flex items-center gap-2">
          <span className="text-sm font-semibold">Slot</span>
          <select className={fieldClass} value={slot} onChange={(event) => setSlot(event.target.value)}>
            <option value="all">All Slots</option>
            {Object.entries(slots).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
        </label>
        <label className="flex items-center gap-2">
          <span className="text-sm font-semibold">Rarity</span>
          <select className={fieldClass} value={rarity} onChange={(event) => setRarity(event.target.value)}>
            <option value="all">All Rarities</option>
            {rarities.map((label) => (
              <option key={label} value={label.toLowerCase()}>
                {label}
              </option>
            ))}
          </select>
        </label>
        <ClassFilter value={classCode} onChange={setClassCode} />
        <label className="flex items-center gap-2">
          <span className="text-sm font-semibold">Location</span>
          <select
            className={fieldClass}
            value={location}
            onChange={(event) => setLocation(event.target.value as typeof location)}
          >
            <option value="all">All Locations</option>
            <option value="stash">In Stash</option>
            <option value="equipped">Equipped</option>
          </select>
        </label>
      </div>
      <InventoryEquipment
        key={[slot, rarity, classCode, location, revision].join(':')}
        slot={slot}
        rarity={rarity}
        classCode={classCode}
        location={location}
        onSalvageRequested={setSalvageItem}
      />
      {salvageItem && (
        <EquipmentSalvageModal item={salvageItem} onClose={() => setSalvageItem(null)} onConfirmed={handleSalvaged} />
      )}
      <GuildModal dialogRef={dialog} title="Unequip All Equipment?" busy={busy}>
        <p className="mt-3">
          Return all worn weapons, armor, and accessories to the stash, regardless of the filters above. Adventurers on
          expeditions keep their equipment.
        </p>
        {error && (
          <p role="alert" className="mt-3 text-sm text-red-700">
            {error}
          </p>
        )}
        <div className="mt-4 flex justify-end gap-2">
          <button
            type="button"
            autoFocus
            className={buttonClass}
            disabled={busy}
            onClick={() => dialog.current?.close()}
          >
            Cancel
          </button>
          <button type="button" className={buttonClass} disabled={busy} onClick={() => void unequipAll()}>
            {busy ? 'Unequipping…' : 'Confirm Unequip All'}
          </button>
        </div>
      </GuildModal>
      <section className={panelClass}>
        <h2 className="panel-heading">Crafting Materials</h2>
        {!materials.data ? (
          <ReadState error={materials.error} retry={materials.retry} />
        ) : materials.data.length === 0 ? (
          <p className="mt-2 text-stone-300">No materials in the stash.</p>
        ) : (
          <ul className="panel-divided-list parchment-inset mt-3">
            {materials.data.map((stack) => (
              <li key={stack.code} className="flex justify-between gap-2 py-2">
                <span>
                  {stack.name} <span className="capitalize text-stone-400">· {stack.kind}</span>
                </span>
                <span>×{stack.quantity}</span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  )
}

function AutoEquipControls({ onEquipped }: { onEquipped: (count: number) => void }) {
  const dialog = useRef<HTMLDialogElement>(null)
  const [plan, setPlan] = useState<AutoEquipPlan | null>(null)
  const assignments = plan?.adventurers.filter((member) => member.items.length > 0) ?? []
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function loadPlan() {
    setPlan(null)
    setError('')
    try {
      setPlan(await inventoryApi.previewAutoEquip())
    } catch (failure) {
      setError(messageFor(failure))
    }
  }

  async function apply() {
    setBusy(true)
    setError('')
    try {
      const result = await inventoryApi.autoEquip()
      dialog.current?.close()
      onEquipped(result.equipped)
    } catch (failure) {
      setError(messageFor(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <button
        type="button"
        className={buttonClass}
        onClick={() => {
          dialog.current?.showModal()
          void loadPlan()
        }}
      >
        Auto Equip All
      </button>
      <GuildModal dialogRef={dialog} title="Auto Equip All" busy={busy} wide>
        <p className="mt-3 text-sm">
          Fill empty slots and upgrade equipped gear when it increases CP. Adventurers on expeditions keep their
          loadouts.
        </p>
        {!plan ? (
          <div className="mt-3">
            <ReadState error={error} retry={() => void loadPlan()} />
          </div>
        ) : assignments.length ? (
          <ul className="auto-equip-list panel-divided-list parchment-inset mt-3 max-h-[45vh] min-w-0 overflow-x-hidden overflow-y-auto">
            {assignments.map((member) => (
              <li key={member.id} className="py-2">
                <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                  <span className="min-w-0 font-semibold [overflow-wrap:anywhere]">{member.name}</span>
                  <span className="whitespace-nowrap text-sm font-semibold">
                    {formatPowerDelta(member.cp_gain)} CP total
                  </span>
                </div>
                <ul className="mt-1 text-sm">
                  {member.items.map((item) => (
                    <li key={item.slot} className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-2 py-0.5">
                      <span className="[overflow-wrap:anywhere]">
                        {slots[item.slot]} ·{' '}
                        <span data-equipment-rarity={item.rarity}>{equipmentDisplayName(item.name)}</span>
                      </span>
                      <span className="whitespace-nowrap text-right tabular-nums">
                        {formatPowerDelta(item.cp_gain)} CP
                      </span>
                      {item.replaced.length > 0 && (
                        <span className="col-span-2 text-xs text-stone-400 [overflow-wrap:anywhere]">
                          Replaces {item.replaced.map(equipmentDisplayName).join(', ')}
                        </span>
                      )}
                    </li>
                  ))}
                </ul>
              </li>
            ))}
          </ul>
        ) : (
          <p className="mt-3">No eligible stash gear would increase CP.</p>
        )}
        {plan && error && (
          <p role="alert" className="mt-3 text-sm text-red-700">
            {error}
          </p>
        )}
        <div className="mt-4 flex flex-wrap justify-end gap-2">
          <button
            type="button"
            autoFocus
            className={buttonClass}
            disabled={busy}
            onClick={() => dialog.current?.close()}
          >
            Cancel
          </button>
          <button type="button" className={buttonClass} disabled={busy || !plan?.equipped} onClick={() => void apply()}>
            {busy ? 'Equipping…' : 'Confirm Auto Equip'}
          </button>
        </div>
      </GuildModal>
    </>
  )
}

type SourceItem = EquipmentTooltipItem & { code: string; slot: EquipmentSlot }

interface GearSources {
  available_item_levels: number[]
  hall_level: number
  workshop_hall_level: number
  sources: {
    code: string
    title: string
    kind: 'quest' | 'raid' | 'siege' | 'exchange'
    mode: 'easy' | 'normal' | 'hard' | null
    suggested_level: number
    hall_level: number
    needs_normal_clear: boolean
    items: SourceItem[]
  }[]
  recipes: SourceItem[]
}

function GearSourceLookup() {
  const [level, setLevel] = useState(1)
  const [slot, setSlot] = useState('all')
  const [classCode, setClassCode] = useState<ClassCode | 'all'>('all')
  const [rarity, setRarity] = useState('all')
  const load = useCallback(
    (signal: AbortSignal) => {
      const query = new URLSearchParams({ level: String(level) })

      for (const [key, value] of Object.entries({
        slot,
        class_code: classCode,
        rarity,
      })) {
        if (value !== 'all') query.set(key, value)
      }

      return request<GearSources>('/inventory/gear-sources?' + query, 'GET', undefined, false, { signal })
    },
    [level, slot, classCode, rarity],
  )
  const { data, error, retry } = useGuildRead(load)

  return (
    <>
      <div
        className={panelClass + ' grid gap-3 sm:grid-cols-2 xl:grid-cols-4'}
        role="group"
        aria-label="Gear source filters"
      >
        <label className="flex items-center gap-2">
          <span className="shrink-0 text-sm font-semibold">Item Level</span>
          <select
            className={fieldClass}
            value={level}
            disabled={!data}
            onChange={(event) => setLevel(Number(event.target.value))}
          >
            {data?.available_item_levels.map((value) => (
              <option key={value} value={value}>
                {value}
              </option>
            ))}
          </select>
        </label>
        <label className="flex items-center gap-2">
          <span className="text-sm font-semibold">Slot</span>
          <select className={fieldClass} value={slot} onChange={(event) => setSlot(event.target.value)}>
            <option value="all">All Slots</option>
            {Object.entries(slots).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
        </label>
        <ClassFilter value={classCode} onChange={setClassCode} />
        <label className="flex items-center gap-2">
          <span className="text-sm font-semibold">Rarity</span>
          <select className={fieldClass} value={rarity} onChange={(event) => setRarity(event.target.value)}>
            <option value="all">All Rarities</option>
            {rarities.map((label) => (
              <option key={label} value={label.toLowerCase()}>
                {label}
              </option>
            ))}
          </select>
        </label>
      </div>
      {!data ? (
        <ReadState error={error} retry={retry} />
      ) : !data.sources.length && !data.recipes.length ? (
        <p className="text-stone-300">No gear sources match these filters.</p>
      ) : (
        <div className="grid gap-3 sm:grid-cols-2">
          {data.sources.map((source) => {
            const requirements = [
              data.hall_level < source.hall_level ? 'Requires Guild Hall Level ' + source.hall_level : null,
              source.needs_normal_clear ? 'Requires a Normal clear' : null,
            ].filter(Boolean)

            const sourceDetails = {
              quest: {
                path: `/contract-board?level=${source.suggested_level}&difficulty=${source.mode}`,
                label: 'View Quests',
                description: `${source.mode} quest`,
              },
              raid: {
                path: `/contract-board?tab=raids&mode=${source.mode}`,
                label: 'View Dungeon Raids',
                description: `${source.mode} raid`,
              },
              siege: {
                path: '/contract-board?tab=siege',
                label: 'View Siege',
                description: 'Siege',
              },
              exchange: {
                path: '/workshop?tab=exchange',
                label: 'View Sigil Exchange',
                description: 'Sigil Exchange',
              },
            }[source.kind]

            return (
              <section key={source.code} className={panelClass}>
                <h2 className="font-serif text-lg font-semibold">{source.title}</h2>

                <p className="text-sm text-stone-300">
                  <span className="capitalize">{sourceDetails.description}</span>
                  {' · '}
                  {source.kind === 'quest' ? 'Suggested adventurer level' : 'Requires adventurer level'}{' '}
                  {source.suggested_level}
                </p>

                {source.kind === 'exchange' && (
                  <p className="text-sm text-stone-300">5 Iron Crown Sigils per equipment</p>
                )}

                {requirements.length ? (
                  <p className="text-sm text-stone-300">{requirements.join(' · ')}</p>
                ) : (
                  <Link className={linkClass + ' text-sm'} to={sourceDetails.path}>
                    {sourceDetails.label}
                  </Link>
                )}

                <SourceItems items={source.items} />
              </section>
            )
          })}
          {data.recipes.length > 0 && (
            <section className={panelClass}>
              <h2 className="font-serif text-lg font-semibold">Craft Equipment</h2>
              {data.hall_level < data.workshop_hall_level ? (
                <p className="text-sm text-stone-300">Requires Guild Hall Level {data.workshop_hall_level}</p>
              ) : (
                <Link className={linkClass + ' text-sm'} to={'/workshop?level=' + level}>
                  View Level {level} Recipes
                </Link>
              )}
              <SourceItems items={data.recipes} />
            </section>
          )}
        </div>
      )}
    </>
  )
}

function SourceItems({ items }: { items: SourceItem[] }) {
  return (
    <ul className="panel-divided-list parchment-inset mt-3">
      {items.map((item) => (
        <li key={item.code} className="flex flex-wrap items-baseline justify-between gap-x-3 py-2 text-sm">
          <EquipmentTooltip item={item} inline />
          <span className="text-xs text-stone-300">
            {rarityLabel(item.rarity)} · Item Lv. {item.item_level} · Equip Lv. {item.minimum_level}
          </span>
        </li>
      ))}
    </ul>
  )
}

function InventoryEquipment({
  slot,
  rarity,
  classCode,
  location,
  onSalvageRequested,
}: {
  slot: string
  rarity: string
  classCode: ClassCode | 'all'
  location: 'stash' | 'equipped' | 'all'
  onSalvageRequested: (item: Item) => void
}) {
  const filtered = [slot, rarity, classCode, location].some((value) => value !== 'all')
  const loadPage = useCallback(
    (cursor?: string, signal?: AbortSignal) =>
      inventoryApi.inventory(
        cursor,
        location === 'all' ? undefined : location,
        undefined,
        {
          slot,
          rarity,
          class_code: classCode,
        },
        signal,
      ),
    [slot, rarity, classCode, location],
  )
  const loadInitialPage = useCallback((signal: AbortSignal) => loadPage(undefined, signal), [loadPage])

  const { data, error, retry } = useGuildRead(loadInitialPage)
  const [added, setAdded] = useState<Item[]>([])
  const [next, setNext] = useState<string | null>()
  const [loading, setLoading] = useState(false)
  const [pageError, setPageError] = useState('')
  const cursor = next === undefined ? data?.meta.next_cursor : next

  async function more() {
    if (!cursor) return
    setLoading(true)
    setPageError('')
    try {
      const page = await loadPage(cursor)
      setAdded((items) => [...items, ...page.data])
      setNext(page.meta.next_cursor)
    } catch (failure) {
      setPageError(messageFor(failure))
    } finally {
      setLoading(false)
    }
  }

  return (
    <>
      {!data ? (
        <ReadState error={error} retry={retry} />
      ) : data.data.length ? (
        <ul aria-label="Equipment inventory" className="grid gap-3 sm:grid-cols-2">
          {[...data.data, ...added].map((item) => {
            const bonuses = equipmentBonusLabels(item)
            return (
              <li key={item.id} className={panelClass + ' flex flex-col gap-1.5'}>
                <div className="parchment-inset space-y-1 px-2.5 py-1.5 text-sm">
                  <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                    <h2
                      className="equipment-name min-w-0 break-words font-semibold"
                      data-equipment-rarity={item.rarity}
                    >
                      {equipmentDisplayName(item.name)}
                    </h2>
                    <p className="text-xs capitalize text-stone-300">
                      {slots[item.slot]} · {item.equipment_type ?? 'Unknown type'}
                    </p>
                  </div>
                  <dl className="flex flex-wrap gap-x-3 gap-y-0.5 text-xs [&_dd]:inline [&_dt]:inline text-stone-400">
                    <div>
                      {rarityLabel(item.rarity)} · Item Level {item.item_level} · Requires Level {item.minimum_level} ·{' '}
                      {equipmentClassLabel(item.allowed_classes)}
                    </div>
                  </dl>
                  <p className="border-t border-[var(--panel-divider)] pt-1 font-semibold">
                    {bonuses.join(' · ') || 'No stat bonuses'}
                  </p>
                </div>
                <div className="mt-auto flex flex-wrap items-baseline justify-between gap-x-3 text-xs">
                  <p>
                    {item.equipped_adventurer_id && item.equipped_adventurer_name ? (
                      <>
                        Equipped by{' '}
                        <Link className={linkClass} to={'/roster/' + item.equipped_adventurer_id}>
                          {item.equipped_adventurer_name}
                        </Link>
                      </>
                    ) : item.equipped_adventurer_id ? (
                      'Equipped'
                    ) : (
                      'In stash'
                    )}
                  </p>
                  {!item.equipped_adventurer_id && (
                    <button type="button" className={linkClass} onClick={() => onSalvageRequested(item)}>
                      Salvage<span className="sr-only"> {equipmentDisplayName(item.name)}</span>
                    </button>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      ) : filtered ? (
        <p className="text-stone-300">No equipment matches these filters.</p>
      ) : (
        <p className="text-stone-300">
          No equipment yet. Earn loot on{' '}
          <Link className={linkClass} to="/contract-board">
            expeditions
          </Link>
          .
        </p>
      )}
      {pageError && (
        <p role="alert" className="text-red-300">
          {pageError}
        </p>
      )}
      {cursor && (
        <button className={buttonClass} disabled={loading} onClick={() => void more()}>
          Load More Equipment
        </button>
      )}
    </>
  )
}

function salvagePayoutLabel(payout: EquipmentSalvagePayout): string {
  return payout.materials.map(({ name, quantity }) => `${quantity.toLocaleString()} × ${name}`).join(', ')
}

function EquipmentSalvageModal({
  item,
  onClose,
  onConfirmed,
}: {
  item: Item
  onClose: () => void
  onConfirmed: (payout: EquipmentSalvagePayout) => void
}) {
  const dialog = useRef<HTMLDialogElement>(null)
  const load = useCallback((signal: AbortSignal) => inventoryApi.previewSalvage(item.id, signal), [item.id])
  const { data: payout, error: previewError, retry } = useGuildRead(load)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const confirmationId = useId()
  const requiresConfirmation = item.rarity === 'epic' || item.rarity === 'legendary'
  const confirmationWord = 'SALVAGE'
  const canConfirm = Boolean(payout) && !busy && (!requiresConfirmation || confirmation === confirmationWord)

  useEffect(() => {
    const modal = dialog.current
    if (modal && !modal.open) modal.showModal()
  }, [])

  async function confirm() {
    if (!canConfirm) return
    setBusy(true)
    setError('')
    try {
      const result = await inventoryApi.salvageEquipment(item.id, requiresConfirmation ? confirmation : undefined)
      dialog.current?.close()
      onConfirmed(result)
    } catch (failure) {
      setError(messageFor(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <GuildModal dialogRef={dialog} title="Salvage this equipment?" busy={busy} onClose={onClose}>
      <p className="mt-3 font-semibold" data-equipment-rarity={item.rarity}>
        {equipmentDisplayName(item.name)}
      </p>
      <p className="text-sm">
        {rarityLabel(item.rarity)} · Item level {item.item_level}
      </p>
      <div className="mt-3">
        {payout ? (
          <p className="font-semibold">You receive {salvagePayoutLabel(payout)}.</p>
        ) : (
          <ReadState error={previewError} retry={retry} />
        )}
      </div>
      <p className="mt-3 text-sm">This permanently removes the item and cannot be undone.</p>
      {requiresConfirmation && payout && (
        <div className="mt-3">
          <label className="block text-sm" htmlFor={confirmationId}>
            Type <strong>{confirmationWord}</strong> to confirm.
          </label>
          <input
            id={confirmationId}
            className={fieldClass + ' mt-1'}
            value={confirmation}
            disabled={busy}
            onChange={(event) => setConfirmation(event.target.value)}
            autoComplete="off"
            spellCheck={false}
          />
        </div>
      )}
      {error && (
        <p role="alert" className="mt-3 text-sm text-red-700">
          {error}
        </p>
      )}
      <div className="mt-4 flex flex-wrap justify-end gap-2">
        <button type="button" autoFocus className={buttonClass} disabled={busy} onClick={() => dialog.current?.close()}>
          Cancel
        </button>
        <button type="button" className={buttonClass} disabled={!canConfirm} onClick={() => void confirm()}>
          {busy ? 'Salvaging…' : 'Salvage Item'}
        </button>
      </div>
    </GuildModal>
  )
}
