import { useCallback, useEffect, useState } from 'react'
import AppLink from './components/AppLink'
import ErrorBanner from './components/ErrorBanner'
import Toast from './components/Toast'
import {
  BookingsIcon,
  CalendarIcon,
  CloseIcon,
  DashboardIcon,
  MenuIcon,
  PowerIcon,
  ServicesIcon,
  SparklesIcon,
} from './components/Icons'
import { adminApi, getErrorMessage } from './lib/api'
import { LOGIN_PATH, adminPath, isDirectBookingMode, isLoginPath, routeFromLocation } from './lib/router'
import { primaryButtonClass, secondaryButtonClass } from './lib/styles'
import DashboardPage from './pages/DashboardPage'
import BookingsPage from './pages/BookingsPage'
import LoginPage from './pages/LoginPage'
import ServicesPage from './pages/ServicesPage'

const NAV_ITEMS = [
  {
    id: 'dashboard',
    label: 'Dashboard',
    description: 'Overview of bookings, revenue and recent activity.',
    icon: DashboardIcon,
  },
  {
    id: 'bookings',
    label: 'Bookings',
    description: 'Review appointments and update their status.',
    icon: BookingsIcon,
  },
  {
    id: 'services',
    label: 'Services',
    description: 'Manage your menu, prices and availability.',
    icon: ServicesIcon,
  },
]

const TODAY_LABEL = new Date().toLocaleDateString('en-IN', {
  weekday: 'short',
  day: 'numeric',
  month: 'short',
  year: 'numeric',
})

export default function App() {
  if (isLoginPath()) {
    return <LoginPage />
  }

  return <AdminApp />
}

