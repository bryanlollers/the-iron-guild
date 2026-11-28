import { useRef, useState } from 'react'
import { messageFor } from '../../shared/api/api'
import { buttonClass, fieldClass, GuildModal, panelClass, ReadState } from '../../shared/components/guildUi'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { equipmentBonusLabels, equipmentClassLabel, equipmentDisplayName } from '../inventory/EquipmentTooltip'
import { rarityLabel } from '../inventory/equipmentLabels'
import { workshopApi } from './workshopApi'

export function SigilExchange({ onExchanged }: { onExchanged: () => void }) {
  const { data, error, retry } = useGuildRead(workshopApi.sigilExchange)
  const [itemCode, setItemCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [exchangeError, setExchangeError] = useState('')
  const [received, setReceived] = useState('')
  const dialog = useRef<HTMLDialogElement>(null)
  const idempotencyKey = useRef<string | null>(null)
  const selected = data?.items.find((item) => item.code === itemCode)
  const cost = data ? `${data.cost.toLocaleString()} Iron Crown ${data.cost === 1 ? 'Sigil' : 'Sigils'}` : ''

  function chooseItem(code: string) {
    setItemCode(code)
    setExchangeError('')
    idempotencyKey.current = null
  }

  async function exchange() {
    if (!selected || busy || !idempotencyKey.current) return
    setBusy(true)
    setExchangeError('')
    try {
      const { item } = await workshopApi.exchangeSigils(selected.code, idempotencyKey.current)
      setReceived(equipmentDisplayName(item.name))
      chooseItem('')
      dialog.current?.close()
      retry()
      onExchanged()
    } catch (failure) {
      setExchangeError(messageFor(failure))
    } finally {
      setBusy(false)
    }
  }

  return <section className={panelClass} aria-label="Iron Crown Sigil exchange">
    {received && <p className="mb-3 font-semibold" role="status">{received} was added to your stash.</p>}
    {!data ? <ReadState error={error} retry={retry} /> : <>
      <div className="flex flex-wrap justify-between gap-2 text-sm">
        <p><strong>{data.balance.toLocaleString()}</strong> Iron Crown {data.balance === 1 ? 'Sigil' : 'Sigils'} in stash</p>
        <p>Cost per item <strong>{cost}</strong></p>
      </div>
      <label className="mt-4 grid gap-2">
        <span className="text-sm font-semibold">Battle-Tested Equipment</span>
        <select className={fieldClass} value={itemCode} onChange={(event) => chooseItem(event.target.value)}>
          <option value="">Choose a piece</option>
          {data.items.map((item) => <option key={item.code} value={item.code}>{equipmentDisplayName(item.name)}</option>)}
        </select>
      </label>
      {selected && <div className="parchment-inset mt-3 space-y-1 px-3 py-2 text-sm">
        <h2 className="equipment-name break-words font-semibold" data-equipment-rarity={selected.rarity}>{equipmentDisplayName(selected.name)}</h2>
        <p>{rarityLabel(selected.rarity)} · Item Level {selected.item_level} · Requires Level {selected.minimum_level}</p>
        <p>{equipmentClassLabel(selected.allowed_classes)}</p>
        <p>{equipmentBonusLabels(selected).join(' · ') || 'No stat bonuses'}</p>
      </div>}
      <div className="mt-4 flex flex-wrap items-center justify-end gap-3">
        {data.balance < data.cost && <p className="text-sm">Requires {(data.cost - data.balance).toLocaleString()} more {(data.cost - data.balance) === 1 ? 'sigil' : 'sigils'}.</p>}
        <button type="button" className={buttonClass} disabled={!selected || busy || data.balance < data.cost} onClick={() => {
          idempotencyKey.current ??= crypto.randomUUID()
          dialog.current?.showModal()
        }}>Exchange Sigils</button>
      </div>
    </>}
    <GuildModal dialogRef={dialog} title="Exchange Iron Crown Sigils?" busy={busy}>
      {selected && <p className="mt-3">Spend {cost} to receive <strong>{equipmentDisplayName(selected.name)}</strong>.</p>}
      {exchangeError && <p className="mt-3 text-sm text-red-700" role="alert">{exchangeError}</p>}
      <div className="mt-4 flex flex-wrap justify-end gap-2">
        <button type="button" autoFocus className={buttonClass} disabled={busy} onClick={() => dialog.current?.close()}>Cancel</button>
        <button type="button" className={buttonClass} disabled={!selected || busy} onClick={() => void exchange()}>{busy ? 'Exchanging…' : 'Confirm Exchange'}</button>
      </div>
    </GuildModal>
  </section>
}
