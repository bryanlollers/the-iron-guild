import { GuildPageHeader } from '../../shared/layouts/GuildPage'
import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { accountApi, type Session } from './accountApi'
import { ApiError } from '../../shared/api/api'
import { buttonClass, fieldClass, linkClass } from '../../shared/components/guildUi'

const namePattern = String.raw`(?:\p{L}\p{M}*|\p{Nd}| )+`
const fields = {
  display_name: { label: 'Your name', autoComplete: 'name', maxLength: 60, pattern: namePattern },
  guild_name: { label: 'Guild name', autoComplete: 'organization', maxLength: 60, pattern: namePattern },
  email: { label: 'Email address', autoComplete: 'email', type: 'email', maxLength: 255 },
  password: { label: 'Password', type: 'password' },
  password_confirmation: { label: 'Confirm password', autoComplete: 'new-password', type: 'password' },
}

export function AuthScreen({ register, onSession }: { register: boolean; onSession: (session: Session) => void }) {
  const [error, setError] = useState('')
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({})
  const [submitting, setSubmitting] = useState(false)
  const fieldNames: (keyof typeof fields)[] = register
    ? ['display_name', 'guild_name', 'email', 'password', 'password_confirmation']
    : ['email', 'password']

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (submitting) return

    const values = new FormData(event.currentTarget)
    const value = (name: string) => String(values.get(name) ?? '')
    const credentials = { email: value('email'), password: value('password') }

    setSubmitting(true)
    setError('')
    setFieldErrors({})

    try {
      const session = register
        ? await accountApi.register({
            ...credentials,
            display_name: value('display_name'),
            guild_name: value('guild_name'),
            password_confirmation: value('password_confirmation'),
          })
        : await accountApi.login(credentials)

      onSession(session)
    } catch (failure) {
      if (failure instanceof ApiError) {
        setFieldErrors(failure.fields)
        if (Object.keys(failure.fields).length === 0) setError(failure.message)
      } else {
        setError('Could not reach the guild. Try again.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  const authCard = (
    <section className="auth-card">
      <GuildPageHeader title={register ? 'Found a Guild' : 'Sign In'} art={register ? 'register' : 'login'} />
      <form className="page-parchment space-y-4" onSubmit={submit}>
        {register && (
          <p id="registration-name-hint" className="text-sm">
            Use letters, numbers, and spaces for both names.
          </p>
        )}
        {fieldNames.map((name) => {
          const { label, ...input } = fields[name]
          const message = fieldErrors[name]?.[0]
          const hint = 'pattern' in input ? 'registration-name-hint' : undefined
          const description = [hint, message ? name + '-error' : undefined].filter(Boolean).join(' ')
          return (
            <div key={name}>
              <div className="mb-1.5 flex flex-wrap items-center justify-between gap-x-3 text-sm">
                <label className="font-medium" htmlFor={name}>
                  {label}
                </label>
                {!register && name === 'password' && (
                  <Link className={linkClass} to="/forgot-password">
                    Forgot password?
                  </Link>
                )}
              </div>
              <input
                {...input}
                autoComplete={
                  name === 'password'
                    ? register
                      ? 'new-password'
                      : 'current-password'
                    : 'autoComplete' in input
                      ? input.autoComplete
                      : undefined
                }
                id={name}
                name={name}
                required
                aria-invalid={Boolean(message)}
                aria-describedby={description || undefined}
                className={fieldClass}
              />
              {message && (
                <p className="mt-1 text-sm text-red-300" id={name + '-error'} role="alert">
                  {message}
                </p>
              )}
            </div>
          )
        })}
        {error && (
          <p className="text-sm text-red-300" role="alert">
            {error}
          </p>
        )}
        <div className="flex flex-wrap items-center justify-between gap-3">
          <Link className={linkClass + ' text-sm'} to={register ? '/login' : '/register'}>
            {register ? 'Sign In to an Existing Guild' : 'Create a Guild'}
          </Link>
          <button className={buttonClass + ' ms-auto'} disabled={submitting}>
            {submitting ? 'Please wait…' : register ? 'Create Guild' : 'Sign In'}
          </button>
        </div>
      </form>
    </section>
  )

  if (register) return authCard

  return (
    <div className="sign-in-layout">
      {authCard}
      <aside className="auth-card sign-in-news" aria-labelledby="guild-news">
        <div className="page-parchment space-y-4">
          <div>
            <h2 id="guild-news" className="panel-heading text-2xl">
              Guild News
            </h2>
            <h3 className="mt-3 font-serif text-lg font-semibold">Welcome, Guildmasters</h3>
            <p>
              In this single-player adventure, you run your own guild. Recruit adventurers, equip them, and send them on
              quests and dungeon raids. Read their battle journals when they return and use their rewards to grow your
              Guild Hall.
            </p>
          </div>
          <div>
            <h3 className="font-serif text-lg font-semibold">Early days</h3>
            <p>
              The game is still in early development. Some features are still being built, and quests, rewards, and
              combat may change as the game grows.
            </p>
          </div>
          <div>
            <h3 className="font-serif text-lg font-semibold">On the horizon</h3>
            <p>
              The Siege of the Iron Crown is a planned endgame raid where several parties will fight together. It’s
              still being designed and isn’t playable yet.
            </p>
          </div>
          <div className="border-t border-[var(--line)] pt-3 text-sm">
            <h3 className="font-semibold">About the title</h3>
            <p>
              “The Iron Guild” is a working title. We claim no trademark rights in the name. Any resemblance to an
              existing title or brand is coincidental.
            </p>
          </div>
        </div>
      </aside>
    </div>
  )
}
