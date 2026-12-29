import { Head, useForm } from '@inertiajs/react'

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    })

    const submit = (e) => {
        e.preventDefault()
        post('/login')
    }

    return (
        <div className="flex min-h-screen items-center justify-center px-4" style={{ background: 'linear-gradient(160deg, var(--ink-950), var(--ink-800))' }}>
            <Head title="Sign in" />
            <div className="panel w-full max-w-sm px-6 py-7">
                <div className="eyebrow" style={{ color: 'var(--gold)' }}>Nexora</div>
                <h1 className="font-display mt-1 text-xl font-semibold">Control Center</h1>
                <p className="panel-sub mt-1">Owner sign-in. There is no public registration.</p>

                <form onSubmit={submit} className="mt-6 space-y-4">
                    <div>
                        <label className="label" htmlFor="email">Email</label>
                        <input
                            id="email"
                            type="email"
                            className={`input ${errors.email ? 'input-error' : ''}`}
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            autoComplete="username"
                            autoFocus
                            required
                        />
                        {errors.email && <p className="form-error">{errors.email}</p>}
                    </div>
                    <div>
                        <label className="label" htmlFor="password">Password</label>
                        <input
                            id="password"
                            type="password"
                            className={`input ${errors.password ? 'input-error' : ''}`}
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            autoComplete="current-password"
                            required
                        />
                        {errors.password && <p className="form-error">{errors.password}</p>}
                    </div>
                    <label className="flex items-center gap-2 text-sm" style={{ color: 'var(--muted)' }}>
                        <input
                            type="checkbox"
                            checked={data.remember}
                            onChange={(e) => setData('remember', e.target.checked)}
                        />
                        Keep me signed in
                    </label>
                    <button type="submit" className="btn-primary w-full" disabled={processing}>
                        {processing ? 'Signing in…' : 'Sign in'}
                    </button>
                </form>
            </div>
        </div>
    )
}
