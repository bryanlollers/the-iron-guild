import { useId, type ReactNode, type Ref } from 'react'

export const fieldClass = 'ui-field'

export const buttonClass = 'ui-button'

export const linkClass = 'ui-link'

export const panelClass = 'ui-panel'

export function GuildModal({
  dialogRef,
  title,
  busy,
  children,
  wide = false,
  onClose,
}: {
  dialogRef: Ref<HTMLDialogElement>
  title: string
  busy: boolean
  children: ReactNode
  wide?: boolean
  onClose?: () => void
}) {
  const titleId = useId()
  return (
    <dialog
      ref={dialogRef}
      aria-labelledby={titleId}
      className={
        panelClass + ' ui-modal m-auto w-[calc(100%-2rem)] backdrop:bg-black/65 ' + (wide ? 'max-w-3xl' : 'max-w-md')
      }
      onClose={onClose}
      onCancel={(event) => {
        if (busy) event.preventDefault()
      }}
    >
      <div className="ui-modal-body">
        <h2 id={titleId} className="text-xl font-semibold">
          {title}
        </h2>
        {children}
      </div>
    </dialog>
  )
}

export function ReadState({ error, retry }: { error: string; retry: () => void }) {
  return error ? (
    <div>
      <p role="alert" className="text-red-300">
        {error}
      </p>
      <button className={linkClass + ' mt-2'} onClick={retry}>
        Try Again
      </button>
    </div>
  ) : (
    <p role="status">Loading…</p>
  )
}
