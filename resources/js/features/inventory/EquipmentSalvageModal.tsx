import { useCallback, useEffect, useId, useRef, useState } from 'react'
import { equipmentDisplayName } from '../equipment/EquipmentTooltip'
import { inventoryApi, type EquipmentSalvagePayout, type Item } from './inventoryApi'
import { rarityLabel } from '../equipment/equipmentLabels'
import { salvagePayoutLabel } from './equipmentLabels'
import { messageFor } from '../../shared/api/api'
import { buttonClass, fieldClass, GuildModal, ReadState } from '../../shared/components/guildUi'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

export function EquipmentSalvageModal({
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
