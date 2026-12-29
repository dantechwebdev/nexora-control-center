# Nexora Control Center

Owner console for the fleet of independent SRMS school deployments. Each school
is its own SRMS instance + database; this app manages them **externally** —
deployments registry, admin credential lifecycle, module reset/delete, service
status, entitlements, and an owner audit log. It is never a Super Admin inside
a school and never holds pupil/student records: only roster/health/entitlement
metadata crosses the management channel.

Design plan: `../nexora-control-center-plan.md` (workspace root).

## Stack

- Laravel 12 + Inertia/React 18 + Tailwind 3 (versions mirror SRMS)
- SQLite locally; Postgres-ready (`DB_CONNECTION=pgsql` + `DB_URL`, e.g. Neon)
- Vercel serverless prep mirroring SRMS (`api/index.php`, `vercel.json`,
  trust proxies, `/tmp` caches, database sessions, array cache, sync queue)
- Same operations-desk design tokens as SRMS (deep-ink sidebar, one blue
  accent, gold for attention)

## Management API contract (SRMS side)

Every call is HMAC-signed with the per-deployment management key:

```
X-Nexora-Timestamp: <unix seconds>
X-Nexora-Nonce: <uuid>
X-Nexora-Operator: <owner email>
X-Nexora-Signature: hex hmac_sha256(key,
    timestamp + "." + nonce + "." + METHOD + "." + path + "." + sha256_hex(body))
```

`path` is the URL path only (e.g. `/manage/health`); `body` is the exact
request body bytes (empty for GET/DELETE).

| Call | Purpose |
| --- | --- |
| `GET /manage/health` | `{app, version, modules:[{level,initialized,admin_count}], admins:[{id,name,email,login_id,level,active,bootstrap}], service_status, entitlements}` |
| `POST /manage/admins/bootstrap` `{email?, name?}` | Issue bootstrap credential → `{id, email, login_id, temp_password}` |
| `POST /manage/admins/{id}/reset-bootstrap` | Reset admin to bootstrap (new temp credential) |
| `DELETE /manage/admins/{id}` | Delete admin account |
| `POST /manage/modules/{level}/reset` | Wipe module data, admins → bootstrap |
| `DELETE /manage/modules/{level}` | Wipe module data + delete module admins |
| `PUT /manage/service-status` `{status}` | `active \| renewal_due \| grace \| suspended \| archived` |
| `PUT /manage/entitlements` `{plan, features}` | Plan + feature-toggle map |

Safety rules implemented here:

- Management keys are **encrypted at rest** (Laravel Crypt / `APP_KEY`),
  never sent to the browser, never logged.
- Temp credentials are shown **once** (session flash) and never audit-logged.
- Destructive actions require **typed confirmation**, re-checked server-side
  (admin delete/reset: the admin's email or login ID, verified against the
  instance roster; module reset/delete: the level name; registry removal:
  the deployment name).
- Every action — success and failure — lands in the **owner audit log**.
- Owner auth only: seeded from env, forced password change on first login,
  login throttling, **no public registration**.

## Local development

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
# set OWNER_EMAIL / OWNER_PASSWORD in .env (and optionally DEPLOYMENT1_*)
php artisan migrate --seed
npm run build        # or: npm run dev
php artisan serve
```

Tests (SQLite in-memory, HTTP faked):

```bash
php vendor/bin/phpunit
```

## Environment variables

| Variable | Required | Notes |
| --- | --- | --- |
| `APP_KEY` | yes | `php artisan key:generate`. Also encrypts management keys — **losing/rotating it makes stored keys unreadable**; back it up. |
| `APP_URL` | yes | Public URL of the console. |
| `OWNER_EMAIL` / `OWNER_PASSWORD` | yes (first seed) | Seeded owner; forced to change password at first login. Re-seeding never overwrites. After first login the env password can be removed/rotated. |
| `OWNER_NAME` | no | Display name (default `Nexora Owner`). |
| `DEPLOYMENT1_NAME` / `DEPLOYMENT1_URL` / `DEPLOYMENT1_KEY` | no | Seeds school #1 if all three are set. Key must match the key configured on that SRMS instance. |
| `DB_CONNECTION` | prod: `pgsql` | `sqlite` locally. `vercel.json` already sets `pgsql`. |
| `DB_URL` | prod | Postgres URL (e.g. Neon). `DB_SSLMODE=require` is set in `vercel.json`. |
| `NEXORA_MANAGE_TIMEOUT` / `NEXORA_MANAGE_CONNECT_TIMEOUT` | no | Management API timeouts in seconds (defaults 8 / 4). |

`vercel.json` also pins `APP_ENV=production`, `APP_DEBUG=false`, `/tmp` cache
paths, `SESSION_DRIVER=database`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`,
`LOG_CHANNEL=stderr`.

## Deploy (Vercel + Neon, mirroring SRMS)

1. Create a Neon Postgres database for the Control Center (its own database —
   never a school's).
2. Create the Vercel project from this repo. `vercel.json` handles the
   `vercel-php` runtime, build (`npm run build`), and routing.
3. Set env vars in Vercel: `APP_KEY`, `APP_URL`, `DB_URL`,
   `OWNER_EMAIL`, `OWNER_PASSWORD`, and optionally `DEPLOYMENT1_*`.
   Keep secrets in Vercel env settings only — never in git or chat.
4. Run migrations + seed against Neon from a machine with PHP:
   ```bash
   DB_CONNECTION=pgsql DB_URL=<neon-url> DB_SSLMODE=require \
   OWNER_EMAIL=... OWNER_PASSWORD=... \
   php artisan migrate --force --seed
   ```
   (Include `DEPLOYMENT1_*` here too if seeding school #1.)
5. Deploy, open the console, sign in as the owner, and set a new password
   (forced). Then open school #1 — the detail page runs a live signed health
   check; if it errors, verify the instance URL and that both sides hold the
   same management key.
6. After first login, remove `OWNER_PASSWORD` (and `DEPLOYMENT1_KEY` if used)
   from Vercel env — they are only needed for seeding. The stored management
   key stays encrypted in the database.

## Structure

```
app/Http/Controllers/        Auth (login, forced password change), Dashboard,
                             DeploymentController (registry CRUD),
                             DeploymentActionController (live instance ops),
                             AuditLogController
app/Services/                SrmsManagementClient (signed HTTP, health cache)
app/Models/                  User, Deployment (encrypted key), AuditLog
config/nexora.php            Owner/deployment seed env, timeouts, enums
database/migrations/         must_change_password, deployments, audit_logs
resources/js/Pages/          Auth, Dashboard, Deployments (Index/Form/Show), Audit
resources/js/components/     OwnerLayout (deep-ink sidebar), ui (badges, typed-confirm modal)
api/index.php, vercel.json   Vercel serverless entry (mirrors SRMS)
tests/Feature/               OwnerAuth, DeploymentRegistry, SignedClient, DeploymentActions
```
