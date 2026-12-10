import { serverNow, useServerClock } from '../../shared/hooks/serverClock'
import { formatGold } from '../../shared/utils/goldFormat'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import type { Guild } from '../guild/guildTypes'
import { workshopApi, type WorkshopBoard, type WorkshopJob, type WorkshopRequest } from './workshopApi'
import { equipmentBonusLabels, equipmentClassLabel, equipmentDisplayName } from '../equipment/EquipmentTooltip'
import type { ClassCode } from '../combat/combatProfile'
import { buttonClass, fieldClass, GuildModal, linkClass, panelClass, ReadState } from '../../shared/components/guildUi'
import { ClassFilter } from '../combat/ClassFilter'
import { formatCountdown } from '../../shared/utils/formatLabels'
import { GuildPage } from '../../shared/layouts/GuildPage'
import { messageFor } from '../../shared/api/api'
import { rarities, rarityLabel, slots } from '../equipment/equipmentLabels'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { SigilExchange } from './SigilExchange'
import { Tooltip } from '../../shared/components/Tooltip'

const jobNames = { process: 'Processing', forge: 'Crafting' }
type Recipe = WorkshopBoard['recipes'][number]
type Material = WorkshopBoard['processing'][number]

function workshopParams(params: URLSearchParams, changes: Record<string, string | number | null>) {
  const next = new URLSearchParams(params)
  for (const [key, value] of Object.entries(changes)) {
    if (value === null) next.delete(key)
    else next.set(key, String(value))
  }
  return next
}

function workshopPath(params: URLSearchParams, changes: Record<string, string | number | null>) {
  const next = workshopParams(params, changes)
  return '/workshop' + (next.size ? '?' + next.toString() : '')
}

