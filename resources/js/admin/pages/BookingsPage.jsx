import { Fragment, useCallback, useEffect, useState } from 'react'
import BookingActions from '../components/BookingActions'
import ErrorBanner from '../components/ErrorBanner'
import StatusBadge from '../components/StatusBadge'
import { RefreshIcon, SearchIcon } from '../components/Icons'
import { adminApi, getErrorMessage } from '../lib/api'
import { changeBookingStatus } from '../lib/bookings'
import { inputClass, secondaryButtonClass } from '../lib/styles'

const STATUS_OPTIONS = [
  { value: '', label: 'All statuses' },
  { value: 'pending', label: 'Pending' },
  { value: 'confirmed', label: 'Confirmed' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
]

const FILTER_LABEL_CLASS =
  'mb-1.5 block text-xs font-semibold uppercase tracking-wider text-stone-400'

function visiblePages(currentPage, lastPage) {
  const pages = []

  for (let pageNumber = 1; pageNumber <= lastPage; pageNumber += 1) {
    if (
      pageNumber === 1 ||
      pageNumber === lastPage ||
      Math.abs(pageNumber - currentPage) <= 1
    ) {
      pages.push(pageNumber)
    }
  }

  return pages
}

export default function BookingsPage({ notify }) {
  const [searchInput, setSearchInput] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('')
  const [dateFilter, setDateFilter] = useState('')
  const [page, setPage] = useState(1)
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [updatingId, setUpdatingId] = useState(null)

  useEffect(() => {
    const nextSearch = searchInput.trim()

    if (nextSearch === debouncedSearch) {
      return undefined
    }

    const timer = setTimeout(() => {
      setLoading(true)
      setDebouncedSearch(nextSearch)
      setPage(1)
    }, 350)

    return () => clearTimeout(timer)
  }, [searchInput, debouncedSearch])

  const fetchBookings = useCallback(
    async (signal) => {
      try {
        const result = await adminApi.getBookings(
          {
            status: statusFilter,
            date: dateFilter,
            search: debouncedSearch,
            page,
          },
          signal,
        )
        setData(result)
        setError(null)
      } catch (err) {
        if (err.name !== 'AbortError') {
          setError(getErrorMessage(err))
        }
      } finally {
        if (!signal?.aborted) {
          setLoading(false)
        }
      }
    },
    [statusFilter, dateFilter, debouncedSearch, page],
  )

  useEffect(() => {
    const controller = new AbortController()
    fetchBookings(controller.signal)
    return () => controller.abort()
  }, [fetchBookings])

  const hasActiveFilters = searchInput.trim() !== '' || statusFilter !== '' || dateFilter !== ''

  const resetFilters = () => {
    if (debouncedSearch !== '' || statusFilter !== '' || dateFilter !== '' || page !== 1) {
      setLoading(true)
    }

    setSearchInput('')
    setDebouncedSearch('')
    setStatusFilter('')
    setDateFilter('')
    setPage(1)
  }

  const handleRefresh = () => {
    setLoading(true)
    setError(null)
    fetchBookings()
  }

  const goToPage = (nextPage) => {
    if (nextPage === page) {
      return
    }

    setLoading(true)
    setPage(nextPage)
  }

  const handleStatusChange = async (booking, status) => {
    setUpdatingId(booking.id)

    try {
      const result = await changeBookingStatus(booking, status)
      notify('success', result.message)
      setLoading(true)
      await fetchBookings()
    } catch (err) {
      notify('error', getErrorMessage(err))
    } finally {
      setUpdatingId(null)
    }
  }

  const bookings = data?.data ?? []
  const meta = data?.meta ?? { current_page: 1, last_page: 1, from: 0, to: 0, total: 0 }
  const pages = visiblePages(page, meta.last_page)

  return (
    <div className="mx-auto max-w-6xl space-y-5">
      <div className="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-sm">
        <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_180px_180px_auto] md:items-end">
          <label className="block">
            <span className={FILTER_LABEL_CLASS}>Search</span>
            <span className="relative block">
              <SearchIcon className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" />
              <input
                type="search"
                value={searchInput}
                onChange={(event) => setSearchInput(event.target.value)}
                placeholder="Code, customer, phone or service"
                className={`${inputClass} pl-9`}
              />
            </span>
          </label>

          <label className="block">
            <span className={FILTER_LABEL_CLASS}>Status</span>
            <select
              value={statusFilter}
              onChange={(event) => {
                setLoading(true)
                setStatusFilter(event.target.value)
                setPage(1)
              }}
              className={inputClass}
            >
              {STATUS_OPTIONS.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </label>

          <label className="block">
            <span className={FILTER_LABEL_CLASS}>Date</span>
            <input
              type="date"
              value={dateFilter}
              onChange={(event) => {
                setLoading(true)
                setDateFilter(event.target.value)
                setPage(1)
              }}
              className={inputClass}
            />
          </label>

          <button
            type="button"
            onClick={resetFilters}
            disabled={!hasActiveFilters}
            className={`${secondaryButtonClass} justify-center`}
          >
            Reset
          </button>
        </div>
      </div>

      {error && <ErrorBanner message={error} onRetry={handleRefresh} />}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-stone-500">
          {data ? (
            <>
              <span className="font-semibold text-stone-800">{meta.total}</span>{' '}
              {meta.total === 1 ? 'booking' : 'bookings'}
              {hasActiveFilters ? ' matching your filters' : ''}
            </>
          ) : (
            'Loading bookings…'
          )}
        </p>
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

      {!(error && !data) && (
      <section className="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-sm">
        {loading && !data ? (
          <div className="space-y-3 p-5 sm:p-6">
            {[0, 1, 2, 3, 4, 5].map((item) => (
              <div key={item} className="h-11 animate-pulse rounded-lg bg-stone-100" />
            ))}
          </div>
        ) : bookings.length === 0 ? (
          <div className="px-6 py-14 text-center">
            <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-stone-100 text-stone-400">
              <SearchIcon className="h-5 w-5" />
            </div>
            <p className="mt-4 text-sm font-semibold text-stone-800">No bookings found</p>
            <p className="mt-1 text-sm text-stone-500">
              {hasActiveFilters
                ? 'Try adjusting or clearing your filters.'
                : 'Bookings will appear here as customers chat with your WhatsApp bot.'}
            </p>
            {hasActiveFilters && (
              <button
                type="button"
                onClick={resetFilters}
                className={`${secondaryButtonClass} mt-4`}
              >
                Clear filters
              </button>
            )}
          </div>
        ) : (
          <>
            <div className={`overflow-x-auto transition-opacity ${loading ? 'opacity-60' : ''}`}>
              <table className="w-full min-w-[960px] text-left text-sm">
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
                  {bookings.map((booking) => (
                    <tr key={booking.id} className="transition hover:bg-stone-50/70">
                      <td className="whitespace-nowrap px-5 py-3.5 sm:px-6">
                        <p className="font-semibold text-stone-900">{booking.booking_code}</p>
                        {booking.reminder_sent && (
                          <p className="text-xs text-stone-400">Reminder sent</p>
                        )}
                      </td>
                      <td className="px-4 py-3.5">
                        <p className="font-medium text-stone-800">
                          {booking.customer?.name || 'Unnamed customer'}
                        </p>
                        <p className="text-xs text-stone-500">{booking.customer?.phone || '—'}</p>
                      </td>
                      <td className="px-4 py-3.5">
                        <p className="font-medium text-stone-800">{booking.service?.name || '—'}</p>
                        <p className="text-xs text-stone-500">
                          {booking.service?.category || '—'}
                          {booking.service?.duration_minutes
                            ? ` · ${booking.service.duration_minutes} min`
                            : ''}
                        </p>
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

            {meta.last_page > 1 && (
              <div className="flex flex-wrap items-center justify-between gap-3 border-t border-stone-100 px-5 py-4 sm:px-6">
                <p className="text-xs text-stone-500">
                  Showing <span className="font-semibold text-stone-700">{meta.from}</span>–
                  <span className="font-semibold text-stone-700">{meta.to}</span> of{' '}
                  <span className="font-semibold text-stone-700">{meta.total}</span> bookings
                </p>
                <div className="flex items-center gap-1.5">
                  <button
                    type="button"
                    onClick={() => goToPage(Math.max(1, page - 1))}
                    disabled={page <= 1 || loading}
                    className={secondaryButtonClass}
                  >
                    Previous
                  </button>
                  {pages.map((pageNumber, index) => (
                    <Fragment key={pageNumber}>
                      {index > 0 && pageNumber - pages[index - 1] > 1 && (
                        <span className="px-1 text-xs text-stone-400">…</span>
                      )}
                      <button
                        type="button"
                        onClick={() => goToPage(pageNumber)}
                        disabled={loading}
                        aria-current={pageNumber === page ? 'page' : undefined}
                        className={
                          pageNumber === page
                            ? 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg bg-stone-900 px-2 text-sm font-semibold text-white'
                            : secondaryButtonClass
                        }
                      >
                        {pageNumber}
                      </button>
                    </Fragment>
                  ))}
                  <button
                    type="button"
                    onClick={() => goToPage(Math.min(meta.last_page, page + 1))}
                    disabled={page >= meta.last_page || loading}
                    className={secondaryButtonClass}
                  >
                    Next
                  </button>
                </div>
              </div>
            )}
          </>
        )}
      </section>
      )}
    </div>
  )
}
