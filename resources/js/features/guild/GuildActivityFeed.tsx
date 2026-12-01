import { formatGoldInText } from '../../shared/utils/goldFormat'
import { guildApi } from './guildApi'
import { panelClass, ReadState, buttonClass } from '../../shared/components/guildUi'
import { useGuildPagination } from '../../shared/hooks/useGuildPagination'

const activityDate = new Intl.DateTimeFormat(undefined, {
  dateStyle: 'medium',
  timeStyle: 'short',
})

export function GuildActivityFeed({ refreshKey }: { refreshKey: string }) {
  const { data, error, loading, loadingMore, hasMore, loadMore, retry } = useGuildPagination(
    guildApi.activity,
    refreshKey,
  )

  const entries = data ?? []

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

      {hasMore && (
        <button
          type="button"
          className={buttonClass + ' mt-3'}
          disabled={loading || loadingMore || Boolean(error)}
          onClick={loadMore}
        >
          {loadingMore ? 'Loading…' : loading ? 'Refreshing…' : 'Load Older Activity'}
        </button>
      )}
    </section>
  )
}