export function WorkshopScreen({ guild, onGuildChanged }: { guild: Guild; onGuildChanged: () => void }) {
  const [params, setParams] = useSearchParams()
  const processing = params.get('tab') === 'process'
  const exchangeUnlocked = guild.hall.level >= guild.hall.max_level
  const exchanging = exchangeUnlocked && params.get('tab') === 'exchange'
  const readyOnly = params.get('recipes') === 'ready'
  const requested = Number(params.get('level'))
  // The server clamps levels above the guild's forge cap.
  const level = Number.isInteger(requested) && requested >= 1 ? requested : undefined
  const recipeCode = params.get('recipe')
  const [busy, setBusy] = useState(false)
  const [errorText, setErrorText] = useState('')
  const [source, setSource] = useState<{ code: string; name: string }>()
  const sourceDialog = useRef<HTMLDialogElement>(null)
  const researchDue = guild.hall.research_in_progress?.due_at
  const load = useCallback(
    (signal: AbortSignal) => workshopApi.board(level, readyOnly && !processing, signal),
    [guild.hall.level, level, processing, readyOnly, researchDue],
  )
  const { data, error, retry } = useGuildRead(load, { keepDataOnRetry: true })
  const deadline = Math.min(
    ...(data?.jobs ?? []).filter((job) => !job.completed_at).map((job) => Date.parse(job.due_at)),
  )

  useEffect(() => {
    if (!Number.isFinite(deadline)) return
    const timer = window.setTimeout(retry, Math.max(1500, deadline - serverNow() + 250))
    return () => window.clearTimeout(timer)
  }, [deadline, retry, data])

  useEffect(() => {
    if (!researchDue) return
    const timer = window.setTimeout(retry, Math.max(0, Date.parse(researchDue) - serverNow() + 250))
    return () => window.clearTimeout(timer)
  }, [researchDue, retry])

  async function start(input: WorkshopRequest) {
    setBusy(true)
    setErrorText('')
    try {
      const storageKey = 'workshop:' + guild.id + ':' + JSON.stringify(input)
      const key = sessionStorage.getItem(storageKey) ?? crypto.randomUUID()
      sessionStorage.setItem(storageKey, key)
      await workshopApi.start(input, key)
      sessionStorage.removeItem(storageKey)
      retry()
      onGuildChanged()
    } catch (failure) {
      setErrorText(messageFor(failure))
      retry()
    } finally {
      setBusy(false)
    }
  }

  const active = data?.jobs.find((job) => job.status === 'active')
  const waiting = data?.jobs.filter((job) => job.status === 'queued') ?? []
  const latest = data?.jobs.find((job) => job.status === 'completed')

  function stationBlock(kind: WorkshopRequest['kind']) {
    if (busy) return 'Updating the workshop.'
    if (!active || !data) return ''
    if (active.kind !== kind) return 'Finish the current queue before switching stations.'
    return waiting.length >= data.waiting_limit ? 'The workshop queue is full.' : ''
  }

  async function changeQueue(id: string, action: 'moveUp' | 'cancel') {
    setBusy(true)
    setErrorText('')
    try {
      await workshopApi[action](id)
      onGuildChanged()
    } catch (failure) {
      setErrorText(messageFor(failure))
    } finally {
      retry()
      setBusy(false)
    }
  }
  const craftPath = workshopPath(params, { tab: null, material: null, quantity: null })
  const processPath = workshopPath(params, { tab: 'process', material: null, quantity: null })
  const exchangePath = workshopPath(params, { tab: 'exchange', material: null, quantity: null })

  function updateSelection(changes: Record<string, string | number | null>) {
    setParams(workshopParams(params, changes), { replace: true })
  }

  function showSources(code: string, name: string) {
    setSource({ code, name })
    sourceDialog.current?.showModal()
  }

  return (
    <GuildPage title="Workshop" art="workshop">
      <nav className="page-tabs" aria-label="Workshop stations">
        <Link to={craftPath} aria-current={!processing && !exchanging ? 'page' : undefined}>
          Craft Equipment
        </Link>
        <Link to={processPath} aria-current={processing ? 'page' : undefined}>
          Process Materials
        </Link>
        {exchangeUnlocked ? (
          <Link to={exchangePath} aria-current={exchanging ? 'page' : undefined}>
            Exchange Sigils
          </Link>
        ) : (
          <Tooltip locked description={`Unlocks at Guild Hall level ${guild.hall.max_level}.`}>
            Exchange Sigils
          </Tooltip>
        )}
      </nav>
      {!exchanging && errorText && (
        <p role="alert" className="text-red-300">
          {errorText}
        </p>
      )}
      {exchanging ? (
        <SigilExchange
          guildId={guild.id}
          onExchanged={() => {
            retry()
            onGuildChanged()
          }}
        />
      ) : !data ? (
        <ReadState error={error} retry={retry} />
      ) : (
        <>
          {error && <ReadState error={error} retry={retry} />}
          {processing ? (
            <ProcessMaterials
              board={data}
              blocked={stationBlock('process')}
              queueing={!!active}
              onStart={start}
              onSources={showSources}
              materialCode={params.get('material')}
              requestedQuantity={Number(params.get('quantity'))}
              onSelect={(material, quantity) => updateSelection({ material, quantity })}
              returnPath={recipeCode ? craftPath : undefined}
            />
          ) : (
            <>
              <Forge
                board={data}
                blocked={stationBlock('forge')}
                queueing={!!active}
                onStart={start}
                onSources={showSources}
                level={Math.min(level ?? data.cap, data.cap)}
                code={recipeCode}
                readyOnly={readyOnly}
                onReadyOnly={(value) => updateSelection({ recipes: value ? 'ready' : null, recipe: null })}
                onLevel={(value) => updateSelection({ level: value, recipe: null })}
                onRecipe={(recipe) => updateSelection({ recipe })}
                processLink={(material, quantity, recipe) =>
                  workshopPath(params, {
                    tab: 'process',
                    recipe: recipe.code,
                    level: recipe.item_level,
                    material,
                    quantity,
                  })
                }
              />
            </>
          )}
          <WorkshopQueue
            active={active}
            waiting={waiting}
            latest={latest}
            waitingLimit={data.waiting_limit}
            busy={busy}
            onChange={changeQueue}
          />
          {!processing && <CraftingMaterials board={data} />}
        </>
      )}
      <GuildModal
        dialogRef={sourceDialog}
        title={source ? 'Sources for ' + source.name : 'Material Sources'}
        busy={false}
        wide
        onClose={() => setSource(undefined)}
      >
        {source && (
          <MaterialSourceList key={source.code} code={source.code} onClose={() => sourceDialog.current?.close()} />
        )}
      </GuildModal>
    </GuildPage>
  )
}

