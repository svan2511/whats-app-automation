export const ADMIN_BASE = '/admin'

export const ADMIN_ROUTES = {
  dashboard: ADMIN_BASE,
  bookings: `${ADMIN_BASE}/bookings`,
  services: `${ADMIN_BASE}/services`,
}

const ROUTE_IDS = Object.keys(ADMIN_ROUTES)

export function adminPath(routeId) {
  return ADMIN_ROUTES[routeId] ?? ADMIN_ROUTES.dashboard
}

export function routeFromLocation() {
  const pathname = window.location.pathname.replace(/\/+$/, '') || '/'
  return ROUTE_IDS.find((routeId) => ADMIN_ROUTES[routeId] === pathname) ?? 'dashboard'
}

export function navigateTo(routeId) {
  const path = adminPath(routeId)

  if (window.location.pathname !== path) {
    window.history.pushState(null, '', path)
  }

  window.dispatchEvent(new PopStateEvent('popstate'))
}
