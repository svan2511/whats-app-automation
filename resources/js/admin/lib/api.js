import { LOGIN_PATH } from './router'

const API_BASE = (import.meta.env.VITE_API_URL || '/api').replace(/\/+$/, '')

function csrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''
}

async function request(path, { method = 'GET', body, signal } = {}) {
  const headers = {
    Accept: 'application/json',
    ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
  }

  if (method !== 'GET' && method !== 'HEAD') {
    const token = csrfToken()

    if (token) {
      headers['X-CSRF-TOKEN'] = token
    }
  }

  const response = await fetch(`${API_BASE}${path}`, {
    method,
    signal,
    headers,
    credentials: 'same-origin',
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })

  let payload = null
  try {
    payload = await response.json()
  } catch {
    payload = null
  }

  if (!response.ok) {
    if (
      response.status === 401 &&
      path !== '/admin/login' &&
      typeof window !== 'undefined' &&
      window.location.pathname !== LOGIN_PATH
    ) {
      window.location.replace(LOGIN_PATH)
    }

    const error = new Error(payload?.message || `Request failed (${response.status})`)
    error.status = response.status
    error.errors = payload?.errors ?? {}
    throw error
  }

  return payload
}

export function buildQuery(params) {
  const searchParams = new URLSearchParams()

  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      searchParams.set(key, value)
    }
  })

  const query = searchParams.toString()
  return query ? `?${query}` : ''
}

export const adminApi = {
  login: (credentials) => request('/admin/login', { method: 'POST', body: credentials }),
  logout: () => request('/admin/logout', { method: 'POST' }),
  getMe: () => request('/admin/me'),
  getDashboard: () => request('/admin/dashboard'),
  getBookings: (filters = {}, signal) => request(`/admin/bookings${buildQuery(filters)}`, { signal }),
  updateBookingStatus: (id, status) =>
    request(`/admin/bookings/${id}/status`, { method: 'POST', body: { status } }),
  getServices: () => request('/admin/services'),
  createService: (data) => request('/admin/services', { method: 'POST', body: data }),
  updateService: (id, data) => request(`/admin/services/${id}`, { method: 'PUT', body: data }),
  toggleService: (id) => request(`/admin/services/${id}/toggle`, { method: 'PATCH' }),
  deleteService: (id) => request(`/admin/services/${id}`, { method: 'DELETE' }),
}

export function getErrorMessage(error) {
  if (error?.errors && Object.keys(error.errors).length > 0) {
    const firstError = Object.values(error.errors)[0]
    if (Array.isArray(firstError) && firstError.length > 0) {
      return firstError[0]
    }
  }

  return error?.message || 'Something went wrong. Please try again.'
}
