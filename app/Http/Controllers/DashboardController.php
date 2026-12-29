<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Deployment;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $deployments = Deployment::query()->orderBy('name')->get();

        return Inertia::render('Dashboard', [
            'deployments' => $deployments->map->toOwnerArray()->values(),
            'stats' => [
                'total' => $deployments->count(),
                'healthy' => $deployments->where('last_health_status', 'ok')->count(),
                'error' => $deployments->where('last_health_status', 'error')->count(),
                'unknown' => $deployments->where('last_health_status', 'unknown')->count(),
            ],
            'recentAudit' => AuditLog::query()->latest()->limit(8)->get()
                ->map(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'result' => $log->result,
                    'deployment_name' => $log->deployment_name,
                    'target_label' => $log->target_label,
                    'operator_email' => $log->operator_email,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->values(),
        ]);
    }
}
