import { useState } from 'react'
import ErrorBanner from '../components/ErrorBanner'
import { SparklesIcon } from '../components/Icons'
import { adminApi, getErrorMessage } from '../lib/api'
import { adminPath } from '../lib/router'
import { inputClass, primaryButtonClass } from '../lib/styles'

export default function LoginPage() {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [remember, setRemember] = useState(false)
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  const handleSubmit = async (event) => {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      await adminApi.login({ email, password, remember })
      window.location.assign(adminPath('dashboard'))
    } catch (err) {
      setError(getErrorMessage(err))
      setSubmitting(false)
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-stone-950 px-4 py-10">
      <div className="w-full max-w-md">
        <div className="mb-8 flex flex-col items-center text-center">
          <span className="flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-rose-400 to-rose-600 text-white shadow-lg shadow-rose-900/40">
            <SparklesIcon className="h-7 w-7" />
          </span>
          <h1 className="mt-5 text-2xl font-semibold tracking-tight text-white">
            Amarpali Beauty Studio
          </h1>
          <p className="mt-1 text-sm text-stone-400">Admin Panel</p>
        </div>

        <div className="rounded-2xl border border-white/10 bg-white p-6 shadow-2xl shadow-black/30 sm:p-8">
          <h2 className="text-lg font-semibold tracking-tight text-stone-900">Welcome back</h2>
          <p className="mt-1 text-sm text-stone-500">
            Sign in to manage bookings, services and your studio dashboard.
          </p>

          {error && (
            <div className="mt-5">
              <ErrorBanner message={error} />
            </div>
          )}

          <form onSubmit={handleSubmit} className="mt-6 space-y-4">
            <div>
              <label
                htmlFor="email"
                className="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-stone-500"
              >
                Email
              </label>
              <input
                id="email"
                name="email"
                type="email"
                autoComplete="username"
                required
                autoFocus
                value={email}
                onChange={(event) => setEmail(event.target.value)}
                placeholder="you@example.com"
                className={inputClass}
              />
            </div>

            <div>
              <label
                htmlFor="password"
                className="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-stone-500"
              >
                Password
              </label>
              <input
                id="password"
                name="password"
                type="password"
                autoComplete="current-password"
                required
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                placeholder="••••••••"
                className={inputClass}
              />
            </div>

            <label className="flex items-center gap-2 text-sm text-stone-600">
              <input
                type="checkbox"
                checked={remember}
                onChange={(event) => setRemember(event.target.checked)}
                className="h-4 w-4 rounded border-stone-300 accent-rose-600"
              />
              Remember me on this device
            </label>

            <button
              type="submit"
              disabled={submitting}
              className={`${primaryButtonClass} w-full justify-center py-2.5`}
            >
              {submitting ? 'Signing in…' : 'Sign in'}
            </button>
          </form>
        </div>

        <p className="mt-6 text-center text-xs text-stone-500">
          WhatsApp Booking Bot · Amarpali Beauty Studio
        </p>
      </div>
    </div>
  )
}
