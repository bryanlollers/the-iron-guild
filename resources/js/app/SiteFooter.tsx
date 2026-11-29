import { version } from '../../../package.json'

export function SiteFooter() {
  return (
    <footer className="site-footer">
      <span>The Iron Guild</span>
      <span className="tabular-nums">v{version}</span>
    </footer>
  )
}
