import { serverNow } from '../shared/hooks/serverClock'
import { useCallback, useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router-dom'
import { accountApi, type Session } from '../features/auth/accountApi'
import { ApiError } from '../shared/api/api'
import { guildApi } from '../features/guild/guildApi'
import { GuildBrand, GuildSidebar } from '../features/guild/GuildShell'
import { NotificationToasts, useGuildNotifications } from '../features/notifications/GuildNotifications'
import { AppRoutes } from './AppRoutes'
import { SiteFooter } from './SiteFooter'

export function App() {
  const [session, setSession] = useState<Session | null>(null)
  const [status, setStatus] = useState<'loading' | 'ready' | 'error'>('loading')
  const [attempt, setAttempt] = useState(0)
  const [refreshError, setRefreshError] = useState(false)
  const { pathname } = useLocation()
  const signedIn = session !== null
  const guildRefreshRequest = useRef<AbortController | null>(null)

  const refreshGuild = useCallback(() => {
    guildRefreshRequest.current?.abort()

    const controller = new AbortController()
    guildRefreshRequest.current = controller

    setRefreshError(false)

    guildApi
      .guild(controller.signal)
      .then(
        (guild) => {
          if (controller.signal.aborted) return

          setSession((current) => (current?.guild.id === guild.id ? { ...current, guild } : current))
        },
        (failure: unknown) => {
          if (controller.signal.aborted) return

          if (failure instanceof ApiError && failure.status === 401) {
            setSession(null)
          } else {
            setRefreshError(true)
          }
        },
      )
      .finally(() => {
        if (guildRefreshRequest.current === controller) {
          guildRefreshRequest.current = null
        }
      })
  }, [])
  const notifications = useGuildNotifications(session?.guild.id, refreshGuild)

  useEffect(() => {
    let active = true
    accountApi.session().then(
      (result) => {
        if (!active) return
        setSession(result)
        setStatus('ready')
      },
      (failure: unknown) => {
        if (!active) return
        setStatus(failure instanceof ApiError && failure.status === 401 ? 'ready' : 'error')
      },
    )
    return () => {
      active = false
    }
  }, [attempt])

  const guildId = session?.guild.id

  useEffect(() => {
    return () => {
      guildRefreshRequest.current?.abort()
      guildRefreshRequest.current = null
    }
  }, [guildId])

  useEffect(() => {
    if (signedIn) refreshGuild()
  }, [signedIn, guildId, pathname, refreshGuild])

  useEffect(() => {
    if (!signedIn) return

    let timeout: number | undefined

    const scheduleRefresh = () => {
      window.clearTimeout(timeout)

      timeout = window.setTimeout(() => {
        timeout = undefined
        refreshGuild()
      }, 100)
    }

    const onVisible = () => {
      if (!document.hidden) scheduleRefresh()
    }

    const onOnline = () => {
      window.clearTimeout(timeout)
      timeout = undefined
      refreshGuild()
    }

    window.addEventListener('focus', scheduleRefresh)
    window.addEventListener('online', onOnline)
    document.addEventListener('visibilitychange', onVisible)

    return () => {
      window.clearTimeout(timeout)
      window.removeEventListener('focus', scheduleRefresh)
      window.removeEventListener('online', onOnline)
      document.removeEventListener('visibilitychange', onVisible)
    }
  }, [signedIn, refreshGuild])

  const upgradeDueAt = session?.guild.hall.upgrade_in_progress?.due_at
  useEffect(() => {
    if (!upgradeDueAt) return
    let retry: number | undefined
    const timeout = window.setTimeout(
      () => {
        refreshGuild()
        retry = window.setInterval(refreshGuild, 15_000)
      },
      Math.max(0, Date.parse(upgradeDueAt) - serverNow()),
    )
    return () => {
      window.clearTimeout(timeout)
      window.clearInterval(retry)
    }
  }, [upgradeDueAt, refreshGuild])

  const activeExpeditionKey = session?.guild.active_expeditions.map((expedition) => expedition.id).join(',')

  return (
    <div className={session ? 'guild-layout' : 'guest-layout'}>
      <a href="#main-content" className="skip-link">
        Skip to content
      </a>
      {session ? (
        <GuildSidebar
          session={session}
          onLogout={() => setSession(null)}
          unread={notifications.unread}
          markSectionsRead={notifications.markSectionsRead}
        />
      ) : (
        <header className="guest-brand">
          <GuildBrand />
        </header>
      )}
      <main id="main-content" tabIndex={-1} className={session ? 'guild-main' : 'guest-main'}>
        {session && refreshError && (
          <p className="mb-4 text-center text-red-300" role="alert">
            Guild totals could not be refreshed.{' '}
            <button className="underline" onClick={refreshGuild}>
              Try Again
            </button>
          </p>
        )}
        {status === 'loading' && (
          <p className="text-center" role="status">
            Loading guild…
          </p>
        )}
        {status === 'error' && (
          <div className="text-center">
            <p role="alert">Could not check your session.</p>
            <button
              className="mt-3 text-amber-200 underline"
              onClick={() => {
                setStatus('loading')
                setAttempt(attempt + 1)
              }}
            >
              Try Again
            </button>
          </div>
        )}
        {status === 'ready' && (
          <AppRoutes
            session={session}
            setSession={setSession}
            refreshGuild={refreshGuild}
            notifications={notifications}
            activeExpeditionKey={activeExpeditionKey}
          />
        )}
      </main>
      <SiteFooter />
      {session && (
        <NotificationToasts
          toasts={notifications.toasts}
          dismiss={notifications.dismissToast}
          markRead={notifications.markRead}
        />
      )}
    </div>
  )
}
