<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'operator_email',
        'deployment_id',
        'deployment_name',
        'action',
        'target_type',
        'target_id',
        'target_label',
        'result',
        'details',
        'ip_address',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function deployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class);
    }

    /**
     * Record one owner action. Callers must pass sanitized details only:
     * no management keys, no temp passwords, no credentials of any kind.
     */
    public static function record(
        string $action,
        string $result,
        ?Deployment $deployment = null,
        ?string $targetType = null,
        string|int|null $targetId = null,
        ?string $targetLabel = null,
        array $details = [],
        ?Request $request = null,
    ): self {
        $user = $request?->user() ?? auth()->user();

        return static::create([
            'user_id' => $user?->id,
            'operator_email' => $user?->email ?? ($details['operator_email'] ?? null),
            'deployment_id' => $deployment?->id,
            'deployment_name' => $deployment?->name,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId !== null ? (string) $targetId : null,
            'target_label' => $targetLabel,
            'result' => $result,
            'details' => $details ?: null,
            'ip_address' => $request?->ip() ?? request()?->ip(),
        ]);
    }
}
