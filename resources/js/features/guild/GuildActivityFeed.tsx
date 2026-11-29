import { formatGoldInText } from '../../shared/utils/goldFormat'
import { useState } from 'react'
import { guildApi, type GuildActivity } from './guildApi'
import { messageFor } from '../../shared/api/api'
import { panelClass, ReadState, buttonClass } from '../../shared/components/guildUi'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

const loadActivity = () => guildApi.activity()
const activityDate = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' })

export function GuildActivityFeed() {
  const { data, error, retry } = useGuildRead(loadActivity)
  const [older, setOlder] = useState<GuildActivity[]>([])
  const [next, setNext] = useState<string | null>()
  const [loading, setLoading] = useState(false)
  const [pageError, setPageError] = useState('')
  const cursor = next === undefined ? data?.meta.next_cursor : next
  const entries = [...(data?.data ?? []), ...older]

  async function loadOlder() {
    if (!cursor || loading) return
    setLoading(true)
    setPageError('')
    try {
      const page = await guildApi.activity(cursor)
      setOlder((items) => [...items, ...page.data])
      setNext(page.meta.next_cursor)
    } catch (failure) {
      setPageError(messageFor(failure))
    } finally {
      setLoading(false)
    }
  }

  return (
    <section className={panelClass + ' mt-6'} aria-labelledby="guild-activity-title">
      <h2 id="guild-activity-title" className="panel-heading">
        Guild Activity
      </h2>
      {!data ? (
        <div className="mt-3">
          <ReadState error={error} retry={retry} />
        </div>
      ) : entries.length === 0 ? (
        <p className="mt-3 text-stone-300">No activity recorded yet.</p>
      ) : (
        <ol className="panel-divided-list parchment-inset mt-3">
          {entries.map((entry) => (
            <li key={entry.id} className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1 py-2">
              <p className="min-w-0 [overflow-wrap:anywhere]">
                {entry.kind === 'research_cancelled' ? formatGoldInText(entry.description) : entry.description}
              </p>
              <time dateTime={entry.occurred_at} className="shrink-0 text-sm text-stone-400 tabular-nums">
                {activityDate.format(new Date(entry.occurred_at))}
              </time>
            </li>
          ))}
        </ol>
      )}
      {pageError && (
        <p className="mt-3 text-sm text-red-300" role="alert">
          {pageError}
        </p>
      )}
      {cursor && (
        <button type="button" className={buttonClass + ' mt-3'} disabled={loading} onClick={() => void loadOlder()}>
          {loading ? 'Loading...' : 'Load Older Activity'}
        </button>
      )}
    </section>
  )
}
