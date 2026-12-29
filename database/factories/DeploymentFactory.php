<?php

namespace Database\Factories;

use App\Models\Deployment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Deployment> */
class DeploymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company().' School',
            'base_url' => 'https://'.fake()->domainName(),
            'management_key' => 'test-management-key-'.fake()->uuid(),
            'status' => 'active',
            'notes' => null,
        ];
    }
}
