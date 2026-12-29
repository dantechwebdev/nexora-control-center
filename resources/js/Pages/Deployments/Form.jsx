import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import OwnerLayout from '../../components/OwnerLayout'
import { ConfirmModal } from '../../components/ui'

export default function Form({ deployment }) {
    const isEdit = Boolean(deployment)
    const { errors: pageErrors } = usePage().props
    const [confirmDelete, setConfirmDelete] = useState(false)
    const [deleting, setDeleting] = useState(false)

    const { data, setData, post, put, processing, errors } = useForm({
        name: deployment?.name || '',
        base_url: deployment?.base_url || '',
        management_key: '',
        status: deployment?.status || 'active',
        notes: deployment?.notes || '',
    })

    const submit = (e) => {
        e.preventDefault()
        if (isEdit) {
            put(`/deployments/${deployment.id}`)
        } else {
            post('/deployments')
        }
    }

    const remove = (confirmation) => {
        setDeleting(true)
        router.delete(`/deployments/${deployment.id}`, {
            data: { confirmation },
            onFinish: () => setDeleting(false),
            onSuccess: () => setConfirmDelete(false),
        })
    }

    return (
        <OwnerLayout>
            <Head title={isEdit ? `Edit ${deployment.name}` : 'Register deployment'} />
            <div className="page-header">
                <div>
                    <h1 className="page-title">{isEdit ? `Edit ${deployment.name}` : 'Register deployment'}</h1>
                    <p className="page-subtitle">
                        The management key is stored encrypted and is never shown again after saving.
                    </p>
                </div>
                <Link href={isEdit ? `/deployments/${deployment.id}` : '/deployments'} className="btn-secondary">
                    Back
                </Link>
            </div>

            <form onSubmit={submit} className="panel max-w-2xl px-5 py-5">
                <div className="space-y-4">
                    <div>
                        <label className="label" htmlFor="name">School / deployment name</label>
                        <input
                            id="name"
                            className={`input ${errors.name ? 'input-error' : ''}`}
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            required
                        />
                        {errors.name && <p className="form-error">{errors.name}</p>}
                    </div>
                    <div>
                        <label className="label" htmlFor="base_url">Base URL</label>
                        <input
                            id="base_url"
                            type="url"
                            placeholder="https://school.example.com"
                            className={`input ${errors.base_url ? 'input-error' : ''}`}
                            value={data.base_url}
                            onChange={(e) => setData('base_url', e.target.value)}
                            required
                        />
                        {errors.base_url && <p className="form-error">{errors.base_url}</p>}
                        <p className="mt-1 text-xs" style={{ color: 'var(--faint)' }}>
                            Management calls go to <span className="font-mono">{'{base_url}'}/manage/…</span>
                        </p>
                    </div>
                    <div>
                        <label className="label" htmlFor="management_key">
                            Management key{isEdit ? ' (leave blank to keep current key)' : ''}
                        </label>
                        <input
                            id="management_key"
                            type="password"
                            autoComplete="off"
                            className={`input font-mono ${errors.management_key ? 'input-error' : ''}`}
                            value={data.management_key}
                            onChange={(e) => setData('management_key', e.target.value)}
                            required={!isEdit}
                        />
                        {errors.management_key && <p className="form-error">{errors.management_key}</p>}
                        <p className="mt-1 text-xs" style={{ color: 'var(--faint)' }}>
                            Per-deployment HMAC key, matching the key configured on that SRMS instance.
                            Entering a new one rotates it here — rotate on the instance too.
                        </p>
                    </div>
                    <div>
                        <label className="label" htmlFor="status">Registry status</label>
                        <select
                            id="status"
                            className="input"
                            value={data.status}
                            onChange={(e) => setData('status', e.target.value)}
                        >
                            <option value="active">Active</option>
                            <option value="maintenance">Maintenance</option>
                            <option value="archived">Archived</option>
                        </select>
                        {errors.status && <p className="form-error">{errors.status}</p>}
                    </div>
                    <div>
                        <label className="label" htmlFor="notes">Notes</label>
                        <textarea
                            id="notes"
                            rows={3}
                            className="input"
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                            placeholder="Hosting, contacts, renewal date, anything operational."
                        />
                        {errors.notes && <p className="form-error">{errors.notes}</p>}
                    </div>
                </div>

                <div className="mt-6 flex flex-wrap items-center gap-2">
                    <button type="submit" className="btn-primary" disabled={processing}>
                        {processing ? 'Saving…' : isEdit ? 'Save changes' : 'Register deployment'}
                    </button>
                    {isEdit && (
                        <button
                            type="button"
                            className="btn-ghost ml-auto"
                            style={{ color: 'var(--danger)' }}
                            onClick={() => setConfirmDelete(true)}
                        >
                            Remove from registry
                        </button>
                    )}
                </div>
            </form>

            {isEdit && (
                <ConfirmModal
                    open={confirmDelete}
                    title={`Remove ${deployment.name} from the registry?`}
                    description="This only removes the deployment (and its stored management key) from the Control Center. The school instance and its data are not touched."
                    expected={deployment.name}
                    confirmLabel="Remove deployment"
                    processing={deleting}
                    error={pageErrors?.confirmation}
                    onCancel={() => setConfirmDelete(false)}
                    onConfirm={remove}
                />
            )}
        </OwnerLayout>
    )
}
