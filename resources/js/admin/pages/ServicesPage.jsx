import { useCallback, useEffect, useState } from 'react'
import ErrorBanner from '../components/ErrorBanner'
import Modal from '../components/Modal'
import {
  EditIcon,
  PlusIcon,
  PowerIcon,
  RefreshIcon,
  SparklesIcon,
  TrashIcon,
} from '../components/Icons'
import { adminApi, getErrorMessage } from '../lib/api'
import {
  dangerButtonClass,
  inputClass,
  primaryButtonClass,
  secondaryButtonClass,
  smallButtonClass,
} from '../lib/styles'

const CATEGORIES = ['Hair', 'Skin', 'Makeup', 'Spa']

const EMPTY_FORM = {
  name: '',
  category: 'Hair',
  duration_minutes: '45',
  price: '',
  is_active: true,
}

const MODAL_LABEL_CLASS = 'mb-1.5 block text-sm font-medium text-stone-700'
const FIELD_ERROR_CLASS = 'mt-1 text-xs font-medium text-rose-600'

function fieldClass(hasError) {
  return `${inputClass} ${
    hasError ? 'border-rose-300 focus:border-rose-400 focus:ring-rose-100' : ''
  }`
}

function validateServiceForm(payload, form) {
  const errors = {}

  if (!payload.name) {
    errors.name = 'Service name is required.'
  }

  if (!payload.category) {
    errors.category = 'Category is required.'
  }

  if (
    form.duration_minutes === '' ||
    !Number.isInteger(payload.duration_minutes) ||
    payload.duration_minutes < 5 ||
    payload.duration_minutes > 480
  ) {
    errors.duration_minutes = 'Enter a duration between 5 and 480 minutes.'
  }

  if (form.price === '' || !Number.isFinite(payload.price) || payload.price < 0) {
    errors.price = 'Enter a valid price (0 or more).'
  }

  return errors
}

