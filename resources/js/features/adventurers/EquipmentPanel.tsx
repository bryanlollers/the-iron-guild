import { useCallback, useEffect, useRef, useState } from 'react'
import { combatLabels, formatCombatValue } from '../combat/combatLabels'
import { equipmentBonusLabels, equipmentDisplayName } from '../equipment/EquipmentTooltip'
import { Link } from 'react-router-dom'
import { ApiError, messageFor } from '../../shared/api/api'
import type { Adventurer } from './adventurerApi'
import type { DerivedStat } from '../combat/combatProfile'
import { inventoryApi, type EquipmentComparison, type EquipmentOptionPage, type Item } from '../inventory/inventoryApi'
import { buttonClass, GuildModal, linkClass, panelClass, ReadState } from '../../shared/components/guildUi'
import type { EquipmentSlot } from '../equipment/equipmentTypes'
import { rarityLabel, slots, formatPowerDelta } from '../equipment/equipmentLabels'

export function EquipmentPanel({ adventurer, onChanged }: { adventurer: Adventurer; onChanged: () => void }) {
  const [activeSlot, setActiveSlot] = useState<EquipmentSlot>()
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)
  const dialog = useRef<HTMLDialogElement>(null)

  useEffect(() => {
    if (activeSlot && !dialog.current?.open) dialog.current?.showModal()
  }, [activeSlot])

  async function change(slot: EquipmentSlot, itemId?: string) {
    setBusy(true)
    setFailure('')
    try {
      await inventoryApi.changeEquipment(adventurer.id, slot, itemId)
      dialog.current?.close()
      onChanged()
    } catch (error) {
      setFailure(messageFor(error))
      if (error instanceof ApiError && error.status === 409) onChanged()
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className={panelClass}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="panel-heading">Equipment</h2>
        <Link className={buttonClass} to="/inventory">
          View Inventory
        </Link>
      </div>
      {adventurer.busy && <p className="mt-2 text-stone-300">Equipment is locked during expeditions.</p>}
      <ul className="mt-4 grid gap-3 lg:grid-cols-3">
        {(Object.keys(slots) as EquipmentSlot[]).map((slot) => {
          const equipped = adventurer.equipment.find((item) => item.slot === slot)
          return (
            <li key={slot} className="parchment-inset flex min-w-0 flex-col">
              <h3 className="parchment-inset-title px-3 py-2">{slots[slot]}</h3>
              <div className="flex grow flex-col px-3 py-2">
                <LoadoutItem item={equipped} />
                {!adventurer.busy && (
                  <div
                    className={'mt-auto flex items-center gap-2 pt-3 ' + (equipped ? 'justify-between' : 'justify-end')}
                  >
                    {equipped && (
                      <button
                        type="button"
                        className={linkClass + ' text-sm disabled:opacity-50'}
                        disabled={busy}
                        onClick={() => void change(slot)}
                      >
                        Unequip
                      </button>
                    )}
                    <button
                      type="button"
                      className={linkClass + ' text-sm disabled:opacity-50'}
                      disabled={busy}
                      onClick={() => {
                        setFailure('')
                        setActiveSlot(slot)
                      }}
                    >
                      {equipped ? 'Replace' : 'Equip'}
                    </button>
                  </div>
                )}
              </div>
            </li>
          )
        })}
      </ul>
      {!activeSlot && failure && (
        <p role="alert" className="mt-3 text-red-300">
          {failure}
        </p>
      )}
      <GuildModal
        dialogRef={dialog}
        title={activeSlot ? 'Compare ' + slots[activeSlot] : 'Compare Equipment'}
        busy={busy}
        wide
        onClose={() => setActiveSlot(undefined)}
      >
        {activeSlot && (
          <CompareEquipment
            key={activeSlot}
            slot={activeSlot}
            adventurer={adventurer}
            busy={busy}
            failure={failure}
            onCancel={() => dialog.current?.close()}
            onChoose={(itemId) => void change(activeSlot, itemId)}
          />
        )}
      </GuildModal>
    </section>
  )
}

