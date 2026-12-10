import { useCallback } from 'react'
import { Link } from 'react-router-dom'
import { equipmentBonusLabels, equipmentClassLabel, equipmentDisplayName } from '../equipment/EquipmentTooltip'
import { inventoryApi, type Item } from './inventoryApi'
import { rarityLabel, slots } from '../equipment/equipmentLabels'
import type { ClassCode } from '../combat/combatProfile'
import { buttonClass, linkClass, panelClass, ReadState } from '../../shared/components/guildUi'
import { useGuildPagination } from '../../shared/hooks/useGuildPagination'

export function InventoryEquipment({
  slot,
  rarity,
  classCode,
  location,
  revision,
  onSalvageRequested,
}: {
  slot: string
  rarity: string
  classCode: ClassCode | 'all'
  location: 'stash' | 'equipped' | 'all'
  revision: number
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
  const { data, error, loading, loadingMore, hasMore, loadMore, retry } = useGuildPagination(loadPage, String(revision))

  return (
    <>
      {!data ? (
        <ReadState error={error} retry={retry} />
      ) : data.length ? (
        <ul aria-label="Equipment inventory" className="grid gap-3 sm:grid-cols-2">
          {data.map((item) => {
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
                    <button
                      type="button"
                      className={linkClass}
                      disabled={loading}
                      onClick={() => onSalvageRequested(item)}
                    >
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
      {data && error && <ReadState error={error} retry={retry} />}
      {hasMore && (
        <button className={buttonClass} disabled={loading || loadingMore || Boolean(error)} onClick={loadMore}>
          {loadingMore ? 'Loading…' : loading ? 'Refreshing…' : 'Load More Equipment'}
        </button>
      )}
    </>
  )
}
