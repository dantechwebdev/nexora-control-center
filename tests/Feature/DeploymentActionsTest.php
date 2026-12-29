<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeploymentActionsTest extends TestCase
{
    use RefreshDatabase;

    private Deployment $deployment;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->create([
            'email' => 'owner@nexora.test',
            'must_change_password' => false,
        ]);
        $this->actingAs($owner);
        $this->deployment = Deployment::factory()->create([
            'name' => 'School One',
            'base_url' => 'https://school-one.example.com',
            'management_key' => 'test-management-key-abcdef',
        ]);
    }

    private function healthPayload(): array
    {
        return [
            'app' => 'srms',
            'version' => '1.2.3',
            'modules' => [
                ['level' => 'nursery', 'initialized' => true, 'admin_count' => 1],
                ['level' => 'primary', 'initialized' => true, 'admin_count' => 1],
                ['level' => 'secondary', 'initialized' => false, 'admin_count' => 0],
            ],
            'admins' => [
                ['id' => 7, 'name' => 'Mrs Ekene', 'email' => 'ekene@school.test',
                    'login_id' => 'ekene01', 'level' => 'primary', 'active' => true, 'bootstrap' => false],
            ],
            'service_status' => 'active',
            'entitlements' => ['plan' => 'standard', 'features' => ['sms' => false]],
        ];
    }

    private function fakeInstance(array $overrides = []): void
    {
        Http::fake(array_merge([
            '*/manage/health' => Http::response($this->healthPayload(), 200),
            '*/manage/admins/bootstrap' => Http::response(
                ['id' => 9, 'email' => 'new@school.test', 'login_id' => 'boot-9', 'temp_password' => 'TempPass-123'], 201),
            '*/manage/admins/7/reset-bootstrap' => Http::response(
                ['id' => 7, 'email' => 'ekene@school.test', 'login_id' => 'ekene01', 'temp_password' => 'ResetPass-456'], 200),
            '*/manage/*' => Http::response(['ok' => true], 200),
        ], $overrides));
    }

    public function test_detail_page_fetches_live_health_and_caches_snapshot(): void
    {
        $this->fakeInstance();

        $this->get("/deployments/{$this->deployment->id}")->assertOk();

        $fresh = $this->deployment->fresh();
        $this->assertSame('ok', $fresh->last_health_status);
        $this->assertSame('1.2.3', $fresh->last_health_payload['version']);
        $this->assertNotNull($fresh->last_health_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'manage.health_checked', 'result' => 'success']);
    }

    public function test_detail_page_handles_unreachable_instance_gracefully(): void
    {
        Http::fake(['*' => Http::response(['message' => 'down'], 503)]);

        $this->get("/deployments/{$this->deployment->id}")->assertOk();

        $fresh = $this->deployment->fresh();
        $this->assertSame('error', $fresh->last_health_status);
        $this->assertSame('down', $fresh->last_health_error);
        $this->assertDatabaseHas('audit_logs', ['action' => 'manage.health_checked', 'result' => 'failure']);
    }

    public function test_issue_bootstrap_flashes_temp_credential_once_and_audits_without_secret(): void
    {
        $this->fakeInstance();

        $this->post("/deployments/{$this->deployment->id}/admins/bootstrap", [
            'email' => 'new@school.test', 'name' => 'New Admin',
        ])->assertRedirect()
            ->assertSessionHas('temp_credential', fn ($cred) => $cred['temp_password'] === 'TempPass-123'
                && $cred['login_id'] === 'boot-9');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'manage.admin_bootstrap_issued', 'result' => 'success', 'target_label' => 'boot-9',
        ]);
        $this->assertStringNotContainsString('TempPass-123', json_encode(AuditLog::all()->toArray()));
    }

    public function test_delete_admin_requires_typed_email_or_login_id(): void
    {
        $this->fakeInstance();

        $this->delete("/deployments/{$this->deployment->id}/admins/7", ['confirmation' => 'nope'])
            ->assertSessionHasErrors('confirmation');
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
        $this->assertDatabaseHas('audit_logs', ['action' => 'manage.admin_deleted', 'result' => 'failure']);

        $this->delete("/deployments/{$this->deployment->id}/admins/7", ['confirmation' => 'ekene01'])
            ->assertRedirect()->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && str_ends_with($r->url(), '/manage/admins/7'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'manage.admin_deleted', 'result' => 'success']);
    }

    public function test_reset_admin_requires_confirmation_and_flashes_new_credential(): void
    {
        $this->fakeInstance();

        $this->post("/deployments/{$this->deployment->id}/admins/7/reset-bootstrap", ['confirmation' => 'wrong'])
            ->assertSessionHasErrors('confirmation');

        $this->post("/deployments/{$this->deployment->id}/admins/7/reset-bootstrap", ['confirmation' => 'ekene@school.test'])
            ->assertRedirect()
            ->assertSessionHas('temp_credential', fn ($cred) => $cred['temp_password'] === 'ResetPass-456');

        $this->assertStringNotContainsString('ResetPass-456', json_encode(AuditLog::all()->toArray()));
    }

    public function test_module_reset_and_delete_require_typed_level_name(): void
    {
        $this->fakeInstance();

        $this->post("/deployments/{$this->deployment->id}/modules/primary/reset", ['confirmation' => 'Primary'])
            ->assertSessionHasErrors('confirmation');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/modules/'));

        $this->post("/deployments/{$this->deployment->id}/modules/primary/reset", ['confirmation' => 'primary'])
            ->assertRedirect()->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), '/manage/modules/primary/reset'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'manage.module_reset', 'result' => 'success']);

        $this->delete("/deployments/{$this->deployment->id}/modules/nursery", ['confirmation' => 'nursery'])
            ->assertRedirect()->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && str_ends_with($r->url(), '/manage/modules/nursery'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'manage.module_deleted', 'result' => 'success']);
    }

    public function test_unknown_module_level_is_404(): void
    {
        $this->fakeInstance();
        $this->post("/deployments/{$this->deployment->id}/modules/university/reset", ['confirmation' => 'university'])
            ->assertNotFound();
    }

    public function test_service_status_and_entitlements_are_pushed_and_audited(): void
    {
        $this->fakeInstance();

        $this->put("/deployments/{$this->deployment->id}/service-status", ['status' => 'suspended'])
            ->assertRedirect()->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && str_ends_with($r->url(), '/manage/service-status')
            && json_decode($r->body(), true) === ['status' => 'suspended']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'manage.service_status_updated', 'result' => 'success']);

        $this->put("/deployments/{$this->deployment->id}/entitlements", [
            'plan' => 'premium', 'features' => ['sms' => true, 'reports' => false],
        ])->assertRedirect()->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && str_ends_with($r->url(), '/manage/entitlements')
            && json_decode($r->body(), true) === ['plan' => 'premium', 'features' => ['sms' => true, 'reports' => false]]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'manage.entitlements_updated', 'result' => 'success']);
    }

    public function test_invalid_service_status_is_rejected_before_calling_instance(): void
    {
        $this->fakeInstance();

        $this->put("/deployments/{$this->deployment->id}/service-status", ['status' => 'bogus'])
            ->assertSessionHasErrors('status');
        Http::assertNothingSent();
    }

    public function test_failed_instance_call_is_audited_as_failure(): void
    {
        $this->fakeInstance([
            '*/manage/admins/bootstrap' => Http::response(['message' => 'nope'], 500),
        ]);

        $this->post("/deployments/{$this->deployment->id}/admins/bootstrap", [])
            ->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'manage.admin_bootstrap_issued', 'result' => 'failure',
        ]);
    }

    public function test_dashboard_and_audit_pages_render(): void
    {
        $this->fakeInstance();
        $this->get("/deployments/{$this->deployment->id}")->assertOk();

        $this->get('/')->assertOk();
        $this->get('/deployments')->assertOk();
        $this->get('/audit')->assertOk();
        $this->get('/audit?result=failure')->assertOk();
    }
}
