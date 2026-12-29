<?php

namespace Tests\Feature;

use App\Models\Deployment;
use App\Services\SrmsManagementClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SignedClientTest extends TestCase
{
    use RefreshDatabase;

    private Deployment $deployment;

    private string $key = 'test-management-key-abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        $this->deployment = Deployment::factory()->create([
            'base_url' => 'https://school-one.example.com',
            'management_key' => $this->key,
        ]);
    }

    /** Recompute the contract signature from what was actually sent. */
    private function assertSignatureValid(Request $request, string $method, string $path): void
    {
        $timestamp = $request->header('X-Nexora-Timestamp')[0] ?? null;
        $nonce = $request->header('X-Nexora-Nonce')[0] ?? null;
        $operator = $request->header('X-Nexora-Operator')[0] ?? null;
        $signature = $request->header('X-Nexora-Signature')[0] ?? null;

        $this->assertNotEmpty($timestamp);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $nonce);
        $this->assertSame('owner@nexora.test', $operator);

        $expected = hash_hmac('sha256',
            $timestamp.'.'.$nonce.'.'.$method.'.'.$path.'.'.hash('sha256', $request->body()),
            $this->key);
        $this->assertSame($expected, $signature);
    }

    public function test_health_request_is_signed_per_contract(): void
    {
        Http::fake(['*' => Http::response(['app' => 'srms', 'version' => '1.2.3'], 200)]);

        $result = app(SrmsManagementClient::class)->health($this->deployment, 'owner@nexora.test');

        $this->assertTrue($result['ok']);
        $this->assertSame('1.2.3', $result['data']['version']);
        Http::assertSent(function (Request $request) {
            $this->assertSame('https://school-one.example.com/manage/health', $request->url());
            $this->assertSame('', $request->body());
            $this->assertSignatureValid($request, 'GET', '/manage/health');

            return true;
        });
    }

    public function test_post_body_is_signed_exactly_as_sent(): void
    {
        Http::fake(['*' => Http::response(['id' => 9, 'login_id' => 'boot-9', 'temp_password' => 'x'], 201)]);

        $result = app(SrmsManagementClient::class)
            ->issueBootstrap($this->deployment, 'owner@nexora.test', 'a@school.test', 'Ada');

        $this->assertTrue($result['ok']);
        Http::assertSent(function (Request $request) {
            $this->assertSame('https://school-one.example.com/manage/admins/bootstrap', $request->url());
            $this->assertSame(['email' => 'a@school.test', 'name' => 'Ada'], json_decode($request->body(), true));
            $this->assertSignatureValid($request, 'POST', '/manage/admins/bootstrap');

            return true;
        });
    }

    public function test_delete_and_put_paths_are_signed(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $client = app(SrmsManagementClient::class);

        $client->deleteAdmin($this->deployment, 'owner@nexora.test', 42);
        $client->deleteModule($this->deployment, 'owner@nexora.test', 'primary');
        $client->setServiceStatus($this->deployment, 'owner@nexora.test', 'suspended');
        $client->setEntitlements($this->deployment, 'owner@nexora.test', 'premium', ['sms' => true]);

        $seen = [];
        Http::assertSent(function (Request $request) use (&$seen) {
            $seen[] = $request->method().' '.parse_url($request->url(), PHP_URL_PATH);
            $this->assertSignatureValid($request, $request->method(), parse_url($request->url(), PHP_URL_PATH));

            return true;
        });
        $this->assertSame([
            'DELETE /manage/admins/42',
            'DELETE /manage/modules/primary',
            'PUT /manage/service-status',
            'PUT /manage/entitlements',
        ], $seen);
    }

    public function test_http_error_returns_graceful_failure(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Bad signature'], 401)]);

        $result = app(SrmsManagementClient::class)->health($this->deployment, 'owner@nexora.test');

        $this->assertFalse($result['ok']);
        $this->assertSame(401, $result['status']);
        $this->assertSame('Bad signature', $result['error']);
    }

    public function test_connection_failure_returns_graceful_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $result = app(SrmsManagementClient::class)->health($this->deployment, 'owner@nexora.test');

        $this->assertFalse($result['ok']);
        $this->assertNull($result['status']);
        $this->assertStringContainsString('Could not reach', $result['error']);
    }
}
