<?php

namespace Tests;

use App\Models\Department;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\SystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = SystemSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Accept', 'application/json');
        $this->withHeader('Referer', 'http://localhost');
    }

    /** Berilgan rol(lar) bilan foydalanuvchi yaratish. */
    protected function userWithRole(string|array $roles, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole((array) $roles);

        return $user->fresh();
    }

    protected function organization(array $attributes = []): Organization
    {
        return Organization::factory()->create($attributes);
    }

    protected function department(Organization $organization, array $attributes = []): Department
    {
        return Department::factory()->create(['organization_id' => $organization->id] + $attributes);
    }
}
