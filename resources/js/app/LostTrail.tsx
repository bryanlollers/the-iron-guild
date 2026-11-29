import { Link } from 'react-router-dom'
import { GuildBrand } from '../features/guild/GuildShell'
import { SiteFooter } from './SiteFooter'

export function LostTrail({ standalone = false }: { standalone?: boolean }) {
  const content = (
    <section className="auth-card">
      <header className="guild-page-header">
        <div className="guild-page-heading">
          <h1 className="guild-page-title">404</h1>
          <p className="guild-page-subtitle">Page not found</p>
        </div>
      </header>
      <div className="page-parchment space-y-4">
        <p>The guild’s records show no path to this destination.</p>
        {standalone ? (
          <a className="ui-button" href="/guild">
            Return to the Guild
          </a>
        ) : (
          <Link className="ui-button" to="/guild">
            Return to the Guild
          </Link>
        )}
      </div>
    </section>
  )

  return standalone ? (
    <div className="guest-layout">
      <header className="guest-brand">
        <GuildBrand />
      </header>
      <main className="guest-main">{content}</main>
      <SiteFooter />
    </div>
  ) : (
    content
  )
}