export default function ServicesPage({ notify }) {
  const [services, setServices] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [busyId, setBusyId] = useState(null)

  const [formOpen, setFormOpen] = useState(false)
  const [editingService, setEditingService] = useState(null)
  const [form, setForm] = useState(EMPTY_FORM)
  const [formErrors, setFormErrors] = useState({})
  const [saving, setSaving] = useState(false)
  const [serviceToDelete, setServiceToDelete] = useState(null)

  const loadServices = useCallback(async () => {
    try {
      const result = await adminApi.getServices()
      setServices(result.data ?? [])
      setError(null)
    } catch (err) {
      setError(getErrorMessage(err))
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadServices()
  }, [loadServices])

  const handleRefresh = () => {
    setLoading(true)
    setError(null)
    loadServices()
  }

  const openCreate = () => {
    setEditingService(null)
    setForm(EMPTY_FORM)
    setFormErrors({})
    setFormOpen(true)
  }

  const openEdit = (service) => {
    setEditingService(service)
    setForm({
      name: service.name,
      category: service.category,
      duration_minutes: String(service.duration_minutes),
      price: String(service.price),
      is_active: service.is_active,
    })
    setFormErrors({})
    setFormOpen(true)
  }

  const closeForm = () => {
    if (!saving) {
      setFormOpen(false)
    }
  }

  const handleFieldChange = (field, value) => {
    setForm((current) => ({ ...current, [field]: value }))
    setFormErrors((current) => {
      if (!current[field]) {
        return current
      }

      const next = { ...current }
      delete next[field]
      return next
    })
  }

  const handleSubmit = async (event) => {
    event.preventDefault()

    const payload = {
      name: form.name.trim(),
      category: form.category,
      duration_minutes: Number(form.duration_minutes),
      price: Number(form.price),
      is_active: form.is_active,
    }

    const clientErrors = validateServiceForm(payload, form)
    if (Object.keys(clientErrors).length > 0) {
      setFormErrors(clientErrors)
      return
    }

    setSaving(true)
    setFormErrors({})

    try {
      if (editingService) {
        const result = await adminApi.updateService(editingService.id, payload)
        notify('success', result.message || 'Service updated successfully.')
      } else {
        const result = await adminApi.createService(payload)
        notify('success', result.message || 'Service created successfully.')
      }

      setFormOpen(false)
      await loadServices()
    } catch (err) {
      if (err.errors && Object.keys(err.errors).length > 0) {
        setFormErrors(
          Object.fromEntries(
            Object.entries(err.errors).map(([field, messages]) => [field, messages[0]]),
          ),
        )
      } else {
        notify('error', getErrorMessage(err))
      }
    } finally {
      setSaving(false)
    }
  }

  const handleToggle = async (service) => {
    setBusyId(service.id)

    try {
      const result = await adminApi.toggleService(service.id)
      setServices((current) =>
        current.map((item) => (item.id === service.id ? result.data : item)),
      )
      notify('success', result.message || 'Service updated.')
    } catch (err) {
      notify('error', getErrorMessage(err))
    } finally {
      setBusyId(null)
    }
  }

  const handleDelete = async () => {
    if (!serviceToDelete) {
      return
    }

    setBusyId(serviceToDelete.id)

    try {
      const result = await adminApi.deleteService(serviceToDelete.id)
      setServices((current) => current.filter((item) => item.id !== serviceToDelete.id))
      notify('success', result.message || 'Service deleted successfully.')
    } catch (err) {
      notify('error', getErrorMessage(err))
    } finally {
      setBusyId(null)
      setServiceToDelete(null)
    }
  }

  const activeCount = services.filter((service) => service.is_active).length
  const deleteBusy = serviceToDelete !== null && busyId === serviceToDelete.id

  return (
    <div className="mx-auto max-w-6xl space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-stone-500">
          {services.length > 0 ? (
            <>
              <span className="font-semibold text-stone-800">{services.length}</span>{' '}
              {services.length === 1 ? 'service' : 'services'} ·{' '}
              <span className="font-semibold text-stone-800">{activeCount}</span> active
            </>
          ) : (
            'Manage the services shown in your WhatsApp menu.'
          )}
        </p>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={handleRefresh}
            disabled={loading}
            className={secondaryButtonClass}
          >
            <RefreshIcon className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} />
            Refresh
          </button>
          <button type="button" onClick={openCreate} className={primaryButtonClass}>
            <PlusIcon className="h-4 w-4" />
            Add Service
          </button>
        </div>
      </div>

      {error && <ErrorBanner message={error} onRetry={handleRefresh} />}

      {!(error && services.length === 0) && (
      <section className="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-sm">
        {loading && services.length === 0 ? (
          <div className="space-y-3 p-5 sm:p-6">
            {[0, 1, 2, 3, 4].map((item) => (
              <div key={item} className="h-11 animate-pulse rounded-lg bg-stone-100" />
            ))}
          </div>
        ) : services.length === 0 ? (
          <div className="px-6 py-14 text-center">
            <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-rose-50 text-rose-500">
              <SparklesIcon className="h-5 w-5" />
            </div>
            <p className="mt-4 text-sm font-semibold text-stone-800">No services yet</p>
            <p className="mt-1 text-sm text-stone-500">
              Add your first service to start accepting bookings on WhatsApp.
            </p>
            <button type="button" onClick={openCreate} className={`${primaryButtonClass} mt-4`}>
              <PlusIcon className="h-4 w-4" />
              Add Service
            </button>
          </div>
        ) : (
          <div
            className={`overflow-x-auto transition-opacity ${loading ? 'opacity-60' : ''}`}
          >
            <table className="w-full min-w-[880px] text-left text-sm">
              <thead>
                <tr className="border-b border-stone-100 text-xs font-semibold uppercase tracking-wider text-stone-400">
                  <th className="px-5 py-3 sm:px-6">Service</th>
                  <th className="px-4 py-3">Category</th>
                  <th className="px-4 py-3">Duration</th>
                  <th className="px-4 py-3">Price</th>
                  <th className="px-4 py-3">Bookings</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-5 py-3 text-right sm:px-6">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-stone-100">
                {services.map((service) => (
                  <tr key={service.id} className="transition hover:bg-stone-50/70">
                    <td className="px-5 py-3.5 sm:px-6">
                      <div className="flex items-center gap-3">
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-rose-50 text-rose-600">
                          <SparklesIcon className="h-4 w-4" />
                        </span>
                        <span className="font-semibold text-stone-900">{service.name}</span>
                      </div>
                    </td>
                    <td className="px-4 py-3.5">
                      <span className="rounded-md bg-stone-100 px-2 py-1 text-xs font-medium text-stone-600">
                        {service.category}
                      </span>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3.5 text-stone-600">
                      {service.duration_minutes} min
                    </td>
                    <td className="whitespace-nowrap px-4 py-3.5 font-medium text-stone-900">
                      {service.price_formatted}
                    </td>
                    <td className="px-4 py-3.5 text-stone-600">{service.bookings_count ?? 0}</td>
                    <td className="whitespace-nowrap px-4 py-3.5">
                      <span
                        className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${
                          service.is_active
                            ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20'
                            : 'bg-stone-100 text-stone-500 ring-stone-500/20'
                        }`}
                      >
                        <span
                          className={`h-1.5 w-1.5 rounded-full ${
                            service.is_active ? 'bg-emerald-500' : 'bg-stone-400'
                          }`}
                        />
                        {service.is_active ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="whitespace-nowrap px-5 py-3.5 text-right sm:px-6">
                      <div className="flex items-center justify-end gap-1">
                        <button
                          type="button"
                          onClick={() => openEdit(service)}
                          disabled={busyId === service.id}
                          className={smallButtonClass}
                          title={`Edit ${service.name}`}
                        >
                          <EditIcon className="h-3.5 w-3.5" />
                          Edit
                        </button>
                        <button
                          type="button"
                          onClick={() => handleToggle(service)}
                          disabled={busyId === service.id}
                          className={smallButtonClass}
                          title={
                            service.is_active
                              ? `Deactivate ${service.name}`
                              : `Activate ${service.name}`
                          }
                        >
                          <PowerIcon className="h-3.5 w-3.5" />
                          {service.is_active ? 'Deactivate' : 'Activate'}
                        </button>
                        <button
                          type="button"
                          onClick={() => setServiceToDelete(service)}
                          disabled={busyId === service.id}
                          className={`${smallButtonClass} text-rose-600 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700`}
                          title={`Delete ${service.name}`}
                        >
                          <TrashIcon className="h-3.5 w-3.5" />
                          Delete
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
      )}

      <Modal
        open={formOpen}
        onClose={closeForm}
        title={editingService ? 'Edit Service' : 'Add Service'}
        description={
          editingService
            ? 'Update the details customers see on WhatsApp.'
            : 'Add a new service to your WhatsApp booking menu.'
        }
      >
        <form onSubmit={handleSubmit} className="space-y-4" noValidate>
          <div>
            <label htmlFor="service-name" className={MODAL_LABEL_CLASS}>
              Service name
            </label>
            <input
              id="service-name"
              type="text"
              value={form.name}
              onChange={(event) => handleFieldChange('name', event.target.value)}
              placeholder="e.g. Gold Facial"
              maxLength={100}
              className={fieldClass(formErrors.name)}
            />
            {formErrors.name && (
              <p className={FIELD_ERROR_CLASS}>{formErrors.name}</p>
            )}
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label htmlFor="service-category" className={MODAL_LABEL_CLASS}>
                Category
              </label>
              <select
                id="service-category"
                value={form.category}
                onChange={(event) => handleFieldChange('category', event.target.value)}
                className={fieldClass(formErrors.category)}
              >
                {CATEGORIES.map((category) => (
                  <option key={category} value={category}>
                    {category}
                  </option>
                ))}
              </select>
              {formErrors.category && (
                <p className={FIELD_ERROR_CLASS}>{formErrors.category}</p>
              )}
            </div>

            <div>
              <label htmlFor="service-duration" className={MODAL_LABEL_CLASS}>
                Duration (minutes)
              </label>
              <input
                id="service-duration"
                type="number"
                min="5"
                max="480"
                step="5"
                value={form.duration_minutes}
                onChange={(event) =>
                  handleFieldChange('duration_minutes', event.target.value)
                }
                className={fieldClass(formErrors.duration_minutes)}
              />
              {formErrors.duration_minutes && (
                <p className={FIELD_ERROR_CLASS}>{formErrors.duration_minutes}</p>
              )}
            </div>
          </div>

          <div>
            <label htmlFor="service-price" className={MODAL_LABEL_CLASS}>
              Price (₹)
            </label>
            <input
              id="service-price"
              type="number"
              min="0"
              step="0.01"
              value={form.price}
              onChange={(event) => handleFieldChange('price', event.target.value)}
              placeholder="e.g. 1200"
              className={fieldClass(formErrors.price)}
            />
            {formErrors.price && <p className={FIELD_ERROR_CLASS}>{formErrors.price}</p>}
          </div>

          <label className="flex items-start gap-3 rounded-xl border border-stone-200 bg-stone-50/70 px-3.5 py-3">
            <input
              type="checkbox"
              checked={form.is_active}
              onChange={(event) => handleFieldChange('is_active', event.target.checked)}
              className="mt-0.5 h-4 w-4 accent-rose-600"
            />
            <span>
              <span className="block text-sm font-medium text-stone-800">
                Show this service on WhatsApp
              </span>
              <span className="mt-0.5 block text-xs text-stone-500">
                Inactive services are hidden from the booking menu.
              </span>
            </span>
          </label>

          <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
            <button
              type="button"
              onClick={closeForm}
              disabled={saving}
              className={`${secondaryButtonClass} justify-center`}
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={saving}
              className={`${primaryButtonClass} justify-center`}
            >
              {saving ? 'Saving…' : editingService ? 'Save Changes' : 'Create Service'}
            </button>
          </div>
        </form>
      </Modal>

      <Modal
        open={serviceToDelete !== null}
        onClose={() => {
          if (!deleteBusy) {
            setServiceToDelete(null)
          }
        }}
        title="Delete service"
        description="This action cannot be undone."
        maxWidth="max-w-md"
      >
        <p className="text-sm leading-6 text-stone-600">
          Are you sure you want to delete{' '}
          <span className="font-semibold text-stone-900">{serviceToDelete?.name}</span>? Services
          with existing bookings cannot be deleted — deactivate them instead.
        </p>
        <div className="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button
            type="button"
            onClick={() => setServiceToDelete(null)}
            disabled={deleteBusy}
            className={`${secondaryButtonClass} justify-center`}
          >
            Cancel
          </button>
          <button
            type="button"
            onClick={handleDelete}
            disabled={deleteBusy}
            className={`${dangerButtonClass} justify-center`}
          >
            {deleteBusy ? 'Deleting…' : 'Delete Service'}
          </button>
        </div>
      </Modal>
    </div>
  )
}
