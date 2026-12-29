<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Deployment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DeploymentController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Deployments/Index', [
            'deployments' => Deployment::query()->orderBy('name')->get()
                ->map->toOwnerArray()->values(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Deployments/Form', ['deployment' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateDeployment($request, keyRequired: true);

        $deployment = Deployment::create($validated);

        AuditLog::record('deployment.created', 'success', $deployment,
            'deployment', $deployment->id, $deployment->name,
            ['base_url' => $deployment->base_url, 'status' => $deployment->status],
            $request);

        return redirect()->route('deployments.show', $deployment)
            ->with('success', "Deployment \"{$deployment->name}\" registered.");
    }

    public function edit(Deployment $deployment): Response
    {
        // The management key is never sent to the browser; leaving the field
        // blank on update keeps the stored key.
        return Inertia::render('Deployments/Form', [
            'deployment' => $deployment->toOwnerArray(),
        ]);
    }

    public function update(Request $request, Deployment $deployment): RedirectResponse
    {
        $validated = $this->validateDeployment($request, keyRequired: false);

        $keyRotated = ! empty($validated['management_key'] ?? null);
        if (! $keyRotated) {
            unset($validated['management_key']);
        }

        $deployment->update($validated);

        AuditLog::record('deployment.updated', 'success', $deployment,
            'deployment', $deployment->id, $deployment->name,
            ['base_url' => $deployment->base_url, 'status' => $deployment->status,
                'management_key_rotated' => $keyRotated],
            $request);

        return redirect()->route('deployments.show', $deployment)
            ->with('success', "Deployment \"{$deployment->name}\" updated.");
    }

    public function destroy(Request $request, Deployment $deployment): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', 'string']]);

        if ($request->input('confirmation') !== $deployment->name) {
            AuditLog::record('deployment.deleted', 'failure', $deployment,
                'deployment', $deployment->id, $deployment->name,
                ['reason' => 'confirmation_mismatch'], $request);

            return back()->withErrors([
                'confirmation' => 'Type the deployment name exactly to remove it from the registry.',
            ]);
        }

        $name = $deployment->name;
        // Audit first (deployment_id nulls out on delete, name is kept).
        AuditLog::record('deployment.deleted', 'success', $deployment,
            'deployment', $deployment->id, $name, [], $request);
        $deployment->delete();

        return redirect()->route('dashboard')
            ->with('success', "Deployment \"{$name}\" removed from the registry. The school instance itself was not touched.");
    }

    private function validateDeployment(Request $request, bool $keyRequired): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['required', 'url:http,https', 'max:255'],
            'management_key' => [$keyRequired ? 'required' : 'nullable', 'string', 'min:16', 'max:512'],
            'status' => ['required', Rule::in(['active', 'maintenance', 'archived'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
