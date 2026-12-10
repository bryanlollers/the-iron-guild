import { useRef, useState } from 'react'
import { messageFor } from '../../shared/api/api'
import { buttonClass, GuildModal, panelClass, ReadState } from '../../shared/components/guildUi'
import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { equipmentBonusLabels, equipmentClassLabel, equipmentDisplayName } from '../equipment/EquipmentTooltip'
import { rarityLabel, slots } from '../equipment/equipmentLabels'
import { workshopApi } from './workshopApi'

export function SigilExchange({ guildId, onExchanged }: { guildId: string; onExchanged: () => void }) {
  const { data, error, retry } = useGuildRead(workshopApi.sigilExchange)
  const [itemCode, setItemCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [exchangeError, setExchangeError] = useState('')
  const [received, setReceived] = useState('')
  const [retryPending, setRetryPending] = useState(false)
  const dialog = useRef<HTMLDialogElement>(null)
  const selected = data?.items.find((item) => item.code === itemCode)
  const cost = data ? `${data.cost.toLocaleString()} Iron Crown ${data.cost === 1 ? 'Sigil' : 'Sigils'}` : ''
  const storageKeyFor = (code: string) => 'sigil-exchange:' + guildId + ':' + code

  function chooseItem(code: string) {
    setItemCode(code)
    setExchangeError('')
    setRetryPending(code !== '' && sessionStorage.getItem(storageKeyFor(code)) !== null)
  }

  async function exchange() {
    if (!selected || busy) return

    setBusy(true)
    setExchangeError('')

    try {
      const storageKey = storageKeyFor(selected.code)
      const key = sessionStorage.getItem(storageKey) ?? crypto.randomUUID()
      sessionStorage.setItem(storageKey, key)
      setRetryPending(true)
      const { item } = await workshopApi.exchangeSigils(selected.code, key)
      sessionStorage.removeItem(storageKey)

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

  return (
    <section className={panelClass} aria-label="Iron Crown Sigil exchange">
      {received && (
        <p className="mb-3 font-semibold" role="status">
          {received} was added to your stash.
        </p>
      )}

      {!data ? (
        <ReadState error={error} retry={retry} />
      ) : (
        <>
          <div className="flex flex-wrap justify-between gap-2 text-sm">
            <p>
              <strong>{data.balance.toLocaleString()}</strong> Iron Crown {data.balance === 1 ? 'Sigil' : 'Sigils'} in
              stash
            </p>

            <p>
              Cost per item <strong>{cost}</strong>
            </p>
          </div>

          <fieldset className="mt-3 min-w-0">
            <legend className="mb-2 text-sm font-semibold">Select Equipment</legend>

            <div className="grid grid-cols-1 gap-2 sm:grid-cols-1 lg:grid-cols-2">
              {data.items.map((item) => (
                <button
                  key={item.code}
                  type="button"
                  className="workbench-option parchment-inset min-w-0 w-full"
                  aria-pressed={itemCode === item.code}
                  onClick={() => chooseItem(item.code)}
                >
                  <div className="col-span-full flex min-w-0 w-full flex-col gap-1 text-sm">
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
                        {rarityLabel(item.rarity)} · Item Level {item.item_level} · Requires Level {item.minimum_level}{' '}
                        · {equipmentClassLabel(item.allowed_classes)}
                      </div>
                    </dl>
                    <p className="border-t border-[var(--panel-divider)] pt-1 font-semibold">
                      {equipmentBonusLabels(item).join(' · ') || 'No stat bonuses'}
                    </p>
                  </div>
                </button>
              ))}
            </div>
          </fieldset>

          <div className="mt-4 flex flex-wrap items-center justify-end gap-3">
            {data.balance < data.cost && !retryPending && (
              <p className="text-sm">
                Requires {(data.cost - data.balance).toLocaleString()} more{' '}
                {data.cost - data.balance === 1 ? 'sigil' : 'sigils'}.
              </p>
            )}

            <button
              type="button"
              className={buttonClass}
              disabled={!selected || busy || (data.balance < data.cost && !retryPending)}
              onClick={() => dialog.current?.showModal()}
            >
              {retryPending ? 'Retry Exchange' : 'Exchange Sigils'}
            </button>
          </div>
        </>
      )}

      <GuildModal dialogRef={dialog} title="Exchange Iron Crown Sigils?" busy={busy}>
        {selected && (
          <p className="mt-3">
            Spend {cost} to receive <strong>{equipmentDisplayName(selected.name)}</strong>.
          </p>
        )}

        {exchangeError && (
          <p className="mt-3 text-sm text-red-700" role="alert">
            {exchangeError}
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

          <button type="button" className={buttonClass} disabled={!selected || busy} onClick={() => void exchange()}>
            {busy ? 'Exchanging…' : 'Confirm Exchange'}
          </button>
        </div>
      </GuildModal>
    </section>
  )
}
