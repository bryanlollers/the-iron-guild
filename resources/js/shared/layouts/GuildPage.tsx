import type { ReactNode } from 'react'

const headerDescriptions = {
  achievements: 'Deeds worth remembering.',
  overview: 'Keep the guild’s books.',
  roster: 'Hands sworn to your banner.',
  recruitment: 'Hire hands for the guild.',
  parties: 'Choose who rides together.',
  quests: 'Seek contracts and rewards.',
  raids: 'Gather ten for the descent.',
  inventory: 'Arms, armor, and salvage.',
  workshop: 'Work the guild’s materials.',
  expeditions: 'Track ventures and returns.',
  hall: 'Build for the guild’s future.',
  adventurer: 'Skills, arms, and training.',
  party: 'Choose who takes the lead.',
  expedition: 'Follow this venture.',
  login: 'Welcome back, Guildmaster.',
  register: 'Name your guild.',
}

type HeaderArt = keyof typeof headerDescriptions

export function GuildPageHeader({ title, art, subtitle }: { title: string; art: HeaderArt; subtitle?: string }) {
  return (
    <header className="guild-page-header" data-header-art={art}>
      <div className="guild-page-heading">
        <h1 className="guild-page-title">{title}</h1>
        {subtitle && <p className="guild-page-subtitle font-semibold tabular-nums">{subtitle}</p>}
        <p>{headerDescriptions[art]}</p>
      </div>
    </header>
  )
}

export function GuildPage({
  title,
  art,
  subtitle,
  actions,
  children,
}: {
  title: string
  art: HeaderArt
  subtitle?: string
  actions?: ReactNode
  children: ReactNode
}) {
  return (
    <section className="guild-page">
      <GuildPageHeader title={title} art={art} subtitle={subtitle} />
      <div className="page-parchment space-y-5">
        {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        {children}
      </div>
    </section>
  )
}
