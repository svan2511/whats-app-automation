import { statusActionsFor } from '../lib/bookings'

const TONE_STYLES = {
  primary: 'bg-stone-900 text-white hover:bg-stone-700',
  danger: 'border border-stone-200 bg-white text-rose-600 hover:border-rose-200 hover:bg-rose-50',
}

export default function BookingActions({ booking, isUpdating, onStatusChange }) {
  const actions = statusActionsFor(booking.status)

  if (actions.length === 0) {
    return <span className="text-xs text-stone-400">—</span>
  }

  return (
    <div className="flex items-center gap-1.5">
      {actions.map((action) => (
        <button
          key={action.status}
          type="button"
          disabled={isUpdating}
          onClick={() => onStatusChange(booking, action.status)}
          className={`rounded-lg px-2.5 py-1.5 text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-50 ${
            TONE_STYLES[action.tone] || TONE_STYLES.primary
          }`}
        >
          {isUpdating ? 'Updating…' : action.label}
        </button>
      ))}
    </div>
  )
}
