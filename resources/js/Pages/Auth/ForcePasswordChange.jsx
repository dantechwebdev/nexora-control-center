import { Head, router, useForm } from '@inertiajs/react'

export default function ForcePasswordChange() {
    const { data, setData, post, processing, errors } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    })

    const submit = (e) => {
        e.preventDefault()
        post('/password/change')
    }

    return (
        <div className="flex min-h-screen items-center justify-center px-4" style={{ background: 'linear-gradient(160deg, var(--ink-950), var(--ink-800))' }}>
            <Head title="Set your password" />
            <div className="panel w-full max-w-sm px-6 py-7">
                <div className="eyebrow" style={{ color: 'var(--gold)' }}>First sign-in</div>
                <h1 className="font-display mt-1 text-xl font-semibold">Set your own password</h1>
                <p className="panel-sub mt-1">
                    The seeded password must be replaced before you can use the Control Center.
                </p>

                <form onSubmit={submit} className="mt-6 space-y-4">
                    <div>
                        <label className="label" htmlFor="current_password">Seeded password</label>
                        <input
                            id="current_password"
                            type="password"
                            className={`input ${errors.current_password ? 'input-error' : ''}`}
                            value={data.current_password}
                            onChange={(e) => setData('current_password', e.target.value)}
                            autoComplete="current-password"
                            autoFocus
                            required
                        />
                        {errors.current_password && <p className="form-error">{errors.current_password}</p>}
                    </div>
                    <div>
                        <label className="label" htmlFor="password">New password (10+ characters)</label>
                        <input
                            id="password"
                            type="password"
                            className={`input ${errors.password ? 'input-error' : ''}`}
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            autoComplete="new-password"
                            required
                        />
                        {errors.password && <p className="form-error">{errors.password}</p>}
                    </div>
                    <div>
                        <label className="label" htmlFor="password_confirmation">Confirm new password</label>
                        <input
                            id="password_confirmation"
                            type="password"
                            className="input"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            autoComplete="new-password"
                            required
                        />
                    </div>
                    <button type="submit" className="btn-primary w-full" disabled={processing}>
                        {processing ? 'Saving…' : 'Save password and continue'}
                    </button>
                    <button
                        type="button"
                        className="btn-ghost w-full"
                        onClick={() => router.post('/logout')}
                    >
                        Sign out
                    </button>
                </form>
            </div>
        </div>
    )
}
