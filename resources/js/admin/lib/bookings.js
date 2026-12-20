import { adminApi } from './api'

export function statusActionsFor(status) {
  if (status === 'pending') {
    return [
      { status: 'confirmed', label: 'Confirm', tone: 'primary' },
      { status: 'cancelled', label: 'Cancel', tone: 'danger' },
    ]
  }

  if (status === 'confirmed') {
    return [
      { status: 'completed', label: 'Complete', tone: 'primary' },
      { status: 'cancelled', label: 'Cancel', tone: 'danger' },
    ]
  }

  return []
}

export function notificationSuffix(notificationStatus) {
  switch (notificationStatus) {
    case 'sent':
      return ' WhatsApp notification sent.'
    case 'skipped':
      return ' WhatsApp notification skipped (credentials not configured).'
    case 'failed':
      return ' The booking was updated, but the WhatsApp notification could not be delivered.'
    default:
      return ''
  }
}

export async function changeBookingStatus(booking, status) {
  const result = await adminApi.updateBookingStatus(booking.id, status)

  return {
    booking: result.data,
    message: `${result.message || `Booking ${booking.booking_code} updated.`}${notificationSuffix(result.notification_status)}`,
  }
}
