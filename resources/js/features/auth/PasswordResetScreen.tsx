import { useState, type FormEvent } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { ApiError, messageFor } from '../../shared/api/api'
import { buttonClass, fieldClass, linkClass } from '../../shared/components/guildUi'
import { GuildPageHeader } from '../../shared/layouts/GuildPage'
import { accountApi } from './accountApi'

export function PasswordResetScreen() {
  const { token } = useParams()
  const [search] = useSearchParams()
  const [submitting, setSubmitting] = useState(false)
  const [complete, setComplete] = useState(false)
  const [error, setError] = useState('')
  const [invalidLink, setInvalidLink] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (submitting) return

    const data = new FormData(event.currentTarget)
    const value = (name: string) => String(data.get(name) ?? '')
    setSubmitting(true)
    setError('')
    setInvalidLink(false)

    try {
      if (token) {
        await accountApi.resetPassword({
          token,
          email: value('email'),
          password: value('password'),
          password_confirmation: value('password_confirmation'),
        })
      } else {
        await accountApi.forgotPassword(value('email'))
      }
      setComplete(true)
    } catch (failure) {
      setError(
        failure instanceof ApiError && failure.status === 429
          ? 'Too many attempts. Wait a minute and try again.'
          : messageFor(failure),
      )
      setInvalidLink(failure instanceof ApiError && Boolean(failure.fields.token))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <section className="auth-card">
      <GuildPageHeader title={token ? 'Reset Password' : 'Forgot Password'} art="login" />
      <div className="page-parchment space-y-4">
        {complete ? (
          <p role="status">
            {token
              ? 'Your password was reset. Sign in with your new password.'
              : 'If an account matches that email address, you’ll receive a password reset link.'}
          </p>
        ) : (
          <form className="space-y-4" onSubmit={submit}>
            <p>
              {token
                ? 'Choose a new password for your account.'
                : 'Enter your account email to request a password reset link.'}
            </p>
            <div>
              <label className="mb-1.5 block text-sm font-medium" htmlFor="email">
                Email address
              </label>
              <input
                className={fieldClass}
                id="email"
                name="email"
                type="email"
                autoComplete="email"
                defaultValue={search.get('email') ?? ''}
                maxLength={255}
                required
              />
            </div>
            {token && (
              <>
                <div>
                  <label className="mb-1.5 block text-sm font-medium" htmlFor="password">
                    New password
                  </label>
                  <input
                    className={fieldClass}
                    id="password"
                    name="password"
                    type="password"
                    autoComplete="new-password"
                    required
                  />
                </div>
                <div>
                  <label className="mb-1.5 block text-sm font-medium" htmlFor="password_confirmation">
                    Confirm new password
                  </label>
                  <input
                    className={fieldClass}
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    autoComplete="new-password"
                    required
                  />
                </div>
              </>
            )}
            {error && (
              <p className="text-sm text-red-300" role="alert">
                {error}
              </p>
            )}
            {invalidLink && (
              <Link className={linkClass + ' block text-sm'} to="/forgot-password" replace>
                Request a new link
              </Link>
            )}
            <button className={buttonClass} disabled={submitting}>
              {submitting ? 'Please wait…' : token ? 'Reset Password' : 'Send Reset Link'}
            </button>
          </form>
        )}
        <Link className={linkClass + ' block text-sm'} to="/login" replace={Boolean(token)}>
          Back to Sign In
        </Link>
      </div>
    </section>
  )
}
