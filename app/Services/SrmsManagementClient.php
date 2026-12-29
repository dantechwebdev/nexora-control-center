<?php

namespace App\Services;

use App\Models\Deployment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Signed client for an SRMS instance's management API.
 *
 * Contract (must match the SRMS side exactly):
 *   Headers: X-Nexora-Timestamp, X-Nexora-Nonce (uuid), X-Nexora-Operator,
 *            X-Nexora-Signature = hex hmac_sha256(
 *                key,
 *                timestamp . "." . nonce . "." . METHOD . "." . path
 *                . "." . sha256_hex(body)
 *            )
 *   path is the URL path only (e.g. /manage/health), body is the exact
 *   request body bytes (empty string for GET/DELETE).
 *
 * Every method returns:
 *   ['ok' => bool, 'status' => ?int, 'data' => ?array, 'error' => ?string]
 * and never throws for network/HTTP failures, so callers can render a
 * graceful error state and audit the failure.
 */
class SrmsManagementClient
{
    public function __construct(
        private readonly ?int $timeout = null,
        private readonly ?int $connectTimeout = null,
    ) {}

    public function health(Deployment $deployment, string $operatorEmail): array
    {
        return $this->request($deployment, $operatorEmail, 'GET', '/manage/health');
    }

    public function issueBootstrap(Deployment $deployment, string $operatorEmail, ?string $email = null, ?string $name = null): array
    {
        $payload = array_filter(
            ['email' => $email, 'name' => $name],
            fn ($v) => $v !== null && $v !== '',
        );

        return $this->request($deployment, $operatorEmail, 'POST', '/manage/admins/bootstrap', $payload);
    }

    public function resetAdminBootstrap(Deployment $deployment, string $operatorEmail, string|int $adminId): array
    {
        return $this->request($deployment, $operatorEmail, 'POST', "/manage/admins/{$adminId}/reset-bootstrap", []);
    }

    public function deleteAdmin(Deployment $deployment, string $operatorEmail, string|int $adminId): array
    {
        return $this->request($deployment, $operatorEmail, 'DELETE', "/manage/admins/{$adminId}");
    }

    public function resetModule(Deployment $deployment, string $operatorEmail, string $level): array
    {
        return $this->request($deployment, $operatorEmail, 'POST', "/manage/modules/{$level}/reset", []);
    }

    public function deleteModule(Deployment $deployment, string $operatorEmail, string $level): array
    {
        return $this->request($deployment, $operatorEmail, 'DELETE', "/manage/modules/{$level}");
    }

    public function setServiceStatus(Deployment $deployment, string $operatorEmail, string $status): array
    {
        return $this->request($deployment, $operatorEmail, 'PUT', '/manage/service-status', ['status' => $status]);
    }

    public function setEntitlements(Deployment $deployment, string $operatorEmail, string $plan, array $features): array
    {
        return $this->request($deployment, $operatorEmail, 'PUT', '/manage/entitlements', [
            'plan' => $plan,
            'features' => $features,
        ]);
    }

    /**
     * Fetch health and persist the snapshot on the deployment.
     * Returns the same result array as health().
     */
    public function refreshHealth(Deployment $deployment, string $operatorEmail): array
    {
        $result = $this->health($deployment, $operatorEmail);

        if ($result['ok'] && is_array($result['data'])) {
            $deployment->forceFill([
                'last_health_status' => 'ok',
                'last_health_at' => now(),
                'last_health_payload' => $result['data'],
                'last_health_error' => null,
            ])->save();
        } else {
            $deployment->forceFill([
                'last_health_status' => 'error',
                'last_health_at' => now(),
                'last_health_error' => $result['error'] ?? 'Health check failed.',
            ])->save();
        }

        return $result;
    }

    private function request(
        Deployment $deployment,
        string $operatorEmail,
        string $method,
        string $path,
        ?array $payload = null,
    ): array {
        $body = $payload === null ? '' : json_encode($payload, JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $nonce = (string) Str::uuid();
        $signature = hash_hmac(
            'sha256',
            $timestamp.'.'.$nonce.'.'.$method.'.'.$path.'.'.hash('sha256', $body),
            $deployment->management_key,
        );

        try {
            $pending = Http::timeout($this->timeout ?? (int) config('nexora.manage_timeout', 8))
                ->connectTimeout($this->connectTimeout ?? (int) config('nexora.manage_connect_timeout', 4))
                ->acceptJson()
                ->withHeaders([
                    'X-Nexora-Timestamp' => $timestamp,
                    'X-Nexora-Nonce' => $nonce,
                    'X-Nexora-Operator' => $operatorEmail,
                    'X-Nexora-Signature' => $signature,
                ]);

            if ($body !== '') {
                $pending = $pending->withBody($body, 'application/json');
            }

            $response = $pending->send($method, $deployment->normalizedBaseUrl().$path);
        } catch (ConnectionException $e) {
            return [
                'ok' => false,
                'status' => null,
                'data' => null,
                'error' => 'Could not reach the instance (connection failed or timed out).',
            ];
        }

        $data = $response->json();
        $data = is_array($data) ? $data : null;

        if ($response->successful()) {
            return ['ok' => true, 'status' => $response->status(), 'data' => $data ?? [], 'error' => null];
        }

        $message = $data['message'] ?? $data['error'] ?? null;

        return [
            'ok' => false,
            'status' => $response->status(),
            'data' => $data,
            'error' => is_string($message) && $message !== ''
                ? $message
                : "Instance returned HTTP {$response->status()}.",
        ];
    }
}
