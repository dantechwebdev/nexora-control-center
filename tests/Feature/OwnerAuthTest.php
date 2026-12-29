<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerAuthTest extends TestCase
{
    use RefreshDatabase;

    private function owner(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'owner@nexora.test',
            'password' => 'seeded-password-1',
            'must_change_password' => false,
        ], $attrs));
    }

    public function test_no_public_registration(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/deployments')->assertRedirect('/login');
        $this->get('/audit')->assertRedirect('/login');
    }

    public function test_owner_can_log_in_and_reach_dashboard(): void
    {
        $this->owner();

        $this->post('/login', [
            'email' => 'owner@nexora.test',
            'password' => 'seeded-password-1',
        ])->assertRedirect('/');

        $this->assertAuthenticated();
        $this->get('/')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'result' => 'success']);
    }

    public function test_wrong_password_is_rejected_and_audited(): void
    {
        $this->owner();

        $this->post('/login', [
            'email' => 'owner@nexora.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed', 'result' => 'failure']);
    }

    public function test_login_is_throttled(): void
    {
        $this->owner();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'owner@nexora.test', 'password' => 'wrong']);
        }

        // 6th attempt is locked out even with the right password.
        $this->post('/login', [
            'email' => 'owner@nexora.test',
            'password' => 'seeded-password-1',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_forced_password_change_blocks_console_until_changed(): void
    {
        $owner = $this->owner(['must_change_password' => true]);

        $this->post('/login', [
            'email' => 'owner@nexora.test',
            'password' => 'seeded-password-1',
        ])->assertRedirect('/password/change');

        $this->get('/')->assertRedirect('/password/change');
        $this->get('/deployments')->assertRedirect('/password/change');
        $this->get('/password/change')->assertOk();

        // Re-using the seeded password is refused.
        $this->post('/password/change', [
            'current_password' => 'seeded-password-1',
            'password' => 'seeded-password-1',
            'password_confirmation' => 'seeded-password-1',
        ])->assertSessionHasErrors('password');
        $this->assertTrue($owner->fresh()->must_change_password);

        $this->post('/password/change', [
            'current_password' => 'seeded-password-1',
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])->assertRedirect('/');

        $this->assertFalse($owner->fresh()->must_change_password);
        $this->get('/')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_changed', 'result' => 'success']);
    }

    public function test_seeder_creates_owner_once_and_never_overwrites_password(): void
    {
        config([
            'nexora.owner.email' => 'owner@nexora.test',
            'nexora.owner.password' => 'seeded-password-1',
            'nexora.owner.name' => 'Nexora Owner',
            'nexora.deployment1' => ['name' => null, 'url' => null, 'key' => null],
        ]);

        $this->seed();
        $owner = User::where('email', 'owner@nexora.test')->firstOrFail();
        $this->assertTrue($owner->must_change_password);

        $owner->forceFill(['password' => 'changed-by-owner-1', 'must_change_password' => false])->save();
        $this->seed();

        $this->assertSame(1, User::count());
        $this->post('/login', [
            'email' => 'owner@nexora.test',
            'password' => 'changed-by-owner-1',
        ])->assertRedirect('/');
    }
}
