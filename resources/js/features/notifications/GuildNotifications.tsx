import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { request } from '../../shared/api/api'

export type NotificationSection =
  'hall' | 'workshop' | 'expeditions' | 'raids' | 'recruitment' | 'roster' | 'achievements'

export interface ToastMessage {
  title: string
  message: string
  destination?: string
}

interface GuildNotice extends ToastMessage {
  id: string
  section: NotificationSection
  destination: string
  read: boolean
}

type ToastItem = (GuildNotice & { guildId: string }) | (ToastMessage & { id: string })

interface NoticeBoard {
  items: GuildNotice[]
  unread: Partial<Record<NotificationSection, number>>
  through_id: string
  through_at: string
}

const emptyBoard: NoticeBoard = { items: [], unread: {}, through_id: '0', through_at: '' }

function updateShownToasts(guildId: string, update: (shown: Set<string>) => void) {
  const key = 'iron-guild:seen-toasts:' + guildId
  try {
    const stored: unknown = JSON.parse(localStorage.getItem(key) ?? '[]')
    const shown = new Set<string>(
      Array.isArray(stored) ? stored.filter((id): id is string => typeof id === 'string') : [],
    )
    update(shown)
    localStorage.setItem(key, JSON.stringify([...shown]))
    return shown
  } catch {
    return new Set<string>()
  }
}

export function useGuildNotifications(guildId: string | undefined, onNew: () => void) {
  const [board, setBoard] = useState<NoticeBoard>(emptyBoard)
  const [toasts, setToasts] = useState<ToastItem[]>([])
  const seen = useRef(new Set<string>())
  const pending = useRef<AbortController | null>(null)

  const refresh = useCallback(async () => {
    if (!guildId) return
    pending.current?.abort()
    const controller = new AbortController()
    pending.current = controller
    try {
      const result = await request<NoticeBoard>('/guild/notifications', 'GET', undefined, false, {
        signal: controller.signal,
      })
      if (controller.signal.aborted) return
      const fresh = result.items.filter((item) => !item.read && !seen.current.has(item.id))
      const shown = updateShownToasts(guildId, (ids) => {
        for (const item of result.items) {
          if (item.read) ids.delete(item.id)
        }
      })
      const toastItems = fresh.filter((item) => !shown.has(item.id))
      result.items.forEach(({ id }) => seen.current.add(id))
      setBoard(result)
      if (toastItems.length) setToasts((previous) => [...previous, ...toastItems.map((item) => ({ ...item, guildId }))])
      if (fresh.length) onNew()
    } catch {
      // Keep the last successful notification state until the next poll.
    }
  }, [guildId, onNew])

  useEffect(() => {
    seen.current.clear()
    setBoard(emptyBoard)
    setToasts([])
    if (!guildId) return
    void refresh()
    const interval = window.setInterval(refresh, 15_000)
    window.addEventListener('focus', refresh)
    return () => {
      pending.current?.abort()
      window.clearInterval(interval)
      window.removeEventListener('focus', refresh)
    }
  }, [guildId, refresh])

  const dismissToast = useCallback((id: string) => setToasts((items) => items.filter((item) => item.id !== id)), [])
  const showToast = useCallback((message: ToastMessage) => {
    const item = { ...message, id: 'local:' + crypto.randomUUID() }
    setToasts((items) => [...items, item])
  }, [])

  async function markRead(item: GuildNotice) {
    if (item.read) return
    try {
      await request('/guild/notifications/read', 'PUT', { id: item.id })
      dismissToast(item.id)
      await refresh()
    } catch {
      // Leave the indicator unread if recording the acknowledgement failed.
    }
  }

  async function markSectionsRead(sections: NotificationSection[]) {
    if (!sections.some((section) => board.unread[section])) return
    try {
      await request('/guild/notifications/read', 'PUT', {
        sections,
        through_id: board.through_id,
        through_at: board.through_at,
      })
      const seenIds = new Set(board.items.filter((item) => sections.includes(item.section)).map((item) => item.id))
      setToasts((items) => items.filter((item) => !seenIds.has(item.id)))
      await refresh()
    } catch {
      // Leave the indicator unread if recording the acknowledgement failed.
    }
  }

  return { unread: board.unread, toasts, markRead, markSectionsRead, dismissToast, showToast }
}

export function NotificationDot() {
  return (
    <span className="notification-dot">
      <span className="sr-only">Unread notifications</span>
    </span>
  )
}

export function NotificationToasts({
  toasts,
  dismiss,
  markRead,
}: {
  toasts: ToastItem[]
  dismiss: (id: string) => void
  markRead: (item: GuildNotice) => Promise<void>
}) {
  return (
    <div className="guild-toasts" aria-live="polite" aria-label="New guild notifications">
      {toasts.slice(0, 3).map((item) => (
        <NotificationToast key={item.id} item={item} dismiss={dismiss} markRead={markRead} />
      ))}
    </div>
  )
}

function NotificationToast({
  item,
  dismiss,
  markRead,
}: {
  item: ToastItem
  dismiss: (id: string) => void
  markRead: (item: GuildNotice) => Promise<void>
}) {
  useEffect(() => {
    if ('guildId' in item) {
      updateShownToasts(item.guildId, (shown) => shown.add(item.id))
    }
    const timer = window.setTimeout(() => dismiss(item.id), 9000)
    return () => window.clearTimeout(timer)
  }, [item, dismiss])

  return (
    <div className="guild-toast">
      {item.destination ? (
        <Link
          to={item.destination}
          onClick={() => {
            if ('section' in item) void markRead(item)
            else dismiss(item.id)
          }}
        >
          <strong>{item.title}</strong>
          <span>{item.message}</span>
        </Link>
      ) : (
        <div className="guild-toast-content">
          <strong>{item.title}</strong>
          <span>{item.message}</span>
        </div>
      )}
      <button type="button" aria-label="Dismiss notification" onClick={() => dismiss(item.id)}>
        ×
      </button>
    </div>
  )
}
