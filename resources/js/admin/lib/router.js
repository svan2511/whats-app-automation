export const ADMIN_BASE = '/admin'
export const LOGIN_PATH = '/login'

export const ADMIN_ROUTES = {
  dashboard: ADMIN_BASE,
  bookings: `${ADMIN_BASE}/bookings`,
  services: `${ADMIN_BASE}/services`,
}

const ROUTE_IDS = Object.keys(ADMIN_ROUTES)

export function isDirectBookingMode() {
  const meta = document.querySelector('meta[name="booking-mode"]')
  return (meta?.content ?? '').trim().toLowerCase() === 'direct'
}

export function adminPath(routeId) {
  if (routeId === 'services' && isDirectBookingMode()) {
    return ADMIN_ROUTES.dashboard
  }

  return ADMIN_ROUTES[routeId] ?? ADMIN_ROUTES.dashboard
}

export function isLoginPath() {
  const pathname = window.location.pathname.replace(/\/+$/, '') || '/'
  return pathname === LOGIN_PATH
}

export function routeFromLocation() {
  const pathname = window.location.pathname.replace(/\/+$/, '') || '/'
  const routeId = ROUTE_IDS.find((id) => ADMIN_ROUTES[id] === pathname) ?? 'dashboard'

  if (routeId === 'services' && isDirectBookingMode()) {
    return 'dashboard'
  }

  return routeId
}

export function navigateTo(routeId) {
  const path = adminPath(routeId)

  if (window.location.pathname !== path) {
    window.history.pushState(null, '', path)
  }

  window.dispatchEvent(new PopStateEvent('popstate'))
}
