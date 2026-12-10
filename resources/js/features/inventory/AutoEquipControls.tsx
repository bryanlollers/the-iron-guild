import { useRef, useState } from 'react'
import { equipmentDisplayName } from '../equipment/EquipmentTooltip'
import { inventoryApi, type AutoEquipPlan } from './inventoryApi'
import { formatPowerDelta, slots } from '../equipment/equipmentLabels'
import { messageFor } from '../../shared/api/api'
import { buttonClass, GuildModal, ReadState } from '../../shared/components/guildUi'

export function AutoEquipControls({ onEquipped }: { onEquipped: (count: number) => void }) {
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
