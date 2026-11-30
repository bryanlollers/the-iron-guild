import { GuildPageHeader } from '../../shared/layouts/GuildPage'
import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { accountApi, type Session } from './accountApi'
import { ApiError } from '../../shared/api/api'
import { buttonClass, fieldClass, linkClass } from '../../shared/components/guildUi'
import { GuildNews } from './GuildNews'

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
      <GuildNews />
    </div>
  )
}
