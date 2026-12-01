import { useEffect, useState } from 'react'
import { buttonClass } from '../../shared/components/guildUi'
import type { ReplayData } from './replayTimeline'
import { replayApi } from './replayApi'
import { ReplayPlayback } from './ReplayPlayback'

export function ReplayViewer({ expeditionId }: { expeditionId: string }) {
  const journalPath = '/expeditions/' + expeditionId
  const openedFromJournal = new URLSearchParams(window.location.search).get('opened') === 'journal'
  const [replay, setReplay] = useState<ReplayData>()
  const [error, setError] = useState<'sign_in' | 'unavailable' | 'retry'>()
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    document.title = (replay ? replay.encounter.title + ' | ' : '') + 'Combat Replay | The Iron Guild'
  }, [replay])

  useEffect(() => {
    const controller = new AbortController()

    async function load() {
      try {
        const result = await replayApi.get(expeditionId, controller.signal)

        if (controller.signal.aborted) return

        if (result.status === 'success') {
          setReplay(result.data)
        } else {
          setError(result.status)
        }
      } catch {
        if (!controller.signal.aborted) {
          setError('retry')
        }
      }
    }

    void load()

    return () => controller.abort()
  }, [expeditionId, attempt])

  return (
    <main className="guild-main replay-page">
      <div className="replay-window">
        <header className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h1 className="panel-heading">Combat Replay</h1>
            {replay && <p className="break-words text-sm">{replay.encounter.title}</p>}
          </div>
          <a
            href={journalPath}
            className={buttonClass + ' shrink-0'}
            onClick={(event) => {
              if (!openedFromJournal || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
              event.preventDefault()
              window.close()
              if (!window.closed) {
                window.setTimeout(() => {
                  if (!window.closed) window.location.assign(journalPath)
                }, 100)
              }
            }}
          >
            Back to Journal
          </a>
        </header>
        {replay ? (
          <ReplayPlayback replay={replay} />
        ) : error ? (
          <div className="space-y-2">
            <p role="alert">
              {error === 'sign_in'
                ? 'Sign in to watch this replay.'
                : error === 'unavailable'
                  ? 'This replay is unavailable.'
                  : 'Could not load this replay.'}
            </p>
            {error === 'sign_in' && (
              <a href="/login" className={buttonClass}>
                Sign In
              </a>
            )}
            {error === 'retry' && (
              <button
                type="button"
                className={buttonClass}
                onClick={() => {
                  setError(undefined)
                  setAttempt(attempt + 1)
                }}
              >
                Try Again
              </button>
            )}
          </div>
        ) : (
          <p role="status">Loading replay…</p>
        )}
      </div>
    </main>
  )
}