function LoadoutItem({ item }: { item?: Item }) {
  if (!item) return <p className="text-sm text-stone-300">Empty slot</p>

  return (
    <div className="space-y-1 text-sm">
      <p className="equipment-name break-words font-semibold" data-equipment-rarity={item.rarity}>
        {equipmentDisplayName(item.name)}
      </p>
      <p className="text-xs text-stone-300">
        <span>{rarityLabel(item.rarity)}</span> · Item Level {item.item_level}
      </p>
      <p className="text-xs">{equipmentBonusLabels(item).join(' · ') || 'No stat bonuses'}</p>
    </div>
  )
}

function CompareEquipment({
  slot,
  adventurer,
  busy,
  failure,
  onCancel,
  onChoose,
}: {
  slot: EquipmentSlot
  adventurer: Adventurer
  busy: boolean
  failure: string
  onCancel: () => void
  onChoose: (id: string) => void
}) {
  const [selectedId, setSelectedId] = useState('')
  const [stash, setStash] = useState<EquipmentOptionPage>()
  const [stashError, setStashError] = useState('')
  const [moreError, setMoreError] = useState('')
  const [loadingMore, setLoadingMore] = useState(false)
  const moreRequest = useRef<AbortController>(null)
  const [attempt, setAttempt] = useState(0)
  const [preview, setPreview] = useState<{ id: string; result?: EquipmentComparison; error?: string }>()
  const current = adventurer.equipment.find((item) => item.slot === slot)
  const selected = stash?.items.find((item) => item.id === selectedId)
  const eligible = selected && adventurer.level >= selected.minimum_level
  const comparison = eligible && preview?.id === selectedId ? preview : undefined

  const loadPage = useCallback(
    (page: number, signal: AbortSignal) => inventoryApi.equipmentOptions(adventurer.id, slot, page, signal),
    [adventurer.id, slot],
  )

  useEffect(() => {
    const controller = new AbortController()
    loadPage(1, controller.signal).then(
      (page) => {
        if (!controller.signal.aborted) setStash(page)
      },
      (error) => {
        if (!controller.signal.aborted) setStashError(messageFor(error))
      },
    )
    return () => {
      controller.abort()
      moreRequest.current?.abort()
    }
  }, [loadPage, attempt])

  useEffect(() => {
    if (!eligible) return
    const controller = new AbortController()
    inventoryApi.compareEquipment(adventurer.id, slot, selectedId, controller.signal).then(
      (result) => {
        if (!controller.signal.aborted) setPreview({ id: selectedId, result })
      },
      (error) => {
        if (!controller.signal.aborted) setPreview({ id: selectedId, error: messageFor(error) })
      },
    )
    return () => controller.abort()
  }, [adventurer.id, slot, selectedId, eligible])

  async function loadMore() {
    if (!stash?.next_page || loadingMore) return
    const controller = new AbortController()
    moreRequest.current = controller
    setLoadingMore(true)
    setMoreError('')
    try {
      const page = await loadPage(stash.next_page, controller.signal)
      if (controller.signal.aborted) return
      const ids = new Set(stash.items.map((item) => item.id))
      setStash({ ...page, items: [...stash.items, ...page.items.filter((item) => !ids.has(item.id))] })
    } catch (error) {
      if (!controller.signal.aborted) setMoreError(messageFor(error))
    } finally {
      if (!controller.signal.aborted) setLoadingMore(false)
    }
  }

  return (
    <div className="mt-3 space-y-3">
      <div className={panelClass + ' space-y-3'}>
        <h3 className="font-semibold">Compatible Stash Items</h3>
        {!stash ? (
          <ReadState
            error={stashError}
            retry={() => {
              setStashError('')
              setAttempt((value) => value + 1)
            }}
          />
        ) : !stash.items.length ? (
          <p className="text-sm text-stone-300">There are no compatible items in your stash for this slot.</p>
        ) : (
          <ul
            className="parchment-inset max-h-48 overflow-y-auto divide-y divide-[var(--panel-divider)]"
            aria-label="Compatible stash items"
          >
            {stash.items.map((item) => (
              <li key={item.id}>
                <button
                  type="button"
                  aria-pressed={item.id === selectedId}
                  disabled={busy}
                  className="flex w-full flex-wrap items-baseline justify-between gap-x-2 px-3 py-2 text-left text-sm hover:bg-amber-950 aria-pressed:bg-amber-950"
                  onClick={() => {
                    if (selectedId !== item.id) {
                      setPreview(undefined)
                      setSelectedId(item.id)
                    }
                  }}
                >
                  <span className="equipment-name break-words font-semibold" data-equipment-rarity={item.rarity}>
                    {equipmentDisplayName(item.name)}
                    {item.quantity > 1 && <span className="ml-1 text-xs text-stone-300">×{item.quantity}</span>}
                  </span>
                  <span className="text-xs tabular-nums text-stone-300">
                    Item Level {item.item_level}
                    {item.combat_power_preview
                      ? ' · ' + formatPowerDelta(item.combat_power_preview.delta) + ' CP'
                      : ' · Requires Level ' + item.minimum_level}
                  </span>
                </button>
              </li>
            ))}
          </ul>
        )}
        {stash?.next_page && (
          <button type="button" className={buttonClass} disabled={busy || loadingMore} onClick={() => void loadMore()}>
            {loadingMore ? 'Loading…' : 'Load More'}
          </button>
        )}
        {moreError && (
          <p role="alert" className="text-sm text-red-300">
            {moreError}
          </p>
        )}
        <div className="grid gap-2 sm:grid-cols-2">
          <section className="parchment-inset px-3 py-2">
            <h3 className="mb-1 text-xs font-semibold">Current</h3>
            <LoadoutItem item={current} />
          </section>
          <section className="parchment-inset px-3 py-2">
            <h3 className="mb-1 text-xs font-semibold">Selected</h3>
            {selected ? (
              <LoadoutItem item={selected} />
            ) : (
              <p className="text-sm text-stone-300">Choose an item to compare.</p>
            )}
          </section>
        </div>
        {selected && !eligible && (
          <p className="text-sm font-semibold">Requires Adventurer Level {selected.minimum_level}.</p>
        )}
        {eligible && !comparison && (
          <p role="status" className="text-sm">
            Calculating combat stats…
          </p>
        )}
        {comparison?.error && (
          <p role="alert" className="text-sm text-red-300">
            {comparison.error}
          </p>
        )}
        {comparison?.result && <CombatComparison comparison={comparison.result} />}
        {failure && (
          <p role="alert" className="text-sm text-red-300">
            {failure}
          </p>
        )}
      </div>
      <div className="flex flex-wrap justify-end gap-2">
        <button type="button" className={buttonClass} disabled={busy} onClick={onCancel}>
          Cancel
        </button>
        <button
          type="button"
          className={buttonClass}
          disabled={busy || adventurer.busy || !eligible || !comparison?.result}
          onClick={() => onChoose(selectedId)}
        >
          {busy ? 'Saving…' : current ? 'Confirm Replace' : 'Confirm Equip'}
        </button>
      </div>
    </div>
  )
}

