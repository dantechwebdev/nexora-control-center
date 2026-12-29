import { useState } from 'react'

export function HealthBadge({ status }) {
    if (status === 'ok') return <span className="badge-green">Healthy</span>
    if (status === 'error') return <span className="badge-red">Unreachable</span>
    return <span className="badge-gray">Not checked</span>
}

export function ServiceBadge({ status }) {
    if (!status) return <span className="badge-gray">Unknown</span>
    const map = {
        active: 'badge-green',
        renewal_due: 'badge-gold',
        grace: 'badge-orange',
        suspended: 'badge-red',
        archived: 'badge-gray',
    }
    return <span className={map[status] || 'badge-blue'}>{status.replaceAll('_', ' ')}</span>
}

export function formatDateTime(iso) {
    if (!iso) return '—'
    const d = new Date(iso)
    return Number.isNaN(d.getTime()) ? iso : d.toLocaleString()
}

/**
 * Destructive-action modal with typed confirmation. The confirm button stays
 * disabled until the typed value matches one of `expected` exactly; the
 * server re-checks the same rule, so this is UX, not the security boundary.
 */
export function ConfirmModal({ open, title, description, expected, confirmLabel, processing, error, onCancel, onConfirm }) {
    const [typed, setTyped] = useState('')
    if (!open) return null
    const options = Array.isArray(expected) ? expected.filter(Boolean) : [expected]
    const matches = options.includes(typed)

    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" style={{ background: 'rgb(7 20 38 / 0.55)' }}>
            <div className="panel w-full max-w-md px-5 py-5" role="dialog" aria-modal="true" aria-label={title}>
                <h2 className="panel-title">{title}</h2>
                <p className="mt-2 text-sm" style={{ color: 'var(--muted)' }}>{description}</p>
                <label className="label mt-4" htmlFor="confirm-typed">
                    Type <span className="font-mono font-semibold">{options[0]}</span> to confirm
                </label>
                <input
                    id="confirm-typed"
                    className={`input font-mono ${error ? 'input-error' : ''}`}
                    value={typed}
                    onChange={(e) => setTyped(e.target.value)}
                    autoComplete="off"
                    autoFocus
                />
                {error && <p className="form-error">{error}</p>}
                <div className="mt-5 flex justify-end gap-2">
                    <button type="button" className="btn-secondary" onClick={() => { setTyped(''); onCancel() }}>
                        Cancel
                    </button>
                    <button
                        type="button"
                        className="btn-danger"
                        disabled={!matches || processing}
                        onClick={() => onConfirm(typed)}
                    >
                        {processing ? 'Working…' : confirmLabel}
                    </button>
                </div>
            </div>
        </div>
    )
}
