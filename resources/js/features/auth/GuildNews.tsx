import { useGuildRead } from '../../shared/hooks/useGuildRead'
import { accountApi } from './accountApi'

export function GuildNews() {
  const { data, error } = useGuildRead(accountApi.guildNews)

  return (
    <aside className="auth-card sign-in-news" aria-labelledby="guild-news">
      <div className="page-parchment space-y-4">
        <h2 id="guild-news" className="panel-heading text-2xl">
          Guild News
        </h2>

        {error ? (
          <p className="text-sm">Guild News is temporarily unavailable.</p>
        ) : !data ? (
          <p className="text-sm">Loading Guild News…</p>
        ) : data.html.trim() ? (
          <div
            className="guild-news-content"
            tabIndex={0}
            role="region"
            aria-label="Guild News announcements"
            dangerouslySetInnerHTML={{ __html: data.html }}
          />
        ) : (
          <p className="text-sm">No announcements at this time.</p>
        )}
      </div>
    </aside>
  )
}