function CombatComparison({ comparison }: { comparison: EquipmentComparison }) {
  const changes = Object.entries(comparison.stat_changes) as [DerivedStat, { before: number; after: number }][]
  return (
    <section className="parchment-inset px-3 py-2 text-sm">
      <h3 className="font-semibold">
        Projected Combat Power {comparison.combat_power.toLocaleString()} ({formatPowerDelta(comparison.delta)})
      </h3>
      {changes.length > 0 ? (
        <dl className="stat-rows mt-1">
          {changes.map(([stat, change]) => {
            const format = (value: number) => formatCombatValue(stat, value)
            const delta = change.after - change.before
            return (
              <div key={stat} className="flex flex-wrap justify-between gap-x-2 py-1">
                <dt>{combatLabels[stat]}</dt>
                <dd className="tabular-nums">
                  {format(change.before)} → {format(change.after)}
                  <span
                    className={delta < 0 ? ' ml-1 font-semibold text-red-300' : ' ml-1 font-semibold text-amber-100'}
                  >
                    ({delta > 0 && '+'}
                    {formatCombatValue(stat, delta)})
                  </span>
                </dd>
              </div>
            )
          })}
        </dl>
      ) : (
        <p className="mt-1">No combat stat changes.</p>
      )}
    </section>
  )
}
