import { AlertIcon, RefreshIcon } from './Icons'

export default function ErrorBanner({ message, onRetry }) {
  return (
    <div
      className="flex flex-wrap items-center gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"
      role="alert"
    >
      <AlertIcon className="h-5 w-5 shrink-0" />
      <p className="flex-1 font-medium">{message}</p>
      {onRetry && (
        <button
          type="button"
          onClick={onRetry}
          className="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
        >
          <RefreshIcon className="h-3.5 w-3.5" />
          Retry
        </button>
      )}
    </div>
  )
}