function AdminApp() {
  const [route, setRoute] = useState(routeFromLocation)
  const [sidebarOpen, setSidebarOpen] = useState(false)
  const [toast, setToast] = useState(null)
  const [user, setUser] = useState(null)
  const [checkingSession, setCheckingSession] = useState(true)
  const [sessionError, setSessionError] = useState(null)
  const [loggingOut, setLoggingOut] = useState(false)

  useEffect(() => {
    let cancelled = false

    adminApi
      .getMe()
      .then((data) => {
        if (!cancelled) {
          setUser(data.user)
        }
      })
      .catch((err) => {
        if (cancelled) {
          return
        }

        if (err.status === 401) {
          window.location.replace(LOGIN_PATH)
          return
        }

        setSessionError(getErrorMessage(err))
      })
      .finally(() => {
        if (!cancelled) {
          setCheckingSession(false)
        }
      })

    return () => {
      cancelled = true
    }
  }, [])

  useEffect(() => {
    const expectedPath = adminPath(routeFromLocation())

    if (window.location.pathname !== expectedPath) {
      window.history.replaceState(null, '', expectedPath)
    }

    const handlePopState = () => {
      setRoute(routeFromLocation())
      setSidebarOpen(false)
    }

    window.addEventListener('popstate', handlePopState)
    return () => window.removeEventListener('popstate', handlePopState)
  }, [])

  const closeToast = useCallback(() => setToast(null), [])

  const notify = useCallback((type, message) => {
    setToast({ id: `${Date.now()}-${Math.random()}`, type, message })
  }, [])

  const handleLogout = async () => {
    setLoggingOut(true)

    try {
      await adminApi.logout()
    } catch {
      // Ignore errors and always send the user back to the login page.
    } finally {
      window.location.assign(LOGIN_PATH)
    }
  }

  if (checkingSession) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-stone-950">
        <div className="flex flex-col items-center gap-3 text-stone-300">
          <span className="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-rose-400 to-rose-600 text-white shadow-lg shadow-rose-900/40">
            <SparklesIcon className="h-6 w-6" />
          </span>
          <p className="text-sm font-medium text-stone-400">Checking your session…</p>
        </div>
      </div>
    )
  }

  if (!user) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-stone-50 px-4">
        <div className="w-full max-w-md space-y-4">
          <ErrorBanner message={sessionError || 'Unable to load your session.'} />
          <div className="flex justify-center gap-3">
            <button
              type="button"
              onClick={() => window.location.reload()}
              className={primaryButtonClass}
            >
              Try again
            </button>
            <a href={LOGIN_PATH} className={secondaryButtonClass}>
              Go to login
            </a>
          </div>
        </div>
      </div>
    )
  }

  const navItems = isDirectBookingMode()
    ? NAV_ITEMS.filter((item) => item.id !== 'services')
    : NAV_ITEMS
  const current = navItems.find((item) => item.id === route) ?? navItems[0]

  return (
    <div className="min-h-screen bg-stone-50 text-stone-800 lg:flex">
      {sidebarOpen && (
        <button
          type="button"
          aria-label="Close navigation"
          onClick={() => setSidebarOpen(false)}
          className="fixed inset-0 z-30 bg-stone-900/50 backdrop-blur-sm lg:hidden"
        />
      )}

      <aside
        className={`fixed inset-y-0 left-0 z-40 flex w-64 flex-col overflow-y-auto bg-stone-900 text-stone-300 transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:shrink-0 lg:translate-x-0 ${
          sidebarOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="flex items-center justify-between px-5 pb-6 pt-6">
          <AppLink to="dashboard" className="flex items-center gap-3">
            <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-rose-400 to-rose-600 text-white shadow-lg shadow-rose-900/30">
              <SparklesIcon className="h-5 w-5" />
            </span>
            <span>
              <span className="block text-base font-semibold tracking-tight text-white">
                Amarpali
              </span>
              <span className="block text-[11px] font-medium uppercase tracking-[0.18em] text-rose-300/80">
                Beauty Studio
              </span>
            </span>
          </AppLink>
          <button
            type="button"
            onClick={() => setSidebarOpen(false)}
            className="rounded-lg p-1.5 text-stone-400 transition hover:bg-white/10 hover:text-white lg:hidden"
            aria-label="Close navigation"
          >
            <CloseIcon className="h-5 w-5" />
          </button>
        </div>

        <nav className="flex-1 space-y-1 px-3" aria-label="Main navigation">
          <p className="px-3 pb-2 text-[11px] font-semibold uppercase tracking-wider text-stone-500">
            Menu
          </p>
          {navItems.map((item) => {
            const Icon = item.icon
            const active = item.id === route

            return (
              <AppLink
                key={item.id}
                to={item.id}
                aria-current={active ? 'page' : undefined}
                className={`flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition ${
                  active
                    ? 'bg-white/10 text-white shadow-sm'
                    : 'text-stone-400 hover:bg-white/5 hover:text-stone-100'
                }`}
              >
                <Icon className={`h-5 w-5 ${active ? 'text-rose-300' : 'text-stone-500'}`} />
                {item.label}
              </AppLink>
            )
          })}
        </nav>

        <div className="mx-4 mb-3 rounded-xl border border-white/10 bg-white/5 p-4">
          <p className="text-xs font-semibold text-stone-200">WhatsApp Booking Bot</p>
          <p className="mt-1 text-xs leading-5 text-stone-400">
            Customers book through WhatsApp. Confirmed appointments show up here automatically.
          </p>
        </div>

        <div className="mx-4 mb-4 rounded-xl border border-white/10 bg-white/5 p-4">
          <p className="truncate text-xs font-semibold text-stone-100">{user.name}</p>
          <p className="truncate text-xs text-stone-400">{user.email}</p>
          <button
            type="button"
            onClick={handleLogout}
            disabled={loggingOut}
            className="mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-white/10 bg-white/5 px-3 py-2 text-xs font-medium text-stone-200 transition hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-50"
          >
            <PowerIcon className="h-3.5 w-3.5" />
            {loggingOut ? 'Signing out…' : 'Sign out'}
          </button>
        </div>

        <p className="px-5 pb-5 text-[11px] text-stone-500">Admin Panel</p>
      </aside>

      <div className="min-w-0 flex-1">
        <header className="sticky top-0 z-20 border-b border-stone-200/80 bg-stone-50/85 backdrop-blur">
          <div className="flex items-center gap-3 px-4 py-4 sm:px-6 lg:px-8">
            <button
              type="button"
              onClick={() => setSidebarOpen(true)}
              className="rounded-lg border border-stone-200 bg-white p-2 text-stone-600 shadow-sm transition hover:bg-stone-100 lg:hidden"
              aria-label="Open navigation"
            >
              <MenuIcon className="h-5 w-5" />
            </button>
            <div className="min-w-0 flex-1">
              <h1 className="truncate text-lg font-semibold tracking-tight text-stone-900 sm:text-xl">
                {current.label}
              </h1>
              <p className="hidden truncate text-sm text-stone-500 sm:block">
                {current.description}
              </p>
            </div>
            <span className="hidden items-center gap-1.5 rounded-full border border-stone-200 bg-white px-3 py-1.5 text-xs font-medium text-stone-600 shadow-sm md:inline-flex">
              <CalendarIcon className="h-4 w-4 text-rose-500" />
              {TODAY_LABEL}
            </span>
          </div>
        </header>

        <main className="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
          {route === 'bookings' && <BookingsPage notify={notify} />}
          {route === 'services' && !isDirectBookingMode() && <ServicesPage notify={notify} />}
          {route === 'dashboard' && <DashboardPage notify={notify} />}
        </main>
      </div>

      <Toast toast={toast} onClose={closeToast} />
    </div>
  )
}