function WorkshopQueue({
  active,
  waiting,
  latest,
  waitingLimit,
  busy,
  onChange,
}: {
  active?: WorkshopJob
  waiting: WorkshopJob[]
  latest?: WorkshopJob
  waitingLimit: number
  busy: boolean
  onChange: (id: string, action: 'moveUp' | 'cancel') => Promise<void>
}) {
  const now = useServerClock(Boolean(active))
  const startsAt = active?.starts_at ? Date.parse(active.starts_at) : NaN
  const dueAt = active ? Date.parse(active.due_at) : now
  const duration = dueAt - startsAt
  const remaining = Math.max(0, Math.ceil((dueAt - now) / 1000))

  return (
    <section className={panelClass + ' mt-6'} aria-label="Workshop queue">
      <div className="mb-2 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h2 className="panel-heading">Workshop Queue</h2>
        <span className="text-sm text-stone-300">
          {waiting.length} / {waitingLimit} waiting
        </span>
      </div>
      {active ? (
        <div className="parchment-inset space-y-3 px-3 py-3">
          <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <div className="min-w-0">
              <p className="text-xs text-stone-300">
                {active.kind === 'forge' ? 'Crafting equipment' : 'Processing materials'}
              </p>
              <p className="mt-1 text-sm font-semibold">
                {active.quantity} × {active.name}
              </p>
            </div>
            <span role="timer" aria-label="Workshop job time remaining" className="text-sm font-semibold tabular-nums">
              {remaining > 0 ? formatCountdown(remaining) + ' remaining' : 'Finishing…'}
            </span>
          </div>
          {duration > 0 && (
            <progress
              className="parchment-meter"
              aria-label="Workshop job progress"
              max={duration}
              value={Math.min(duration, Math.max(0, now - startsAt))}
            />
          )}
        </div>
      ) : (
        <p className="text-sm text-stone-300">
          {latest ? `Added to stash · ${latest.quantity} × ${latest.name}` : 'Ready for work'}
        </p>
      )}
      {waiting.length > 0 && (
        <ol className="panel-divided-list workshop-waiting-list parchment-inset mt-3">
          {waiting.map((job, index) => (
            <li key={job.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-2 text-sm">
              <div>
                <strong>
                  {jobNames[job.kind]} · {job.quantity} × {job.name}
                </strong>
                <p className="text-xs">
                  {job.starts_at && (
                    <>
                      Starts{' '}
                      {new Date(job.starts_at).toLocaleString([], {
                        month: 'short',
                        day: 'numeric',
                        hour: 'numeric',
                        minute: '2-digit',
                      })}{' '}
                      ·{' '}
                    </>
                  )}
                  Finishes{' '}
                  {new Date(job.due_at).toLocaleString([], {
                    month: 'short',
                    day: 'numeric',
                    hour: 'numeric',
                    minute: '2-digit',
                  })}
                </p>
              </div>
              <div className="flex items-center gap-3">
                {index > 0 && (
                  <button
                    type="button"
                    className={linkClass}
                    disabled={busy}
                    onClick={() => void onChange(job.id, 'moveUp')}
                  >
                    Move Up
                  </button>
                )}
                <button
                  type="button"
                  className={linkClass}
                  disabled={busy}
                  onClick={() => void onChange(job.id, 'cancel')}
                >
                  Cancel
                </button>
              </div>
            </li>
          ))}
        </ol>
      )}
    </section>
  )
}

type StationProps = {
  board: WorkshopBoard
  blocked: string
  queueing: boolean
  onStart: (request: WorkshopRequest) => Promise<void>
  onSources: (code: string, name: string) => void
}

function CraftingMaterials({ board }: { board: WorkshopBoard }) {
  const ingredients = new Map(
    board.recipes.flatMap((recipe) => recipe.inputs.map((input) => [input.code, input.name] as const)),
  )
  const rawMaterials = board.processing
    .filter((entry) => ingredients.has(entry.output))
    .map((entry) => [entry.material, entry.name] as const)
  const materials = [...new Map([...ingredients, ...rawMaterials])]
    .map(([code, name]) => ({ code, name, quantity: board.stock[code] ?? 0 }))
    .filter((material) => material.quantity > 0)
    .sort((first, second) => first.name.localeCompare(second.name))

  return (
    <section className={panelClass + ' mt-6'} aria-labelledby="available-materials-title">
      <h2 id="available-materials-title" className="panel-heading">
        Available Materials
      </h2>
      {materials.length ? (
        <ul className="panel-divided-list parchment-inset mt-3">
          {materials.map(({ code, name, quantity }) => (
            <li key={code} className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1 py-2">
              <span className="min-w-0 [overflow-wrap:anywhere]">{name}</span>
              <span className="shrink-0 text-sm text-stone-400 tabular-nums">×{quantity}</span>
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-3 text-stone-300">No materials in the stash for item level {board.level}.</p>
      )}
    </section>
  )
}

function ProcessMaterials({
  board,
  blocked,
  queueing,
  onStart,
  onSources,
  materialCode,
  requestedQuantity,
  onSelect,
  returnPath,
}: StationProps & {
  materialCode: string | null
  requestedQuantity: number
  onSelect: (material: string, quantity: number) => void
  returnPath?: string
}) {
  const owned = board.processing
    .filter((entry) => (board.stock[entry.material] ?? 0) > 0)
    .sort((left, right) => right.item_level - left.item_level)
  const selected = owned.find((entry) => entry.material === materialCode)
  const quantity = board.batch_sizes.includes(requestedQuantity) ? requestedQuantity : 1
  const input = selected ? (board.stock[selected.material] ?? 0) : 0
  const requiredInput = board.process_input_per_output * quantity
  const output = selected ? (board.stock[selected.output] ?? 0) : 0
  const reason =
    blocked ||
    (!selected
      ? 'Choose a raw material.'
      : input < requiredInput
        ? `Requires ${requiredInput - input} more ${selected.name}.`
        : '')

  return (
    <form
      className={panelClass + ' space-y-3'}
      onSubmit={(event) => {
        event.preventDefault()
        if (!reason && selected) void onStart({ kind: 'process', material: selected.material, quantity })
      }}
    >
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="panel-heading">Process Materials</h2>
        {returnPath && (
          <Link className={linkClass} to={returnPath}>
            Back to Recipe
          </Link>
        )}
      </div>
      <div className="grid gap-3 lg:grid-cols-2">
        {owned.length > 0 ? (
          <ul className="workbench-list parchment-inset" aria-label="Raw materials in stash">
            {owned.map((entry) => (
              <li key={entry.material}>
                <button
                  type="button"
                  className="workbench-option"
                  aria-pressed={entry.material === selected?.material}
                  onClick={() => onSelect(entry.material, 1)}
                >
                  <strong>{entry.name}</strong>
                  <span className="tabular-nums">×{board.stock[entry.material]}</span>
                  <span className="workbench-option-detail">
                    {entry.method} into {entry.output_name}
                  </span>
                </button>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-stone-300">No raw materials in the stash.</p>
        )}
        {selected && (
          <div className="parchment-inset space-y-2 px-3 py-2">
            <h3 className="font-serif font-semibold">{selected.output_name}</h3>
            <label className="flex items-center gap-2 text-sm">
              <span className="shrink-0">Batch Size</span>
              <select
                className={fieldClass}
                value={quantity}
                onChange={(event) => onSelect(selected.material, Number(event.target.value))}
              >
                {board.batch_sizes.map((size) => (
                  <option key={size} value={size}>
                    {size}
                  </option>
                ))}
              </select>
            </label>
            <dl className="stat-rows text-sm">
              <div className="flex flex-wrap justify-between gap-2 py-1">
                <dt>Input · {selected.name}</dt>
                <dd>
                  {input} in stash / {requiredInput} needed
                </dd>
              </div>
              <div className="flex flex-wrap justify-between gap-2 py-1">
                <dt>Output · {selected.output_name}</dt>
                <dd>
                  +{quantity} ({output} in stash)
                </dd>
              </div>
              <div className="flex justify-between gap-2 py-1">
                <dt>Total Time</dt>
                <dd>{formatCountdown(Math.round(quantity * selected.minutes * 60))}</dd>
              </div>
            </dl>
            {input < requiredInput && (
              <button
                type="button"
                className={linkClass + ' text-sm'}
                onClick={() => onSources(selected.material, selected.name)}
              >
                Find Material Sources
              </button>
            )}
          </div>
        )}
      </div>
      <div className="flex flex-wrap items-center justify-end gap-3">
        {reason && <p className="text-sm text-stone-300">{reason}</p>}
        <button className={buttonClass} disabled={!!reason}>
          {queueing ? 'Add to Queue' : 'Start Processing'}
        </button>
      </div>
    </form>
  )
}

function hasIngredients(board: WorkshopBoard, recipe: Recipe) {
  return recipe.inputs.every((input) => (board.stock[input.code] ?? 0) >= input.quantity)
}

function processingShortcut(
  board: WorkshopBoard,
  code: string,
  missing: number,
): { entry: Material; quantity: number } | undefined {
  const options = board.processing.flatMap((entry) => {
    if (entry.output !== code) return []
    const affordable = board.batch_sizes.filter(
      (size) => (board.stock[entry.material] ?? 0) >= board.process_input_per_output * size,
    )
    const quantity = affordable.find((size) => size >= missing) ?? affordable.at(-1)
    return quantity ? [{ entry, quantity }] : []
  })
  return options.sort(
    (first, second) =>
      Math.min(second.quantity, missing) - Math.min(first.quantity, missing) ||
      first.quantity * first.entry.minutes - second.quantity * second.entry.minutes,
  )[0]
}

function Forge({
  board,
  blocked,
  queueing,
  level,
  code,
  readyOnly,
  onReadyOnly,
  onLevel,
  onRecipe,
  onStart,
  onSources,
  processLink,
}: StationProps & {
  level: number
  code: string | null
  readyOnly: boolean
  onReadyOnly: (readyOnly: boolean) => void
  onLevel: (level: number) => void
  onRecipe: (code: string) => void
  processLink: (material: string, batch: number, recipe: Recipe) => string
}) {
  const [slot, setSlot] = useState('all')
  const [rarity, setRarity] = useState('all')
  const [eligibleClass, setEligibleClass] = useState<ClassCode | 'all'>('all')
  const loading = board.ready_only !== readyOnly || (!readyOnly && board.level !== level)
  const recipes = loading ? [] : board.recipes
  const ready = (recipe: Recipe) => board.gold >= recipe.gold && hasIngredients(board, recipe)
  const listed = recipes
    .filter(
      (recipe) =>
        (slot === 'all' || recipe.slot === slot) &&
        (rarity === 'all' || recipe.rarity === rarity) &&
        (eligibleClass === 'all' || recipe.allowed_classes.includes(eligibleClass)) &&
        (!readyOnly || ready(recipe)),
    )
    .sort(
      (first, second) =>
        Number(ready(second)) - Number(ready(first)) ||
        second.item_level - first.item_level ||
        rarities.indexOf(second.rarity) - rarities.indexOf(first.rarity),
    )
  const recipe = recipes.find((item) => item.code === code)
  const reason =
    blocked ||
    (loading
      ? 'Loading recipes…'
      : !recipe
        ? 'Choose a recipe.'
        : !hasIngredients(board, recipe)
          ? 'Gather the missing ingredients.'
          : board.gold < recipe.gold
            ? 'Your treasury is short on gold.'
            : '')

  return (
    <form
      className={panelClass + ' space-y-3'}
      onSubmit={(event) => {
        event.preventDefault()
        if (recipe && !reason) void onStart({ kind: 'forge', item_level: recipe.item_level, recipe: recipe.code })
      }}
    >
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="panel-heading">Craft Equipment</h2>
        <p className="text-sm tabular-nums text-stone-300">{formatGold(board.gold)} gold in treasury</p>
      </div>
      <div
        className="workshop-recipe-filters grid gap-3 sm:grid-cols-2 xl:grid-cols-5"
        role="group"
        aria-label="Recipe filters"
      >
        <label className="flex items-center gap-2 text-sm">
          <span className="shrink-0">Item Level</span>
          <select
            className={fieldClass}
            value={readyOnly ? 'all' : level}
            disabled={readyOnly}
            onChange={(event) => onLevel(Number(event.target.value))}
          >
            {readyOnly ? (
              <option value="all">All Unlocked Levels</option>
            ) : (
              Array.from({ length: board.cap }, (_, index) => board.cap - index).map((value) => (
                <option key={value}>{value}</option>
              ))
            )}
          </select>
        </label>
        <label className="flex items-center gap-2 text-sm">
          <span>Slot</span>
          <select className={fieldClass} value={slot} onChange={(event) => setSlot(event.target.value)}>
            <option value="all">All Slots</option>
            {Object.entries(slots).map(([value, name]) => (
              <option key={value} value={value}>
                {name}
              </option>
            ))}
          </select>
        </label>
        <ClassFilter value={eligibleClass} onChange={setEligibleClass} />
        <label className="flex items-center gap-2 text-sm">
          <span>Rarity</span>
          <select className={fieldClass} value={rarity} onChange={(event) => setRarity(event.target.value)}>
            <option value="all">All Rarities</option>
            {rarities.map((value) => (
              <option key={value} value={value}>
                {rarityLabel(value)}
              </option>
            ))}
          </select>
        </label>
        <label className="flex items-center gap-2 text-sm sm:col-span-2 xl:col-span-1">
          <span>Recipes</span>
          <select
            className={fieldClass}
            value={readyOnly ? 'ready' : 'all'}
            onChange={(event) => onReadyOnly(event.target.value === 'ready')}
          >
            <option value="all">All Unlocked</option>
            <option value="ready">Ready to Craft</option>
          </select>
        </label>
      </div>
      <div className="grid gap-3 lg:grid-cols-2">
        <section className="min-w-0">
          {loading ? (
            <p role="status">Loading recipes…</p>
          ) : listed.length > 0 ? (
            <ul className="workbench-list parchment-inset" aria-label="Equipment recipes">
              {listed.map((item) => (
                <li key={item.code}>
                  <button
                    type="button"
                    className="workbench-option"
                    aria-pressed={item.code === code}
                    onClick={() => onRecipe(item.code)}
                  >
                    <strong className="equipment-name" data-equipment-rarity={item.rarity}>
                      {equipmentDisplayName(item.name)}
                    </strong>
                    <span className="workbench-option-detail">
                      {readyOnly
                        ? `Item Level ${item.item_level} · ${rarityLabel(item.rarity)}`
                        : ready(item)
                          ? 'Ready to Craft'
                          : board.gold < item.gold
                            ? 'Gold needed'
                            : 'Materials needed'}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-sm text-stone-300">No recipes match these filters.</p>
          )}
        </section>
        {recipe ? (
          <section className="parchment-inset min-w-0 space-y-2 px-3 py-2">
            <h3 className="equipment-name break-words font-serif font-semibold" data-equipment-rarity={recipe.rarity}>
              {equipmentDisplayName(recipe.name)}
            </h3>
            <p className="text-sm text-stone-300">
              <span>{rarityLabel(recipe.rarity)}</span> · Item Level {recipe.item_level} · Requires Level{' '}
              {recipe.minimum_level}
            </p>
            <p className="text-sm">{equipmentClassLabel(recipe.allowed_classes)}</p>
            <p className="text-sm font-semibold">{equipmentBonusLabels(recipe).join(' · ') || 'No stat bonuses'}</p>
            <h4 className="border-t border-[var(--panel-divider)] pt-2 text-sm font-semibold">Ingredients</h4>
            <ul className="divide-y divide-[var(--panel-divider)]">
              {recipe.inputs.map((input) => {
                const stock = board.stock[input.code] ?? 0
                const shortcut =
                  stock < input.quantity ? processingShortcut(board, input.code, input.quantity - stock) : undefined
                return (
                  <li key={input.code} className="py-1 text-sm">
                    <div className="flex flex-wrap justify-between gap-x-2">
                      <span>{input.name}</span>
                      <span
                        className={
                          'tabular-nums ' + (stock < input.quantity ? 'font-semibold text-amber-200' : 'text-stone-300')
                        }
                      >
                        {stock} in stash / {input.quantity} needed
                      </span>
                    </div>
                    {stock < input.quantity &&
                      (shortcut ? (
                        <Link
                          className={linkClass + ' text-xs'}
                          to={processLink(shortcut.entry.material, shortcut.quantity, recipe)}
                        >
                          Process {shortcut.entry.name}
                        </Link>
                      ) : (
                        <button
                          type="button"
                          className={linkClass + ' text-xs'}
                          onClick={() => onSources(input.code, input.name)}
                        >
                          Find Material Sources
                        </button>
                      ))}
                  </li>
                )
              })}
            </ul>
            <p className="border-t border-[var(--panel-divider)] pt-2 text-sm">
              {formatGold(recipe.gold)} gold · {formatCountdown(Math.round(recipe.minutes * 60))}
            </p>
          </section>
        ) : (
          <p className="parchment-inset px-3 py-2 text-sm text-stone-300">
            Select a recipe to see its bonuses and ingredients.
          </p>
        )}
      </div>
      <div className="flex flex-wrap items-center justify-end gap-3">
        {reason && <p className="text-sm text-stone-300">{reason}</p>}
        <button className={buttonClass} disabled={!!reason}>
          {queueing ? 'Add to Queue' : 'Start Crafting'}
        </button>
      </div>
    </form>
  )
}

function MaterialSourceList({ code, onClose }: { code: string; onClose: () => void }) {
  const load = useCallback((signal: AbortSignal) => workshopApi.sources(code, signal), [code])
  const { data, error, retry } = useGuildRead(load)
  return (
    <div className="mt-3 space-y-3">
      <div className={panelClass}>
        {!data ? (
          <ReadState error={error} retry={retry} />
        ) : data.sources.length === 0 ? (
          <p className="text-sm">No quest or raid drops this material or its raw ingredients.</p>
        ) : (
          <ul className="workbench-list parchment-inset" aria-label="Material sources">
            {data.sources.map((source) => {
              const requirement =
                source.hall_level > data.hall_level
                  ? 'Guild Hall Level ' + source.hall_level
                  : source.needs_normal_clear
                    ? 'Clear Normal first'
                    : null
              const path = source.raid
                ? '/contract-board?tab=raids&mode=' + source.mode
                : `/contract-board?level=${source.level}&difficulty=${source.mode}`
              return (
                <li key={source.code} className="px-3 py-2">
                  {requirement ? (
                    <strong>{source.title}</strong>
                  ) : (
                    <Link className={linkClass + ' font-semibold'} to={path}>
                      {source.title}
                    </Link>
                  )}
                  <p className="text-sm capitalize text-stone-300">
                    {source.mode} · Level {source.level}
                    {requirement && ' · ' + requirement}
                  </p>
                  <p className="text-sm">{source.materials.join(', ')}</p>
                </li>
              )
            })}
          </ul>
        )}
      </div>
      <div className="flex justify-end">
        <button type="button" className={buttonClass} onClick={onClose}>
          Close
        </button>
      </div>
    </div>
  )
}
