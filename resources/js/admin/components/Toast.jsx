import { useEffect } from 'react'
import { AlertIcon, CheckIcon, CloseIcon } from './Icons'

const TOAST_STYLES = {
  success: 'border-emerald-200 bg-emerald-50 text-emerald-800',
  error: 'border-rose-200 bg-rose-50 text-rose-800',
  info: 'border-stone-200 bg-white text-stone-800',
}

const TOAST_ICON_STYLES = {
  success: 'bg-emerald-100 text-emerald-600',
  error: 'bg-rose-100 text-rose-600',
  info: 'bg-stone-100 text-stone-600',
}

export default function Toast({ toast, onClose }) {
  useEffect(() => {
    if (!toast) {
      return undefined
    }

    const timer = setTimeout(onClose, 4500)
    return () => clearTimeout(timer)
  }, [toast, onClose])

  if (!toast) {
    return null
  }

  const type = toast.type || 'success'
  const style = TOAST_STYLES[type] || TOAST_STYLES.info
  const iconStyle = TOAST_ICON_STYLES[type] || TOAST_ICON_STYLES.info

  return (
    <div
      className="fixed bottom-5 right-5 z-50 w-[min(26rem,calc(100vw-2.5rem))]"
      role="status"
      aria-live="polite"
    >
      <div
        className={`flex items-start gap-3 rounded-xl border px-4 py-3 text-sm font-medium shadow-lg shadow-stone-900/10 ${style}`}
      >
        <span
          className={`mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full ${iconStyle}`}
        >
          {type === 'error' ? <AlertIcon className="h-4 w-4" /> : <CheckIcon className="h-4 w-4" />}
        </span>
        <p className="flex-1 leading-5">{toast.message}</p>
        <button
          type="button"
          onClick={onClose}
          className="rounded-md p-1 opacity-60 transition hover:bg-black/5 hover:opacity-100"
          aria-label="Dismiss notification"
        >
          <CloseIcon className="h-4 w-4" />
        </button>
      </div>
    </div>
  )
}
