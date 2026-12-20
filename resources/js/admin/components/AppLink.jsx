import { adminPath, navigateTo } from '../lib/router'

export default function AppLink({ to, onClick, children, ...props }) {
  const handleClick = (event) => {
    onClick?.(event)

    if (
      event.defaultPrevented ||
      event.button !== 0 ||
      event.metaKey ||
      event.ctrlKey ||
      event.shiftKey ||
      event.altKey
    ) {
      return
    }

    event.preventDefault()
    navigateTo(to)
  }

  return (
    <a {...props} href={adminPath(to)} onClick={handleClick}>
      {children}
    </a>
  )
}
