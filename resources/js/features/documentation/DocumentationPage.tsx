import { useEffect, useMemo, useState, type MouseEvent } from 'react'
import { Link, Navigate, useParams, useNavigate, useLocation } from 'react-router-dom'
import { documentationApi } from './documentationApi'
import { useDocumentation } from './useDocumentation'
import guildCrest from '../../../images/guild-crest.png'

function prepareDocumentationHtml(html: string): string {
  const template = document.createElement('template')
  template.innerHTML = html
  const base = new URL('/docs/', window.location.origin)

  for (const anchor of template.content.querySelectorAll<HTMLAnchorElement>('a[href]')) {
    const href = anchor.getAttribute('href')
    if (!href || href.startsWith('#') || anchor.hasAttribute('download') || (anchor.target && anchor.target !== '_self')) continue
    let url: URL
    try {
      url = new URL(href, base)
    } catch {
      continue
    }
    if (url.origin !== base.origin) continue
    const file = url.pathname.match(/^\/docs\/([A-Za-z0-9_-]+\.md)$/)?.[1]
    if (file) {
      anchor.dataset.documentationFile = file
      anchor.setAttribute('href', '/docs' + url.hash)
    }
  }

  for (const block of template.content.querySelectorAll('pre')) {
    if (!block.querySelector(':scope > code')) continue

    const wrapper = document.createElement('div')
    wrapper.className = 'documentation-code-block'

    const copy = document.createElement('button')
    copy.type = 'button'
    copy.className = 'documentation-code-copy'
    copy.textContent = 'Copy'
    copy.setAttribute('aria-label', 'Copy code to clipboard')

    const feedback = document.createElement('span')
    feedback.className = 'sr-only'
    feedback.setAttribute('role', 'status')

    block.replaceWith(wrapper)
    wrapper.append(block, copy, feedback)
  }

  return template.innerHTML
}

async function copyCode(button: HTMLButtonElement): Promise<void> {
  const block = button.closest('.documentation-code-block')
  const code = block?.querySelector('pre > code')
  const feedback = block?.querySelector('[role="status"]')
  if (!code || !feedback) return

  try {
    await navigator.clipboard.writeText(code.textContent ?? '')
    button.textContent = 'Copied!'
    feedback.textContent = 'Code copied to clipboard.'
  } catch {
    button.textContent = 'Retry copy'
    feedback.textContent = 'Could not copy the code. Select the text to copy it manually.'
  }
}

export function DocumentationPage() {
  const { document: legacyFile } = useParams()
  const { hash, state } = useLocation()
  if (legacyFile) {
    return <Navigate to={'/docs' + hash} state={{ filename: legacyFile }} replace />
  }

  const filename = typeof state?.filename === 'string' && /^[A-Za-z0-9_-]+\.md$/.test(state.filename)
    ? state.filename
    : 'THE_IRON_GUILD.md'
  return <DocumentationReader filename={filename} />
}

function DocumentationReader({ filename }: { filename: string }) {
  const navigate = useNavigate()
  const { hash } = useLocation()

  const { data, loading, error, retry } = useDocumentation(filename)
  const html = useMemo(() => data ? prepareDocumentationHtml(data.html) : '', [data])

  const [titles, setTitles] = useState<Record<string, string>>({})

  useEffect(() => {
    if (data) {
      setTitles(data.titles)
    }
  }, [data])

  useEffect(() => {
    const originalTitle = document.title
    return () => { document.title = originalTitle }
  }, [])

  useEffect(() => {
    const title = data?.titles[filename] ?? filename

    document.title = `${title} | The Iron Guild Documentation`
  }, [data, filename])

  useEffect(() => {
    if (!data || loading) return

    if (hash) {
      try {
        const section = document.getElementById(decodeURIComponent(hash.slice(1)))
        section?.scrollIntoView()
        if (section?.id === 'documentation-content') section.focus({ preventScroll: true })
      } catch {
        // Ignore malformed URL fragments.
      }
    } else {
      window.scrollTo(0, 0)
    }
  }, [data, loading, hash, filename])

  function handleContentClick(event: MouseEvent<HTMLElement>) {
    if (
      event.defaultPrevented ||
      event.button !== 0 ||
      event.ctrlKey ||
      event.metaKey ||
      event.shiftKey ||
      event.altKey
    ) return

    const target = event.target

    if (!(target instanceof Element)) return

    const copy = target.closest<HTMLButtonElement>('.documentation-code-copy')
    if (copy) {
      void copyCode(copy)
      return
    }

    const anchor = target.closest('a')

    if (!anchor || anchor.hasAttribute('download')) return
    if (anchor.target && anchor.target !== '_self') return

    const file = anchor.dataset.documentationFile
    if (file || anchor.getAttribute('href')?.startsWith('#')) {
      event.preventDefault()
      navigate('/docs' + anchor.hash, { state: { filename: file ?? filename } })
    }
  }

  return (
    <>
      <Link to="/docs#documentation-content" state={{ filename }} className="skip-link">
        Skip to content
      </Link>

      <div className="guild-main documentation-page">
        <aside>
          <Link to="/guild" className="guild-brand">
            <img
              className="guild-mark"
              src={guildCrest}
              width={40}
              height={40}
              alt=""
            />

            The Iron Guild
          </Link>

          <nav
            aria-label="Documentation"
            className="documentation-nav"
          >
            <h2 className="panel-heading">
              Documentation
            </h2>

            <ul>
              {Object.entries(data?.titles ?? titles).map(
                ([file, title]) => (
                  <li key={file}>
                    <Link
                      to="/docs"
                      state={{ filename: file }}
                      replace={false}
                      aria-current={
                        file === filename ? 'page' : undefined
                      }
                      onMouseEnter={() => documentationApi.prefetch(file)}
                      onFocus={() => documentationApi.prefetch(file)}
                    >
                      {title}
                    </Link>
                  </li>
                ),
              )}
            </ul>
          </nav>
        </aside>

        <main
          id="documentation-content"
          tabIndex={-1}
          className="ui-panel documentation-content"
          aria-busy={loading}
          onClick={handleContentClick}
        >
          {loading && (
            <p role="status">
              Loading documentation…
            </p>
          )}

          {error && (
            <div role="alert">
              <p>{error}</p>

              <button
                className="ui-button"
                onClick={retry}
              >
                Try Again
              </button>
            </div>
          )}

          {data && !loading && !error && (
            <div
              dangerouslySetInnerHTML={{ __html: html }}
            />
          )}
        </main>
      </div>
    </>
  )
}
