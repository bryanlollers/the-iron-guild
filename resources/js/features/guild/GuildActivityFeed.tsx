import { formatGoldInText } from '../../shared/utils/goldFormat'
import { useCallback, useState } from 'react'
import { guildApi } from './guildApi'
import { panelClass, ReadState, buttonClass } from '../../shared/components/guildUi'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

const loadActivity = () => guildApi.activity()
const activityDate = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' })

export function GuildActivityFeed({ refreshKey }: { refreshKey: string }) {
  const [pageCount, setPageCount] = useState(1)

  const load = useCallback(async () => {
    const first = await loadActivity()
    const entries = [...first.data]
    let cursor = first.meta.next_cursor

    for (let page = 1; page < pageCount && cursor; page++) {
      const result = await guildApi.activity(cursor)
      entries.push(...result.data)
      cursor = result.meta.next_cursor
    }

    return {
      ...first,
      data: [...new Map(entries.map((entry) => [entry.id, entry])).values()],
      meta: {
        ...first.meta,
        next_cursor: cursor,
      },
    }
  }, [refreshKey, pageCount])

  const { data, error, retry } = useGuildRead(load, {
    keepDataOnRetry: true,
  })

  const cursor = data?.meta.next_cursor
  const entries = data?.data ?? []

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
      {error && data && (
        <div className="mt-3">
          <ReadState error={error} retry={retry} />
        </div>
      )}

      {cursor && (
        <button
          type="button"
          className={buttonClass + ' mt-3'}
          disabled={Boolean(error)}
          onClick={() => setPageCount((previous) => previous + 1)}
        >
          Load Older Activity
        </button>
      )}
    </section>
  )
}
