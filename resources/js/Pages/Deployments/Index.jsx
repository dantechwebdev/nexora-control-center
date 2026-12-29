import { Head, Link, router } from '@inertiajs/react'
import OwnerLayout from '../../components/OwnerLayout'
import { HealthBadge, ServiceBadge, formatDateTime } from '../../components/ui'

export default function Index({ deployments }) {
    return (
        <OwnerLayout>
            <Head title="Deployments" />
            <div className="page-header">
                <div>
                    <h1 className="page-title">Deployments</h1>
                    <p className="page-subtitle">Registered SRMS school instances and their last known health.</p>
                </div>
                <Link href="/deployments/create" className="btn-primary">Register deployment</Link>
            </div>

            <section className="panel">
                {deployments.length === 0 ? (
                    <div className="panel-body pt-5">
                        <p className="text-sm" style={{ color: 'var(--muted)' }}>
                            No deployments registered yet.
                        </p>
                    </div>
                ) : (
                    <div className="table-wrapper">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th>School</th>
                                    <th>Registry status</th>
                                    <th>Health</th>
                                    <th>Service</th>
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
                                        </td>
                                        <td><span className="badge-gray">{d.status}</span></td>
                                        <td><HealthBadge status={d.last_health_status} /></td>
                                        <td><ServiceBadge status={d.service_status} /></td>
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
                                            <Link href={`/deployments/${d.id}/edit`} className="btn-ghost btn-sm">Edit</Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </OwnerLayout>
    )
}
