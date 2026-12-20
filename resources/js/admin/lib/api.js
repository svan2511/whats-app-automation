const API_BASE = (import.meta.env.VITE_API_URL || '/api').replace(/\/+$/, '')

async function request(path, { method = 'GET', body, signal } = {}) {
  const response = await fetch(`${API_BASE}${path}`, {
    method,
    signal,
    headers: {
      Accept: 'application/json',
      ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })

  let payload = null
  try {
    payload = await response.json()
  } catch {
    payload = null
  }

  if (!response.ok) {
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
