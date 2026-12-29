<?php

namespace Database\Seeders;

use App\Models\Deployment;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the owner account and (optionally) school #1 from the environment.
     * Idempotent: re-running never overwrites the owner's password or an
     * existing deployment's management key.
     */
    public function run(): void
    {
        $ownerEmail = config('nexora.owner.email');
        $ownerPassword = config('nexora.owner.password');

        if ($ownerEmail && $ownerPassword) {
            $owner = User::firstOrNew(['email' => $ownerEmail]);
            if (! $owner->exists) {
                $owner->fill([
                    'name' => config('nexora.owner.name'),
                    'password' => $ownerPassword, // hashed cast
                    'must_change_password' => true,
                ])->save();
                $this->command?->info("Owner seeded: {$ownerEmail} (password change forced on first login).");
            } else {
                $this->command?->info("Owner already exists: {$ownerEmail} (left untouched).");
            }
        } else {
            $this->command?->warn('OWNER_EMAIL / OWNER_PASSWORD not set — owner not seeded.');
        }

        $d1 = config('nexora.deployment1');
        if (! empty($d1['name']) && ! empty($d1['url']) && ! empty($d1['key'])) {
            $deployment = Deployment::firstOrNew(['base_url' => rtrim($d1['url'], '/')]);
            if (! $deployment->exists) {
                $deployment->fill([
                    'name' => $d1['name'],
                    'management_key' => $d1['key'], // encrypted cast
                    'status' => 'active',
                ])->save();
                $this->command?->info("Deployment #1 seeded: {$d1['name']}.");
            } else {
                $this->command?->info("Deployment already registered: {$deployment->name} (left untouched).");
            }
        }
    }
}
