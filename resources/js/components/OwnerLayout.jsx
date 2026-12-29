import { Link, router, usePage } from '@inertiajs/react'
import { useState } from 'react'

const nav = [
    { label: 'Overview', items: [{ label: 'Dashboard', href: '/', match: (p) => p === '/' }] },
    {
        label: 'Fleet',
        items: [
            { label: 'Deployments', href: '/deployments', match: (p) => p.startsWith('/deployments') },
            { label: 'Audit log', href: '/audit', match: (p) => p.startsWith('/audit') },
        ],
    },
]

export default function OwnerLayout({ title, children }) {
    const { auth, flash } = usePage().props
    const path = window.location.pathname
    const [open, setOpen] = useState(false)
    const [credentialDismissed, setCredentialDismissed] = useState(false)
    const [copied, setCopied] = useState('')

    const copy = async (label, value) => {
        try {
            await navigator.clipboard.writeText(value)
            setCopied(label)
            setTimeout(() => setCopied(''), 2000)
        } catch {
            setCopied('')
        }
    }

    const cred = flash?.temp_credential

    return (
        <div className="min-h-screen lg:flex" style={{ background: 'var(--canvas)' }}>
            {/* Deep-ink sidebar (operations desk, mirrors SRMS AdminLayout) */}
            <aside
                className={`${open ? 'block' : 'hidden'} lg:block lg:sticky lg:top-0 lg:h-screen w-full lg:w-60 shrink-0`}
                style={{ background: 'linear-gradient(180deg, var(--ink-950), var(--ink-900))' }}
            >
                <div className="flex h-full flex-col px-3 py-5">
                    <Link href="/" className="px-3">
                        <div className="font-display text-[17px] font-semibold text-white">Nexora</div>
                        <div className="text-[11px] font-semibold uppercase tracking-[0.12em]" style={{ color: 'var(--gold)' }}>
                            Control Center
                        </div>
                    </Link>

                    <nav className="mt-8 flex-1 space-y-6">
                        {nav.map((group) => (
                            <div key={group.label}>
                                <div className="sidebar-group-label">{group.label}</div>
                                <div className="mt-1 space-y-0.5">
                                    {group.items.map((item) => (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            className={`sidebar-link ${item.match(path) ? 'active' : ''}`}
                                        >
                                            {item.label}
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </nav>

                    <div className="border-t px-3 pt-4" style={{ borderColor: 'rgb(255 255 255 / 0.08)' }}>
                        <div className="truncate text-[13px] font-medium text-white">{auth?.user?.name}</div>
                        <div className="truncate text-xs" style={{ color: '#8fa5bd' }}>{auth?.user?.email}</div>
                        <button
                            type="button"
                            className="mt-3 text-[13px] font-medium"
                            style={{ color: '#b8c7d9' }}
                            onClick={() => router.post('/logout')}
                        >
                            Sign out
                        </button>
                    </div>
                </div>
            </aside>

            <div className="min-w-0 flex-1">
                <header className="flex items-center gap-3 px-4 py-3 lg:hidden">
                    <button type="button" className="btn-secondary btn-sm" onClick={() => setOpen(!open)}>
                        Menu
                    </button>
                    <span className="font-display font-semibold">Nexora Control Center</span>
                </header>

                <main className="mx-auto w-full max-w-6xl px-4 py-6 lg:px-8 lg:py-8">
                    {flash?.success && (
                        <div className="mb-5 rounded-lg border px-4 py-3 text-sm" style={{ background: '#e7f6ec', borderColor: '#bbdfc6', color: '#166534' }}>
                            {flash.success}
                        </div>
                    )}
                    {flash?.error && (
                        <div className="mb-5 rounded-lg border px-4 py-3 text-sm" style={{ background: '#fdecec', borderColor: '#f3c2c2', color: '#991b1b' }}>
                            {flash.error}
                        </div>
                    )}

                    {cred && !credentialDismissed && (
                        <div className="panel mb-5 px-5 py-4" style={{ borderColor: 'var(--gold)', background: '#fffaf0' }}>
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <div className="eyebrow" style={{ color: 'var(--gold)' }}>Shown once — copy it now</div>
                                    <div className="panel-title mt-1">{cred.label} · {cred.deployment_name}</div>
                                    <p className="panel-sub">Give this to the school admin. It is not stored anywhere in the Control Center.</p>
                                </div>
                                <button type="button" className="btn-ghost btn-sm" onClick={() => setCredentialDismissed(true)}>
                                    Dismiss
                                </button>
                            </div>
                            <dl className="mt-3 space-y-2 text-sm">
                                {cred.login_id && (
                                    <div className="flex flex-wrap items-center gap-2">
                                        <dt className="w-32 font-medium">Login ID</dt>
                                        <dd className="font-mono">{cred.login_id}</dd>
                                        <button type="button" className="btn-secondary btn-sm" onClick={() => copy('login', cred.login_id)}>
                                            {copied === 'login' ? 'Copied' : 'Copy'}
                                        </button>
                                    </div>
                                )}
                                {cred.email && (
                                    <div className="flex flex-wrap items-center gap-2">
                                        <dt className="w-32 font-medium">Email</dt>
                                        <dd className="font-mono">{cred.email}</dd>
                                        <button type="button" className="btn-secondary btn-sm" onClick={() => copy('email', cred.email)}>
                                            {copied === 'email' ? 'Copied' : 'Copy'}
                                        </button>
                                    </div>
                                )}
                                {cred.temp_password && (
                                    <div className="flex flex-wrap items-center gap-2">
                                        <dt className="w-32 font-medium">Temp password</dt>
                                        <dd className="font-mono">{cred.temp_password}</dd>
                                        <button type="button" className="btn-secondary btn-sm" onClick={() => copy('pw', cred.temp_password)}>
                                            {copied === 'pw' ? 'Copied' : 'Copy'}
                                        </button>
                                    </div>
                                )}
                            </dl>
                        </div>
                    )}

                    {children}
                </main>
            </div>
        </div>
    )
}
