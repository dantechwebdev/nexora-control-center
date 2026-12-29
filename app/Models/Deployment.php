<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deployment extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'base_url',
        'management_key',
        'status',
        'notes',
        'last_health_status',
        'last_health_at',
        'last_health_payload',
        'last_health_error',
    ];

    /** The management key must never reach the browser, logs, or JSON. */
    protected $hidden = [
        'management_key',
    ];

    protected function casts(): array
    {
        return [
            // Encrypted at rest with Laravel Crypt (APP_KEY).
            'management_key' => 'encrypted',
            'last_health_at' => 'datetime',
            'last_health_payload' => 'array',
        ];
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function normalizedBaseUrl(): string
    {
        return rtrim($this->base_url, '/');
    }

    /** Props safe to send to Inertia (no key, ever). */
    public function toOwnerArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'base_url' => $this->base_url,
            'status' => $this->status,
            'notes' => $this->notes,
            'last_health_status' => $this->last_health_status,
            'last_health_at' => $this->last_health_at?->toIso8601String(),
            'last_health_error' => $this->last_health_error,
            'app_version' => $this->last_health_payload['version'] ?? null,
            'service_status' => $this->last_health_payload['service_status'] ?? null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
