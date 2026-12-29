import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import OwnerLayout from '../../components/OwnerLayout'
import { ConfirmModal, HealthBadge, ServiceBadge, formatDateTime } from '../../components/ui'

const cap = (s) => (s ? s.charAt(0).toUpperCase() + s.slice(1) : s)

export default function Show({ deployment, health, healthError, serviceStatuses, moduleLevels }) {
    const { errors: pageErrors } = usePage().props
    const [modal, setModal] = useState(null) // {kind, admin?, level?}
    const [busy, setBusy] = useState(false)

    const bootstrap = useForm({ email: '', name: '' })
    const service = useForm({ status: health?.service_status || 'active' })

    const currentEntitlements = health?.entitlements || {}
    const [plan, setPlan] = useState(currentEntitlements.plan || 'standard')
    const [features, setFeatures] = useState(() => ({ ...(currentEntitlements.features || {}) }))
    const [newFeature, setNewFeature] = useState('')
    const [pushingEntitlements, setPushingEntitlements] = useState(false)

    const runModal = (confirmation) => {
        setBusy(true)
        const done = { onFinish: () => setBusy(false), onSuccess: () => setModal(null), preserveScroll: true }
        if (modal.kind === 'delete-admin') {
            router.delete(`/deployments/${deployment.id}/admins/${modal.admin.id}`, { data: { confirmation }, ...done })
        } else if (modal.kind === 'reset-admin') {
            router.post(`/deployments/${deployment.id}/admins/${modal.admin.id}/reset-bootstrap`, { confirmation }, done)
        } else if (modal.kind === 'reset-module') {
            router.post(`/deployments/${deployment.id}/modules/${modal.level}/reset`, { confirmation }, done)
        } else if (modal.kind === 'delete-module') {
            router.delete(`/deployments/${deployment.id}/modules/${modal.level}`, { data: { confirmation }, ...done })
        }
    }

    const modalCopy = () => {
        if (!modal) return {}
        if (modal.kind === 'delete-admin') {
            return {
                title: `Delete admin ${modal.admin.login_id || modal.admin.email}?`,
                description: `This deletes the admin account on ${deployment.name}. It does not delete school records. This cannot be undone.`,
                expected: [modal.admin.email, modal.admin.login_id],
                confirmLabel: 'Delete admin',
            }
        }
        if (modal.kind === 'reset-admin') {
            return {
                title: `Reset ${modal.admin.login_id || modal.admin.email} to bootstrap?`,
                description: 'The admin returns to the bootstrap state and gets a new temp credential, shown once. Their current login stops working.',
                expected: [modal.admin.email, modal.admin.login_id],
                confirmLabel: 'Reset to bootstrap',
            }
        }
        if (modal.kind === 'reset-module') {
            return {
                title: `Reset the ${cap(modal.level)} module?`,
                description: `This wipes the ${cap(modal.level)} module's data on ${deployment.name} and returns its admins to bootstrap. Other modules are untouched. This cannot be undone.`,
                expected: modal.level,
                confirmLabel: `Reset ${cap(modal.level)} module`,
            }
        }
        return {
            title: `Delete the ${cap(modal.level)} module?`,
            description: `This wipes the ${cap(modal.level)} module's data on ${deployment.name} AND deletes its admin accounts. Other modules are untouched. This cannot be undone.`,
            expected: modal.level,
            confirmLabel: `Delete ${cap(modal.level)} module`,
        }
    }

    const pushEntitlements = (e) => {
        e.preventDefault()
        setPushingEntitlements(true)
        router.put(`/deployments/${deployment.id}/entitlements`, { plan, features }, {
            preserveScroll: true,
            onFinish: () => setPushingEntitlements(false),
        })
    }

    const addFeature = () => {
        const key = newFeature.trim().toLowerCase().replaceAll(' ', '_')
        if (key && !(key in features)) setFeatures({ ...features, [key]: true })
        setNewFeature('')
    }

    const modules = health?.modules || []
    const admins = health?.admins || []
    const moduleByLevel = Object.fromEntries(modules.map((m) => [m.level, m]))

    return (
        <OwnerLayout>
            <Head title={deployment.name} />
            <div className="page-header">
                <div>
                    <h1 className="page-title">{deployment.name}</h1>
                    <p className="page-subtitle">
                        <a href={deployment.base_url} target="_blank" rel="noreferrer" style={{ color: 'var(--brand-dark)' }}>
                            {deployment.base_url}
                        </a>
                        {' · '}registry: {deployment.status}
                        {health?.version && <> · SRMS {health.version}</>}
                    </p>
                </div>
                <div className="flex gap-2">
                    <button
                        type="button"
                        className="btn-secondary"
                        onClick={() => router.reload({ only: ['health', 'healthError', 'deployment'] })}
                    >
                        Re-check health
                    </button>
                    <Link href={`/deployments/${deployment.id}/edit`} className="btn-secondary">Edit registry entry</Link>
                </div>
            </div>

            {healthError ? (
                <section className="panel mb-6 px-5 py-5" style={{ borderColor: '#f3c2c2' }}>
                    <div className="flex flex-wrap items-center gap-2">
                        <HealthBadge status="error" />
                        <h2 className="panel-title">Instance unreachable</h2>
                    </div>
                    <p className="mt-2 text-sm" style={{ color: 'var(--muted)' }}>
                        {healthError} Last checked {formatDateTime(deployment.last_health_at)}.
                        Check the base URL, that the instance is up, and that its management key matches
                        the one stored here. Operations below need a live connection.
                    </p>
                </section>
            ) : (
                <div className="kpi-strip mb-6 grid-cols-2 lg:grid-cols-4">
                    <div className="kpi">
                        <div className="kpi-label">Health</div>
                        <div className="mt-2"><HealthBadge status="ok" /></div>
                        <div className="kpi-sub">checked {formatDateTime(deployment.last_health_at)}</div>
                    </div>
                    <div className="kpi">
                        <div className="kpi-label">Service status</div>
                        <div className="mt-2"><ServiceBadge status={health?.service_status} /></div>
                        <div className="kpi-sub">as reported by the instance</div>
                    </div>
                    <div className="kpi">
                        <div className="kpi-label">Modules initialized</div>
                        <div className="kpi-value">{modules.filter((m) => m.initialized).length}/{moduleLevels.length}</div>
                        <div className="kpi-sub">{modules.map((m) => cap(m.level)).join(', ') || 'none reported'}</div>
                    </div>
                    <div className="kpi">
                        <div className="kpi-label">Admins</div>
                        <div className="kpi-value">{admins.length}</div>
                        <div className="kpi-sub">{admins.filter((a) => a.bootstrap).length} awaiting bootstrap setup</div>
                    </div>
                </div>
            )}

            {deployment.notes && (
                <section className="panel mb-6 px-5 py-4">
                    <div className="eyebrow">Registry notes</div>
                    <p className="mt-1 whitespace-pre-wrap text-sm">{deployment.notes}</p>
                </section>
            )}

            <section className="panel mb-6">
                <div className="panel-head">
                    <div>
                        <h2 className="panel-title">Modules</h2>
                        <p className="panel-sub">Reset wipes module data and returns its admins to bootstrap. Delete also removes its admins.</p>
                    </div>
                </div>
                <div className="table-wrapper">
                    <table className="table">
                        <thead>
                            <tr><th>Module</th><th>State</th><th>Admins</th><th aria-label="Actions" /></tr>
                        </thead>
                        <tbody>
                            {moduleLevels.map((level) => {
                                const m = moduleByLevel[level]
                                return (
                                    <tr key={level}>
                                        <td className="font-medium">{cap(level)}</td>
                                        <td>
                                            {!health
                                                ? <span className="badge-gray">Unknown</span>
                                                : m?.initialized
                                                    ? <span className="badge-green">Initialized</span>
                                                    : <span className="badge-gold">Not initialized</span>}
                                        </td>
                                        <td className="tnum">{m ? m.admin_count : '—'}</td>
                                        <td className="whitespace-nowrap text-right">
                                            <button
                                                type="button"
                                                className="btn-ghost btn-sm"
                                                disabled={!health}
                                                onClick={() => setModal({ kind: 'reset-module', level })}
                                            >
                                                Reset module
                                            </button>
                                            <button
                                                type="button"
                                                className="btn-ghost btn-sm"
                                                style={{ color: 'var(--danger)' }}
                                                disabled={!health}
                                                onClick={() => setModal({ kind: 'delete-module', level })}
                                            >
                                                Delete module
                                            </button>
                                        </td>
                                    </tr>
                                )
                            })}
                        </tbody>
                    </table>
                </div>
            </section>

            <section className="panel mb-6">
                <div className="panel-head">
                    <div>
                        <h2 className="panel-title">Admin roster</h2>
                        <p className="panel-sub">Names, levels and login IDs only — no school records pass through this console.</p>
                    </div>
                </div>
                {!health ? (
                    <div className="panel-body"><p className="text-sm" style={{ color: 'var(--muted)' }}>Roster unavailable while the instance is unreachable.</p></div>
                ) : admins.length === 0 ? (
                    <div className="panel-body"><p className="text-sm" style={{ color: 'var(--muted)' }}>No admins on this instance yet. Issue a bootstrap credential below.</p></div>
                ) : (
                    <div className="table-wrapper">
                        <table className="table">
                            <thead>
                                <tr><th>Admin</th><th>Login ID</th><th>Module</th><th>State</th><th aria-label="Actions" /></tr>
                            </thead>
                            <tbody>
                                {admins.map((a) => (
                                    <tr key={a.id}>
                                        <td>
                                            <div className="font-medium">{a.name || '—'}</div>
                                            <div className="text-xs" style={{ color: 'var(--faint)' }}>{a.email || '—'}</div>
                                        </td>
                                        <td className="font-mono text-[13px]">{a.login_id || '—'}</td>
                                        <td>{a.level ? cap(a.level) : 'Unassigned (bootstrap)'}</td>
                                        <td>
                                            {a.bootstrap
                                                ? <span className="badge-gold">Bootstrap</span>
                                                : a.active === false
                                                    ? <span className="badge-gray">Inactive</span>
                                                    : <span className="badge-green">Active</span>}
                                        </td>
                                        <td className="whitespace-nowrap text-right">
                                            <button type="button" className="btn-ghost btn-sm" onClick={() => setModal({ kind: 'reset-admin', admin: a })}>
                                                Reset to bootstrap
                                            </button>
                                            <button type="button" className="btn-ghost btn-sm" style={{ color: 'var(--danger)' }} onClick={() => setModal({ kind: 'delete-admin', admin: a })}>
                                                Delete
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <div className="grid gap-6 lg:grid-cols-2">
                <section className="panel px-5 py-5">
                    <h2 className="panel-title">Issue bootstrap credential</h2>
                    <p className="panel-sub mt-0.5">
                        Creates a new admin instance on the school. At first login they choose exactly one
                        module level. The temp credential is shown once.
                    </p>
                    <form
                        className="mt-4 space-y-3"
                        onSubmit={(e) => {
                            e.preventDefault()
                            bootstrap.post(`/deployments/${deployment.id}/admins/bootstrap`, {
                                preserveScroll: true,
                                onSuccess: () => bootstrap.reset(),
                            })
                        }}
                    >
                        <div>
                            <label className="label" htmlFor="boot-name">Name (optional)</label>
                            <input id="boot-name" className="input" value={bootstrap.data.name}
                                onChange={(e) => bootstrap.setData('name', e.target.value)} />
                            {bootstrap.errors.name && <p className="form-error">{bootstrap.errors.name}</p>}
                        </div>
                        <div>
                            <label className="label" htmlFor="boot-email">Email (optional)</label>
                            <input id="boot-email" type="email" className="input" value={bootstrap.data.email}
                                onChange={(e) => bootstrap.setData('email', e.target.value)} />
                            {bootstrap.errors.email && <p className="form-error">{bootstrap.errors.email}</p>}
                        </div>
                        <button type="submit" className="btn-primary" disabled={!health || bootstrap.processing}>
                            {bootstrap.processing ? 'Issuing…' : 'Issue bootstrap credential'}
                        </button>
                    </form>
                </section>

                <section className="panel px-5 py-5">
                    <h2 className="panel-title">Service status</h2>
                    <p className="panel-sub mt-0.5">
                        Pushed to the instance, which enforces it locally. Suspension never deletes data.
                    </p>
                    <form
                        className="mt-4 space-y-3"
                        onSubmit={(e) => {
                            e.preventDefault()
                            service.put(`/deployments/${deployment.id}/service-status`, { preserveScroll: true })
                        }}
                    >
                        <div>
                            <label className="label" htmlFor="service-status">Status</label>
                            <select id="service-status" className="input" value={service.data.status}
                                onChange={(e) => service.setData('status', e.target.value)}>
                                {serviceStatuses.map((s) => (
                                    <option key={s} value={s}>{cap(s.replaceAll('_', ' '))}</option>
                                ))}
                            </select>
                            {service.errors.status && <p className="form-error">{service.errors.status}</p>}
                        </div>
                        <button type="submit" className="btn-primary" disabled={!health || service.processing}>
                            {service.processing ? 'Pushing…' : 'Push service status'}
                        </button>
                    </form>
                </section>
            </div>

            <section className="panel mt-6 px-5 py-5">
                <h2 className="panel-title">Entitlements</h2>
                <p className="panel-sub mt-0.5">
                    Plan and feature toggles pushed to the instance as one config. Current plan on instance:{' '}
                    <span className="font-medium">{currentEntitlements.plan || 'not reported'}</span>
                </p>
                <form onSubmit={pushEntitlements} className="mt-4">
                    <div className="max-w-xs">
                        <label className="label" htmlFor="plan">Plan</label>
                        <input id="plan" className="input" value={plan} onChange={(e) => setPlan(e.target.value)} required />
                        {pageErrors?.plan && <p className="form-error">{pageErrors.plan}</p>}
                    </div>

                    <div className="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {Object.entries(features).map(([key, value]) => (
                            <div key={key} className="flex items-center justify-between gap-2 rounded-lg border px-3 py-2" style={{ borderColor: 'var(--line)' }}>
                                <span className="font-mono text-[13px]">{key}</span>
                                <span className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        className={value ? 'badge-green' : 'badge-gray'}
                                        onClick={() => setFeatures({ ...features, [key]: !value })}
                                        aria-pressed={Boolean(value)}
                                    >
                                        {value ? 'On' : 'Off'}
                                    </button>
                                    <button
                                        type="button"
                                        className="btn-ghost btn-sm"
                                        aria-label={`Remove ${key}`}
                                        onClick={() => {
                                            const next = { ...features }
                                            delete next[key]
                                            setFeatures(next)
                                        }}
                                    >
                                        ×
                                    </button>
                                </span>
                            </div>
                        ))}
                        {Object.keys(features).length === 0 && (
                            <p className="text-sm" style={{ color: 'var(--muted)' }}>
                                No features reported by the instance. Add the first one below.
                            </p>
                        )}
                    </div>
                    {pageErrors?.features && <p className="form-error">{pageErrors.features}</p>}

                    <div className="mt-4 flex max-w-md gap-2">
                        <input
                            className="input font-mono"
                            placeholder="new_feature_key"
                            value={newFeature}
                            onChange={(e) => setNewFeature(e.target.value)}
                            onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); addFeature() } }}
                        />
                        <button type="button" className="btn-secondary whitespace-nowrap" onClick={addFeature}>
                            Add feature
                        </button>
                    </div>

                    <button type="submit" className="btn-primary mt-5" disabled={!health || pushingEntitlements}>
                        {pushingEntitlements ? 'Pushing…' : 'Push entitlements to instance'}
                    </button>
                </form>
            </section>

            <ConfirmModal
                open={Boolean(modal)}
                {...modalCopy()}
                processing={busy}
                error={pageErrors?.confirmation}
                onCancel={() => setModal(null)}
                onConfirm={runModal}
            />
        </OwnerLayout>
    )
}
