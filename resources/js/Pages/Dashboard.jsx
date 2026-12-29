import { Head, Link, router } from '@inertiajs/react'
import OwnerLayout from '../components/OwnerLayout'
import { HealthBadge, ServiceBadge, formatDateTime } from '../components/ui'

export default function Dashboard({ deployments, stats, recentAudit }) {
    return (
        <OwnerLayout>
            <Head title="Dashboard" />
            <div className="page-header">
                <div>
                    <h1 className="page-title">Fleet overview</h1>
                    <p className="page-subtitle">
                        Every school is an independent SRMS instance. This console manages deployments,
                        admin credentials, service status and entitlements — never school records.
                    </p>
                </div>
                <Link href="/deployments/create" className="btn-primary">Register deployment</Link>
            </div>

            <div className="kpi-strip mb-6 grid-cols-2 lg:grid-cols-4">
                <div className="kpi">
                    <div className="kpi-label">Deployments</div>
                    <div className="kpi-value">{stats.total}</div>
                    <div className="kpi-sub">registered schools</div>
                </div>
                <div className="kpi">
                    <div className="kpi-label">Healthy</div>
                    <div className="kpi-value">{stats.healthy}</div>
                    <div className="kpi-sub">at last health check</div>
                </div>
                <div className="kpi">
                    <div className="kpi-label">Unreachable</div>
                    <div className="kpi-value">{stats.error}</div>
                    <div className="kpi-sub">needs attention</div>
                </div>
                <div className="kpi">
                    <div className="kpi-label">Not checked</div>
                    <div className="kpi-value">{stats.unknown}</div>
                    <div className="kpi-sub">open a deployment to check</div>
                </div>
            </div>

            <section className="panel mb-6">
                <div className="panel-head">
                    <div>
                        <h2 className="panel-title">Deployments</h2>
                        <p className="panel-sub">Last known health. Open one for a live check and operations.</p>
                    </div>
                    <Link href="/deployments" className="panel-link">All deployments</Link>
                </div>
                {deployments.length === 0 ? (
                    <div className="panel-body">
                        <p className="text-sm" style={{ color: 'var(--muted)' }}>
                            No deployments yet. Register school #1 with its base URL and management key,
                            or seed it via <span className="font-mono">DEPLOYMENT1_NAME / URL / KEY</span>.
                        </p>
                    </div>
                ) : (
                    <div className="table-wrapper">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th>School</th>
                                    <th>Health</th>
                                    <th>Service</th>
                                    <th>Version</th>
                                    <th>Last checked</th>
                                    <th aria-label="Actions" />
                                </tr>
                            </thead>
                            <tbody>
                                {deployments.map((d) => (
                                    <tr key={d.id}>
                                        <td>
                                            <Link href={`/deployments/${d.id}`} className="font-medium" style={{ color: 'var(--brand-dark)' }}>
                                                {d.name}
                                            </Link>
                                            <div className="text-xs" style={{ color: 'var(--faint)' }}>{d.base_url}</div>
                                            {d.last_health_status === 'error' && d.last_health_error && (
                                                <div className="mt-1 flex items-start gap-1.5 text-xs" style={{ color: 'var(--danger)' }}>
                                                    <span className="attention-dot" /> {d.last_health_error}
                                                </div>
                                            )}
                                        </td>
                                        <td><HealthBadge status={d.last_health_status} /></td>
                                        <td><ServiceBadge status={d.service_status} /></td>
                                        <td className="tnum">{d.app_version || '—'}</td>
                                        <td className="whitespace-nowrap text-[13px]" style={{ color: 'var(--muted)' }}>
                                            {formatDateTime(d.last_health_at)}
                                        </td>
                                        <td className="whitespace-nowrap text-right">
                                            <button
                                                type="button"
                                                className="btn-ghost btn-sm"
                                                onClick={() => router.post(`/deployments/${d.id}/refresh-health`, {}, { preserveScroll: true })}
                                            >
                                                Check now
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <section className="panel">
                <div className="panel-head">
                    <div>
                        <h2 className="panel-title">Recent owner actions</h2>
                        <p className="panel-sub">Everything done from this console, newest first.</p>
                    </div>
                    <Link href="/audit" className="panel-link">Full audit log</Link>
                </div>
                <div className="panel-body">
                    {recentAudit.length === 0 ? (
                        <p className="text-sm" style={{ color: 'var(--muted)' }}>No actions recorded yet.</p>
                    ) : (
                        <ul className="divide-y" style={{ borderColor: 'var(--line-soft)' }}>
                            {recentAudit.map((log) => (
                                <li key={log.id} className="flex flex-wrap items-center gap-2 py-2 text-sm">
                                    <span className={log.result === 'success' ? 'badge-green' : 'badge-red'}>{log.result}</span>
                                    <span className="font-mono text-[13px]">{log.action}</span>
                                    {log.deployment_name && <span style={{ color: 'var(--muted)' }}>{log.deployment_name}</span>}
                                    {log.target_label && <span style={{ color: 'var(--muted)' }}>· {log.target_label}</span>}
                                    <span className="ml-auto text-xs" style={{ color: 'var(--faint)' }}>{formatDateTime(log.created_at)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </section>
        </OwnerLayout>
    )
}
