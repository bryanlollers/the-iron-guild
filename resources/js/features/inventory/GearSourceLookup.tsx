import { useCallback, useState } from 'react'
import { Link } from 'react-router-dom'
import { EquipmentTooltip } from '../equipment/EquipmentTooltip'
import { inventoryApi, type SourceItem } from './inventoryApi'
import { rarities, rarityLabel, slots } from '../equipment/equipmentLabels'
import type { ClassCode } from '../combat/combatProfile'
import { ClassFilter } from '../combat/ClassFilter'
import { fieldClass, linkClass, panelClass, ReadState } from '../../shared/components/guildUi'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

export function GearSourceLookup() {
  const [level, setLevel] = useState(1)
  const [slot, setSlot] = useState('all')
  const [classCode, setClassCode] = useState<ClassCode | 'all'>('all')
  const [rarity, setRarity] = useState('all')

  const load = useCallback(
    (signal: AbortSignal) =>
      inventoryApi.gearSources(
        level,
        {
          slot,
          class_code: classCode,
          rarity,
        },
        signal,
      ),
    [level, slot, classCode, rarity],
  )

  const { data, error, loading, retry } = useGuildRead(load)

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
            {rarities.map((value) => (
              <option key={value} value={value}>
                {rarityLabel(value)}
              </option>
            ))}
          </select>
        </label>
      </div>
      {loading || !data ? (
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
                  <p className="text-sm text-stone-300">
                    {source.exchange_cost.toLocaleString()} Iron Crown {source.exchange_cost === 1 ? 'Sigil' : 'Sigils'}{' '}
                    per equipment
                  </p>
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
