import { Head, Link, router } from '@inertiajs/react'
import OwnerLayout from '../../components/OwnerLayout'
import { formatDateTime } from '../../components/ui'

export default function Index({ logs, filters, actions }) {
    const apply = (patch) => {
        router.get('/audit', { ...filters, ...patch }, { preserveState: true, replace: true })
    }

    return (
        <OwnerLayout>
            <Head title="Audit log" />
            <div className="page-header">
                <div>
                    <h1 className="page-title">Audit log</h1>
                    <p className="page-subtitle">
                        Every owner action and its result. Secrets and temp passwords are never logged.
                    </p>
                </div>
            </div>

            <div className="mb-4 flex flex-wrap gap-2">
                <select
                    className="input w-auto"
                    value={filters.action || ''}
                    onChange={(e) => apply({ action: e.target.value || undefined })}
                    aria-label="Filter by action"
                >
                    <option value="">All actions</option>
                    {actions.map((a) => <option key={a} value={a}>{a}</option>)}
                </select>
                <select
                    className="input w-auto"
                    value={filters.result || ''}
                    onChange={(e) => apply({ result: e.target.value || undefined })}
                    aria-label="Filter by result"
                >
                    <option value="">All results</option>
                    <option value="success">Success</option>
                    <option value="failure">Failure</option>
                </select>
            </div>

            <section className="panel">
                {logs.data.length === 0 ? (
                    <div className="panel-body pt-5">
                        <p className="text-sm" style={{ color: 'var(--muted)' }}>No audit entries match.</p>
                    </div>
                ) : (
                    <div className="table-wrapper">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th>When</th>
                                    <th>Action</th>
                                    <th>Result</th>
                                    <th>Deployment</th>
                                    <th>Target</th>
                                    <th>Operator</th>
                                </tr>
                            </thead>
                            <tbody>
                                {logs.data.map((log) => (
                                    <tr key={log.id}>
                                        <td className="whitespace-nowrap text-[13px]" style={{ color: 'var(--muted)' }}>
                                            {formatDateTime(log.created_at)}
                                        </td>
                                        <td className="font-mono text-[13px]">{log.action}</td>
                                        <td>
                                            <span className={log.result === 'success' ? 'badge-green' : 'badge-red'}>
                                                {log.result}
                                            </span>
                                        </td>
                                        <td>{log.deployment_name || '—'}</td>
                                        <td>
                                            {log.target_label || '—'}
                                            {log.details && Object.keys(log.details).length > 0 && (
                                                <div className="max-w-xs truncate font-mono text-[11px]" style={{ color: 'var(--faint)' }}
                                                    title={JSON.stringify(log.details)}>
                                                    {JSON.stringify(log.details)}
                                                </div>
                                            )}
                                        </td>
                                        <td className="text-[13px]" style={{ color: 'var(--muted)' }}>{log.operator_email || '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            {logs.links?.length > 3 && (
                <nav className="mt-4 flex flex-wrap gap-1" aria-label="Pagination">
                    {logs.links.map((link, i) => (
                        link.url ? (
                            <Link
                                key={i}
                                href={link.url}
                                className={`btn-sm ${link.active ? 'btn-primary' : 'btn-secondary'}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span key={i} className="btn-secondary btn-sm opacity-50"
                                dangerouslySetInnerHTML={{ __html: link.label }} />
                        )
                    ))}
                </nav>
            )}
        </OwnerLayout>
    )
}
