import { useEffect, useId, useRef, useState, type ReactNode } from 'react'
import { createPortal } from 'react-dom'

export const tooltipPanelClass =
  'border border-stone-700 bg-stone-950 px-3 py-2 text-left text-xs font-normal text-stone-300 shadow-lg'

function tooltipPosition(button: HTMLButtonElement) {
  const rect = button.getBoundingClientRect()
  const viewport = document.documentElement
  const width = Math.min(224, viewport.clientWidth - 24)
  const left = Math.max(12, Math.min(rect.left, viewport.clientWidth - width - 12))
  return viewport.clientHeight - rect.bottom >= 112 || rect.top < 112
    ? { left, top: rect.bottom }
    : { left, bottom: viewport.clientHeight - rect.top }
}

export function Tooltip({
  children,
  description,
  className,
  locked = false,
}: {
  children: ReactNode
  description: string
  className?: string
  locked?: boolean
}) {
  const id = useId()
  const trigger = useRef<HTMLButtonElement>(null)
  const panel = useRef<HTMLSpanElement>(null)
  const [portalHost, setPortalHost] = useState<HTMLElement>()
  const [open, setOpen] = useState(false)
  const [position, setPosition] = useState<ReturnType<typeof tooltipPosition>>()

  useEffect(() => {
    setPortalHost(trigger.current?.closest<HTMLElement>('.guild-main, .auth-card') ?? document.body)
  }, [])

  function show(button: HTMLButtonElement) {
    setPosition(tooltipPosition(button))
    setOpen(true)
  }

  useEffect(() => {
    if (!open) return
    const reposition = () => {
      if (trigger.current) setPosition(tooltipPosition(trigger.current))
    }
    const dismiss = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false)
    }
    const dismissOutside = (event: PointerEvent) => {
      if (
        event.target instanceof Node &&
        !trigger.current?.contains(event.target) &&
        !panel.current?.contains(event.target)
      )
        setOpen(false)
    }
    window.addEventListener('scroll', reposition, true)
    window.addEventListener('resize', reposition)
    document.addEventListener('keydown', dismiss)
    document.addEventListener('pointerdown', dismissOutside)
    return () => {
      window.removeEventListener('scroll', reposition, true)
      window.removeEventListener('resize', reposition)
      document.removeEventListener('keydown', dismiss)
      document.removeEventListener('pointerdown', dismissOutside)
    }
  }, [open])

  return (
    <>
      <button
        ref={trigger}
        type="button"
        aria-disabled={locked || undefined}
        aria-describedby={id}
        className={className}
        onMouseEnter={(event) => show(event.currentTarget)}
        onMouseLeave={(event) => {
          if (
            document.activeElement !== event.currentTarget &&
            !(event.relatedTarget instanceof Node && panel.current?.contains(event.relatedTarget))
          ) {
            setOpen(false)
          }
        }}
        onFocus={(event) => show(event.currentTarget)}
        onBlur={() => setOpen(false)}
        onClick={(event) => show(event.currentTarget)}
      >
        {children}
      </button>
      {portalHost &&
        createPortal(
          <span
            ref={panel}
            id={id}
            role="tooltip"
            hidden={!open}
            style={position}
            className={'fixed z-50 w-56 max-w-[calc(100vw-1.5rem)] ' + tooltipPanelClass}
            onMouseLeave={(event) => {
              if (document.activeElement !== trigger.current && event.relatedTarget !== trigger.current) setOpen(false)
            }}
          >
            {description}
          </span>,
          portalHost,
        )}
    </>
  )
}
