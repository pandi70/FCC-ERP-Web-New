<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Create an active user with the given permissions (seeding the permission list first). */
    protected function userWith(string ...$permissions): User
    {
        $this->seed(PermissionSeeder::class);

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    /** Log in as $user working in unit 1, the way the login form does. */
    protected function loginAs(User $user, int $unit = 1): static
    {
        return $this->actingAs($user)->withSession(['fcc.unit' => $unit]);
    }
}
