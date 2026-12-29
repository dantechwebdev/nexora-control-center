<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeploymentRegistryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($this->owner);
    }

    public function test_create_deployment_encrypts_management_key_at_rest(): void
    {
        $key = 'super-secret-management-key-123';

        $this->post('/deployments', [
            'name' => 'School One',
            'base_url' => 'https://school-one.example.com',
            'management_key' => $key,
            'status' => 'active',
            'notes' => 'First school',
        ])->assertRedirect();

        $deployment = Deployment::firstOrFail();
        $this->assertSame($key, $deployment->management_key, 'model decrypts the key');

        $raw = DB::table('deployments')->where('id', $deployment->id)->value('management_key');
        $this->assertNotSame($key, $raw);
        $this->assertStringNotContainsString($key, $raw, 'plaintext key must not be in the DB');

        // Key never leaks into serialized props.
        $this->assertArrayNotHasKey('management_key', $deployment->toOwnerArray());
        $this->assertStringNotContainsString($key, json_encode($deployment->toArray()));

        $this->assertDatabaseHas('audit_logs', ['action' => 'deployment.created', 'result' => 'success']);
        $this->assertStringNotContainsString($key, json_encode(AuditLog::all()->toArray()));
    }

    public function test_update_keeps_key_when_blank_and_rotates_when_provided(): void
    {
        $deployment = Deployment::factory()->create(['management_key' => 'original-key-123456']);

        $this->put("/deployments/{$deployment->id}", [
            'name' => 'Renamed School',
            'base_url' => $deployment->base_url,
            'management_key' => '',
            'status' => 'maintenance',
            'notes' => '',
        ])->assertRedirect();

        $this->assertSame('original-key-123456', $deployment->fresh()->management_key);
        $this->assertSame('Renamed School', $deployment->fresh()->name);

        $this->put("/deployments/{$deployment->id}", [
            'name' => 'Renamed School',
            'base_url' => $deployment->base_url,
            'management_key' => 'rotated-key-1234567',
            'status' => 'active',
            'notes' => '',
        ])->assertRedirect();

        $this->assertSame('rotated-key-1234567', $deployment->fresh()->management_key);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deployment.updated', 'result' => 'success']);
    }

    public function test_delete_requires_typed_deployment_name(): void
    {
        $deployment = Deployment::factory()->create(['name' => 'School One']);

        $this->delete("/deployments/{$deployment->id}", ['confirmation' => 'wrong'])
            ->assertSessionHasErrors('confirmation');
        $this->assertDatabaseHas('deployments', ['id' => $deployment->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deployment.deleted', 'result' => 'failure']);

        $this->delete("/deployments/{$deployment->id}", ['confirmation' => 'School One'])
            ->assertRedirect('/');
        $this->assertDatabaseMissing('deployments', ['id' => $deployment->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'deployment.deleted', 'result' => 'success', 'deployment_name' => 'School One',
        ]);
    }

    public function test_validation_rejects_bad_url_and_short_key(): void
    {
        $this->post('/deployments', [
            'name' => 'Bad',
            'base_url' => 'not-a-url',
            'management_key' => 'short',
            'status' => 'active',
        ])->assertSessionHasErrors(['base_url', 'management_key']);

        $this->assertSame(0, Deployment::count());
    }

    public function test_seeder_registers_deployment1_from_env(): void
    {
        config([
            'nexora.owner' => ['name' => 'O', 'email' => null, 'password' => null],
            'nexora.deployment1' => [
                'name' => 'School One',
                'url' => 'https://school-one.example.com/',
                'key' => 'seeded-management-key-1',
            ],
        ]);

        $this->seed();
        $this->seed(); // idempotent

        $this->assertSame(1, Deployment::count());
        $deployment = Deployment::firstOrFail();
        $this->assertSame('https://school-one.example.com', $deployment->base_url);
        $this->assertSame('seeded-management-key-1', $deployment->management_key);
    }
}
