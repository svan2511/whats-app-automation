import { useCallback, useEffect, useState } from 'react'
import AppLink from '../components/AppLink'
import BookingActions from '../components/BookingActions'
import ErrorBanner from '../components/ErrorBanner'
import StatusBadge from '../components/StatusBadge'
import { CalendarIcon, ClockIcon, RefreshIcon, RupeeIcon, SparklesIcon } from '../components/Icons'
import { adminApi, getErrorMessage } from '../lib/api'
import { changeBookingStatus } from '../lib/bookings'
import { secondaryButtonClass } from '../lib/styles'

const STAT_CARDS = [
  {
    key: 'todays_bookings',
    label: "Today's Bookings",
    icon: CalendarIcon,
    accent: 'bg-rose-50 text-rose-600',
    hint: (stats) => `${stats.total_bookings} bookings all time`,
  },
  {
    key: 'pending_bookings',
    label: 'Pending',
    icon: ClockIcon,
    accent: 'bg-amber-50 text-amber-600',
    hint: (stats) => `${stats.confirmed_bookings} confirmed`,
  },
  {
    key: 'total_revenue_formatted',
    label: 'Total Revenue',
    icon: RupeeIcon,
    accent: 'bg-emerald-50 text-emerald-600',
    hint: () => 'From confirmed & completed bookings',
  },
  {
    key: 'total_services',
    label: 'Services',
    icon: SparklesIcon,
    accent: 'bg-sky-50 text-sky-600',
    hint: (stats) => `${stats.active_services} active`,
  },
]

const STATUS_SUMMARY = [
  { status: 'pending', label: 'Pending' },
  { status: 'confirmed', label: 'Confirmed' },
  { status: 'completed', label: 'Completed' },
  { status: 'cancelled', label: 'Cancelled' },
]

export default function DashboardPage({ notify }) {
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [updatingId, setUpdatingId] = useState(null)

  const loadDashboard = useCallback(async () => {
    try {
      const result = await adminApi.getDashboard()
      setData(result)
      setError(null)
    } catch (err) {
      setError(getErrorMessage(err))
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadDashboard()
  }, [loadDashboard])

  const handleRefresh = () => {
    setLoading(true)
    setError(null)
    loadDashboard()
  }

  const handleStatusChange = async (booking, status) => {
    setUpdatingId(booking.id)

    try {
      const result = await changeBookingStatus(booking, status)
      notify('success', result.message)
      await loadDashboard()
    } catch (err) {
      notify('error', getErrorMessage(err))
    } finally {
      setUpdatingId(null)
    }
  }

  if (loading && !data) {
    return (
      <div className="mx-auto max-w-6xl space-y-6">
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {[0, 1, 2, 3].map((item) => (
            <div
              key={item}
              className="h-[124px] animate-pulse rounded-2xl border border-stone-200/80 bg-white"
            />
          ))}
        </div>
        <div className="h-80 animate-pulse rounded-2xl border border-stone-200/80 bg-white" />
      </div>
    )
  }

  if (error && !data) {
    return (
      <div className="mx-auto max-w-6xl">
        <ErrorBanner message={error} onRetry={handleRefresh} />
      </div>
    )
  }

  if (!data) {
    return null
  }

  const { stats } = data
  const recentBookings = data.recent_bookings?.data ?? []
  const statusCounts = {
    pending: stats.pending_bookings,
    confirmed: stats.confirmed_bookings,
    completed: stats.completed_bookings,
    cancelled: stats.cancelled_bookings,
  }

  return (
    <div className="mx-auto max-w-6xl space-y-6">
      {error && <ErrorBanner message={error} onRetry={handleRefresh} />}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2">
          {STATUS_SUMMARY.map((item) => (
            <StatusBadge
              key={item.status}
              status={item.status}
              label={`${statusCounts[item.status] ?? 0} ${item.label}`}
            />
          ))}
        </div>
        <button
          type="button"
          onClick={handleRefresh}
          disabled={loading}
          className={secondaryButtonClass}
        >
          <RefreshIcon className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} />
          Refresh
        </button>
      </div>

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {STAT_CARDS.map((card) => {
          const Icon = card.icon

          return (
            <div
              key={card.key}
              className="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm"
            >
              <div className="flex items-start justify-between gap-3">
                <div>
                  <p className="text-sm font-medium text-stone-500">{card.label}</p>
                  <p className="mt-2 text-2xl font-semibold tracking-tight text-stone-900">
                    {stats[card.key]}
                  </p>
                </div>
                <span
                  className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${card.accent}`}
                >
                  <Icon className="h-5 w-5" />
                </span>
              </div>
              <p className="mt-3 text-xs text-stone-400">{card.hint(stats)}</p>
            </div>
          )
        })}
      </div>

      <section className="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-4 sm:px-6">
          <div>
            <h2 className="text-sm font-semibold text-stone-900">Recent Bookings</h2>
            <p className="mt-0.5 text-xs text-stone-500">
              The latest {recentBookings.length}{' '}
              {recentBookings.length === 1 ? 'booking' : 'bookings'} created via WhatsApp.
            </p>
          </div>
          <AppLink
            to="bookings"
            className="text-sm font-semibold text-rose-600 transition hover:text-rose-700"
          >
            View all bookings →
          </AppLink>
        </div>

        {recentBookings.length === 0 ? (
          <div className="px-6 py-14 text-center">
            <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-rose-50 text-rose-500">
              <CalendarIcon className="h-5 w-5" />
            </div>
            <p className="mt-4 text-sm font-semibold text-stone-800">No bookings yet</p>
            <p className="mt-1 text-sm text-stone-500">
              New bookings from your WhatsApp bot will show up here.
            </p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[860px] text-left text-sm">
              <thead>
                <tr className="border-b border-stone-100 text-xs font-semibold uppercase tracking-wider text-stone-400">
                  <th className="px-5 py-3 sm:px-6">Booking</th>
                  <th className="px-4 py-3">Customer</th>
                  <th className="px-4 py-3">Service</th>
                  <th className="px-4 py-3">Schedule</th>
                  <th className="px-4 py-3">Amount</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-5 py-3 text-right sm:px-6">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-stone-100">
                {recentBookings.map((booking) => (
                  <tr key={booking.id} className="transition hover:bg-stone-50/70">
                    <td className="whitespace-nowrap px-5 py-3.5 font-semibold text-stone-900 sm:px-6">
                      {booking.booking_code}
                    </td>
                    <td className="px-4 py-3.5">
                      <p className="font-medium text-stone-800">
                        {booking.customer?.name || 'Unnamed customer'}
                      </p>
                      <p className="text-xs text-stone-500">{booking.customer?.phone || '—'}</p>
                    </td>
                    <td className="px-4 py-3.5">
                      <p className="font-medium text-stone-800">{booking.service?.name || '—'}</p>
                      <p className="text-xs text-stone-500">{booking.service?.category || '—'}</p>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3.5">
                      <p className="font-medium text-stone-800">
                        {booking.booking_date_formatted || booking.booking_date || '—'}
                      </p>
                      <p className="text-xs text-stone-500">
                        {booking.booking_time_formatted || booking.booking_time || '—'}
                      </p>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3.5 font-medium text-stone-800">
                      {booking.price_formatted || '—'}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3.5">
                      <StatusBadge status={booking.status} label={booking.status_label} />
                    </td>
                    <td className="whitespace-nowrap px-5 py-3.5 text-right sm:px-6">
                      <div className="flex justify-end">
                        <BookingActions
                          booking={booking}
                          isUpdating={updatingId === booking.id}
                          onStatusChange={handleStatusChange}
                        />
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  )
}
