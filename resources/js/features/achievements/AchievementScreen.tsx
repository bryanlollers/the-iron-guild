import { useState } from 'react'
import { request, messageFor } from '../../shared/api/api'
import { buttonClass, fieldClass, panelClass, ReadState } from '../../shared/components/guildUi'
import { useGuildRead } from '../../shared/hooks/useGuildRead'

const categories = ['Hall', 'Roster', 'Workshop', 'Research', 'Quests', 'Raids', 'Siege'] as const
type Category = (typeof categories)[number]

interface Achievement {
  code: string
  name: string
  category: Category
  description: string
  target: number
  progress: number
  earned_at: string | null
  dungeon: string | null
  mode: 'Normal' | 'Hard' | null
  title: string | null
}

interface AchievementBoard {
  achievements: Achievement[]
  selected_title: string | null
}

const loadAchievements = (signal: AbortSignal) =>
  request<AchievementBoard>('/guild/achievements', 'GET', undefined, false, { signal })

export function AchievementPanel({ onGuildChanged }: { onGuildChanged: () => void }) {
  const { data, error, retry } = useGuildRead(loadAchievements)
  const [selected, setSelected] = useState<string>()
  const [saved, setSaved] = useState<string>()
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const currentTitle = saved ?? data?.selected_title ?? ''
  const selection = selected ?? currentTitle
  const earned = data?.achievements.filter((achievement) => achievement.earned_at).length ?? 0

  async function saveTitle() {
    setBusy(true)
    setFailure('')
    try {
      const result = await request<Pick<AchievementBoard, 'selected_title'>>('/guild/achievements/title', 'PUT', {
        code: selection || null,
      })
      setSaved(result.selected_title ?? '')
      setSelected(undefined)
      onGuildChanged()
    } catch (reason) {
      setFailure(messageFor(reason))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      {!data ? (
        <ReadState error={error} retry={retry} />
      ) : (
        <>
          <section
            className={panelClass + ' grid items-center gap-4 sm:grid-cols-2'}
            aria-label="Achievement progress and title"
          >
            <div className="space-y-2">
              <p className="flex items-baseline justify-between gap-2">
                <span className="font-serif text-lg font-semibold">Guild Progress</span>
                <span className="text-sm font-semibold tabular-nums">
                  {earned} / {data.achievements.length} earned
                </span>
              </p>
              <progress
                className="parchment-meter"
                aria-label="Total achievements earned"
                max={Math.max(1, data.achievements.length)}
                value={earned}
              />
            </div>
            <form
              className="flex flex-wrap items-center justify-end gap-2"
              onSubmit={(event) => {
                event.preventDefault()
                void saveTitle()
              }}
            >
              <label className="flex min-w-0 items-center gap-2">
                <span className="shrink-0 text-sm font-semibold">Display Title</span>
                <select
                  className={fieldClass}
                  value={selection}
                  disabled={busy}
                  onChange={(event) => setSelected(event.target.value)}
                >
                  <option value="">No Title</option>
                  {data.achievements
                    .filter((achievement) => achievement.earned_at && achievement.title)
                    .map((achievement) => (
                      <option key={achievement.code} value={achievement.code}>
                        {achievement.title}
                      </option>
                    ))}
                </select>
              </label>
              <button type="submit" className={buttonClass} disabled={busy || selection === currentTitle}>
                Save Title
              </button>
              {failure && (
                <p role="alert" className="text-sm text-red-300">
                  {failure}
                </p>
              )}
            </form>
          </section>
          {categories.map((category) => {
            const entries = data.achievements.filter((achievement) => achievement.category === category)
            if (entries.length === 0) return null
            const heading = 'achievements-' + category.toLowerCase()
            return (
              <section key={category} aria-labelledby={heading}>
                <div className="achievement-section-header mb-3 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 pb-2">
                  <h2 id={heading} className="panel-heading">
                    {category === 'Hall' ? 'Guild Hall' : category}
                  </h2>
                  <span className="text-sm font-semibold tabular-nums text-stone-300">
                    {entries.filter((achievement) => achievement.earned_at).length} / {entries.length} earned
                  </span>
                </div>
                <ul className="grid gap-3 sm:grid-cols-2">
                  {entries.map((achievement) => (
                    <li
                      className={panelClass + ' achievement-card'}
                      data-earned={!!achievement.earned_at}
                      key={achievement.code}
                    >
                      <AchievementEntry achievement={achievement} />
                    </li>
                  ))}
                </ul>
              </section>
            )
          })}
        </>
      )}
    </>
  )
}

function AchievementEntry({ achievement }: { achievement: Omit<Achievement, 'category'> }) {
  return (
    <>
      <div className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
        <h3 className="min-w-0 font-serif font-semibold leading-tight">{achievement.name}</h3>
        {achievement.earned_at ? (
          <span className="text-xs font-semibold text-amber-200">✓ Earned</span>
        ) : (
          <span className="text-xs tabular-nums text-stone-300">
            {achievement.target > 1 ? achievement.progress + ' / ' + achievement.target : 'Not Earned'}
          </span>
        )}
      </div>
      <p className="mt-1 text-sm text-stone-300">
        {achievement.dungeon && achievement.mode
          ? achievement.dungeon + ' · ' + achievement.mode
          : achievement.description}
      </p>
      {!achievement.earned_at && achievement.target > 1 && (
        <progress
          className="parchment-meter mt-2"
          aria-label={achievement.name + ' progress'}
          max={achievement.target}
          value={achievement.progress}
        />
      )}
      {(achievement.earned_at || achievement.title) && (
        <div className="panel-divider flex flex-wrap justify-between gap-x-2 gap-y-1 pt-2 text-xs text-stone-300">
          {achievement.title && <p>Title · {achievement.title}</p>}
          {achievement.earned_at && (
            <time dateTime={achievement.earned_at}>{new Date(achievement.earned_at).toLocaleDateString()}</time>
          )}
        </div>
      )}
    </>
  )
}
