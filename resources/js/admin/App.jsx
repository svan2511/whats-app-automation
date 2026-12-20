import { useCallback, useEffect, useState } from 'react'
import AppLink from './components/AppLink'
import Toast from './components/Toast'
import {
  BookingsIcon,
  CalendarIcon,
  CloseIcon,
  DashboardIcon,
  MenuIcon,
  ServicesIcon,
  SparklesIcon,
} from './components/Icons'
import { adminPath, routeFromLocation } from './lib/router'
import DashboardPage from './pages/DashboardPage'
import BookingsPage from './pages/BookingsPage'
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
  const [route, setRoute] = useState(routeFromLocation)
  const [sidebarOpen, setSidebarOpen] = useState(false)
  const [toast, setToast] = useState(null)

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

  const current = NAV_ITEMS.find((item) => item.id === route) ?? NAV_ITEMS[0]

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
          {NAV_ITEMS.map((item) => {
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

        <div className="m-4 rounded-xl border border-white/10 bg-white/5 p-4">
          <p className="text-xs font-semibold text-stone-200">WhatsApp Booking Bot</p>
          <p className="mt-1 text-xs leading-5 text-stone-400">
            Customers book through WhatsApp. Confirmed appointments show up here automatically.
          </p>
        </div>

        <p className="px-5 pb-5 text-[11px] text-stone-500">Admin Panel · Demo</p>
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
          {route === 'services' && <ServicesPage notify={notify} />}
          {route === 'dashboard' && <DashboardPage notify={notify} />}
        </main>
      </div>

      <Toast toast={toast} onClose={closeToast} />
    </div>
  )
}
