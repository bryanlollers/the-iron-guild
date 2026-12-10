import { useRef, useState } from 'react'
import { messageFor } from '../../shared/api/api'
import { inventoryApi, type EquipmentSalvagePayout, type Item } from './inventoryApi'
import type { ClassCode } from '../combat/combatProfile'
import type { ToastMessage } from '../notifications/GuildNotifications'
import { buttonClass, fieldClass, GuildModal, panelClass, ReadState } from '../../shared/components/guildUi'
import { ClassFilter } from '../combat/ClassFilter'
import { rarities, rarityLabel, slots } from '../equipment/equipmentLabels'
import { salvagePayoutLabel } from './equipmentLabels'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { AutoEquipControls } from './AutoEquipControls'
import { InventoryEquipment } from './InventoryEquipment'
import { EquipmentSalvageModal } from './EquipmentSalvageModal'

export function InventoryContents({ showToast }: { showToast: (message: ToastMessage) => void }) {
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
            {rarities.map((value) => (
              <option key={value} value={value}>
                {rarityLabel(value)}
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
        key={[slot, rarity, classCode, location].join(':')}
        revision={revision}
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
