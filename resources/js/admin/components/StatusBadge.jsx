const STATUS_STYLES = {
  pending: 'bg-amber-50 text-amber-700 ring-amber-600/20',
  confirmed: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
  completed: 'bg-sky-50 text-sky-700 ring-sky-600/20',
  cancelled: 'bg-rose-50 text-rose-700 ring-rose-600/20',
}

const STATUS_DOTS = {
  pending: 'bg-amber-500',
  confirmed: 'bg-emerald-500',
  completed: 'bg-sky-500',
  cancelled: 'bg-rose-500',
}

export default function StatusBadge({ status, label }) {
  const style = STATUS_STYLES[status] || 'bg-stone-100 text-stone-600 ring-stone-500/20'
  const dot = STATUS_DOTS[status] || 'bg-stone-400'

  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${style}`}
    >
      <span className={`h-1.5 w-1.5 rounded-full ${dot}`} />
      {label || status}
    </span>
  )
}
