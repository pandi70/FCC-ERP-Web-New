<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('core.customers.index'))->assertRedirect(route('login'));
    }

    public function test_login_page_lists_the_units(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Unit')->assertSee(config('fcc.units')[1]);
    }

    public function test_user_can_log_in_and_the_chosen_unit_is_remembered(): void
    {
        $user = User::factory()->create(['username' => 'ravi', 'password' => 'Secret123']);

        $this->post(route('login.attempt'), ['username' => 'ravi', 'password' => 'Secret123', 'unit' => 2])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(2, session('fcc.unit'));
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->get('/')->assertOk()->assertSee(config('fcc.units')[2]);
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['username' => 'ravi', 'password' => 'Secret123']);

        $this->post(route('login.attempt'), ['username' => 'ravi', 'password' => 'wrong', 'unit' => 1])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_disabled_user_cannot_log_in(): void
    {
        User::factory()->create(['username' => 'ravi', 'password' => 'Secret123', 'is_active' => false]);

        $this->post(route('login.attempt'), ['username' => 'ravi', 'password' => 'Secret123', 'unit' => 1])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_unknown_unit_is_rejected(): void
    {
        User::factory()->create(['username' => 'ravi', 'password' => 'Secret123']);

        $this->post(route('login.attempt'), ['username' => 'ravi', 'password' => 'Secret123', 'unit' => 9])
            ->assertSessionHasErrors('unit');

        $this->assertGuest();
    }

    public function test_user_disabled_while_logged_in_is_logged_out(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->loginAs($user)->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failures(): void
    {
        User::factory()->create(['username' => 'ravi', 'password' => 'Secret123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.attempt'), ['username' => 'ravi', 'password' => 'wrong', 'unit' => 1]);
        }

        $this->post(route('login.attempt'), ['username' => 'ravi', 'password' => 'Secret123', 'unit' => 1])
            ->assertSessionHasErrors('username');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('username'));
        $this->assertGuest();
    }
}
