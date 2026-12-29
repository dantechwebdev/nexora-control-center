<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Deployment;
use App\Services\SrmsManagementClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Live operations against one school instance via the signed management API.
 * Every action is audit-logged (success and failure); temp credentials are
 * flashed for one-time display and never logged.
 */
class DeploymentActionController extends Controller
{
    public function __construct(private readonly SrmsManagementClient $client) {}

    /** Detail page: live health fetch with a graceful error state. */
    public function show(Request $request, Deployment $deployment): Response
    {
        $result = $this->client->refreshHealth($deployment, $request->user()->email);

        AuditLog::record('manage.health_checked', $result['ok'] ? 'success' : 'failure',
            $deployment, 'deployment', $deployment->id, $deployment->name,
            $result['ok'] ? ['version' => $result['data']['version'] ?? null]
                          : ['error' => $result['error'], 'status' => $result['status']],
            $request);

        return Inertia::render('Deployments/Show', [
            'deployment' => $deployment->fresh()->toOwnerArray(),
            'health' => $result['ok'] ? $result['data'] : null,
            'healthError' => $result['ok'] ? null : $result['error'],
            'serviceStatuses' => config('nexora.service_statuses'),
            'moduleLevels' => config('nexora.module_levels'),
        ]);
    }

    public function refreshHealth(Request $request, Deployment $deployment): RedirectResponse
    {
        $result = $this->client->refreshHealth($deployment, $request->user()->email);

        AuditLog::record('manage.health_checked', $result['ok'] ? 'success' : 'failure',
            $deployment, 'deployment', $deployment->id, $deployment->name,
            $result['ok'] ? ['version' => $result['data']['version'] ?? null]
                          : ['error' => $result['error'], 'status' => $result['status']],
            $request);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok']
                ? "\"{$deployment->name}\" is reachable."
                : "Health check failed for \"{$deployment->name}\": {$result['error']}",
        );
    }

    public function issueBootstrap(Request $request, Deployment $deployment): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $result = $this->client->issueBootstrap(
            $deployment, $request->user()->email,
            $validated['email'] ?? null, $validated['name'] ?? null,
        );

        return $this->credentialResult($request, $deployment, $result,
            'manage.admin_bootstrap_issued', 'Bootstrap credential issued');
    }

    public function resetAdmin(Request $request, Deployment $deployment, string $adminId): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', 'string']]);

        $admin = $this->findAdmin($request, $deployment, $adminId);
        if ($admin === null) {
            return back()->with('error', 'Could not verify that admin on the instance. Nothing was changed.');
        }
        if (! $this->confirmationMatchesAdmin($request->input('confirmation'), $admin)) {
            AuditLog::record('manage.admin_reset_bootstrap', 'failure', $deployment,
                'admin', $adminId, $this->adminLabel($admin),
                ['reason' => 'confirmation_mismatch'], $request);

            return back()->withErrors([
                'confirmation' => 'Type the admin\'s email or login ID exactly to reset them to bootstrap.',
            ]);
        }

        $result = $this->client->resetAdminBootstrap($deployment, $request->user()->email, $adminId);

        return $this->credentialResult($request, $deployment, $result,
            'manage.admin_reset_bootstrap', 'Admin reset to bootstrap', $adminId, $this->adminLabel($admin));
    }

    public function deleteAdmin(Request $request, Deployment $deployment, string $adminId): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', 'string']]);

        $admin = $this->findAdmin($request, $deployment, $adminId);
        if ($admin === null) {
            return back()->with('error', 'Could not verify that admin on the instance. Nothing was deleted.');
        }
        if (! $this->confirmationMatchesAdmin($request->input('confirmation'), $admin)) {
            AuditLog::record('manage.admin_deleted', 'failure', $deployment,
                'admin', $adminId, $this->adminLabel($admin),
                ['reason' => 'confirmation_mismatch'], $request);

            return back()->withErrors([
                'confirmation' => 'Type the admin\'s email or login ID exactly to delete the account.',
            ]);
        }

        $result = $this->client->deleteAdmin($deployment, $request->user()->email, $adminId);

        AuditLog::record('manage.admin_deleted', $result['ok'] ? 'success' : 'failure',
            $deployment, 'admin', $adminId, $this->adminLabel($admin),
            $result['ok'] ? [] : ['error' => $result['error'], 'status' => $result['status']],
            $request);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok']
                ? "Admin {$this->adminLabel($admin)} deleted from \"{$deployment->name}\"."
                : "Delete failed: {$result['error']}",
        );
    }

    public function resetModule(Request $request, Deployment $deployment, string $level): RedirectResponse
    {
        return $this->moduleAction($request, $deployment, $level, destructiveDelete: false);
    }

    public function deleteModule(Request $request, Deployment $deployment, string $level): RedirectResponse
    {
        return $this->moduleAction($request, $deployment, $level, destructiveDelete: true);
    }

    public function updateServiceStatus(Request $request, Deployment $deployment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(config('nexora.service_statuses'))],
        ]);

        $result = $this->client->setServiceStatus($deployment, $request->user()->email, $validated['status']);

        AuditLog::record('manage.service_status_updated', $result['ok'] ? 'success' : 'failure',
            $deployment, 'deployment', $deployment->id, $deployment->name,
            ['status' => $validated['status']]
                + ($result['ok'] ? [] : ['error' => $result['error'], 'http_status' => $result['status']]),
            $request);

        if ($result['ok']) {
            $this->client->refreshHealth($deployment, $request->user()->email);
        }

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok']
                ? "Service status for \"{$deployment->name}\" set to {$validated['status']}."
                : "Could not update service status: {$result['error']}",
        );
    }

    public function updateEntitlements(Request $request, Deployment $deployment): RedirectResponse
    {
        $validated = $request->validate([
            'plan' => ['required', 'string', 'max:60'],
            'features' => ['present', 'array'],
            'features.*' => ['boolean'],
        ]);

        // Feature keys are identifiers, not free text.
        foreach (array_keys($validated['features']) as $key) {
            if (! preg_match('/^[a-z][a-z0-9_.-]{0,63}$/', (string) $key)) {
                return back()->withErrors(['features' => "Invalid feature key: {$key}"]);
            }
        }

        $features = array_map(fn ($v) => (bool) $v, $validated['features']);
        $result = $this->client->setEntitlements(
            $deployment, $request->user()->email, $validated['plan'], $features);

        AuditLog::record('manage.entitlements_updated', $result['ok'] ? 'success' : 'failure',
            $deployment, 'deployment', $deployment->id, $deployment->name,
            ['plan' => $validated['plan'], 'features' => $features]
                + ($result['ok'] ? [] : ['error' => $result['error'], 'http_status' => $result['status']]),
            $request);

        if ($result['ok']) {
            $this->client->refreshHealth($deployment, $request->user()->email);
        }

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok']
                ? "Entitlements pushed to \"{$deployment->name}\" (plan: {$validated['plan']})."
                : "Could not push entitlements: {$result['error']}",
        );
    }

    private function moduleAction(Request $request, Deployment $deployment, string $level, bool $destructiveDelete): RedirectResponse
    {
        abort_unless(in_array($level, config('nexora.module_levels'), true), 404);
        $request->validate(['confirmation' => ['required', 'string']]);

        $action = $destructiveDelete ? 'manage.module_deleted' : 'manage.module_reset';
        $verb = $destructiveDelete ? 'delete' : 'reset';

        if ($request->input('confirmation') !== $level) {
            AuditLog::record($action, 'failure', $deployment,
                'module', $level, ucfirst($level),
                ['reason' => 'confirmation_mismatch'], $request);

            return back()->withErrors([
                'confirmation' => "Type \"{$level}\" exactly to {$verb} the ".ucfirst($level).' module.',
            ]);
        }

        $result = $destructiveDelete
            ? $this->client->deleteModule($deployment, $request->user()->email, $level)
            : $this->client->resetModule($deployment, $request->user()->email, $level);

        AuditLog::record($action, $result['ok'] ? 'success' : 'failure',
            $deployment, 'module', $level, ucfirst($level),
            $result['ok'] ? [] : ['error' => $result['error'], 'status' => $result['status']],
            $request);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok']
                ? ucfirst($level)." module {$verb} on \"{$deployment->name}\"."
                    .($destructiveDelete ? ' Its admins were deleted.' : ' Its admins returned to bootstrap.')
                : "Module {$verb} failed: {$result['error']}",
        );
    }

    /**
     * Shared handling for actions that return a one-time temp credential.
     * The credential is flashed once for display; only its identifiers
     * (never the password) enter the audit log.
     */
    private function credentialResult(
        Request $request,
        Deployment $deployment,
        array $result,
        string $action,
        string $label,
        string|int|null $targetId = null,
        ?string $targetLabel = null,
    ): RedirectResponse {
        $data = $result['data'] ?? [];
        $targetId ??= $data['id'] ?? null;
        $targetLabel ??= $data['login_id'] ?? $data['email'] ?? null;

        AuditLog::record($action, $result['ok'] ? 'success' : 'failure',
            $deployment, 'admin', $targetId, $targetLabel,
            $result['ok']
                ? ['email' => $data['email'] ?? null, 'login_id' => $data['login_id'] ?? null]
                : ['error' => $result['error'], 'status' => $result['status']],
            $request);

        if (! $result['ok']) {
            return back()->with('error', "{$label} failed: {$result['error']}");
        }

        return back()
            ->with('success', "{$label} for \"{$deployment->name}\". Copy the temp credential now — it is shown once.")
            ->with('temp_credential', [
                'label' => $label,
                'deployment_name' => $deployment->name,
                'email' => $data['email'] ?? null,
                'login_id' => $data['login_id'] ?? null,
                'temp_password' => $data['temp_password'] ?? null,
            ]);
    }

    /** Look the admin up on the instance so typed confirmation is checked
     *  against server-side truth, not client-supplied identifiers. */
    private function findAdmin(Request $request, Deployment $deployment, string $adminId): ?array
    {
        $result = $this->client->health($deployment, $request->user()->email);
        if (! $result['ok']) {
            return null;
        }

        foreach ($result['data']['admins'] ?? [] as $admin) {
            if ((string) ($admin['id'] ?? '') === (string) $adminId) {
                return $admin;
            }
        }

        return null;
    }

    private function confirmationMatchesAdmin(string $confirmation, array $admin): bool
    {
        return $confirmation !== ''
            && ($confirmation === ($admin['email'] ?? null)
                || $confirmation === ($admin['login_id'] ?? null));
    }

    private function adminLabel(array $admin): string
    {
        return $admin['login_id'] ?? $admin['email'] ?? $admin['name'] ?? 'admin';
    }
}
