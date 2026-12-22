<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_guests_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_root_redirects_authenticated_users_to_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect('/admin');
    }

    public function test_login_page_is_served_to_guests(): void
    {
        $this->withoutVite();

        $this->get('/login')
            ->assertOk()
            ->assertSee('<title>Amarpali Beauty Studio · Admin</title>', false)
            ->assertSee('name="csrf-token"', false)
            ->assertSee('<div id="root"></div>', false);
    }

    public function test_authenticated_users_are_redirected_away_from_the_login_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/login')
            ->assertRedirect('/admin');
    }

    public function test_guests_are_redirected_to_login_when_visiting_the_admin_panel(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/admin/bookings')->assertRedirect('/login');
        $this->get('/admin/services')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_view_the_admin_panel(): void
    {
        $this->withoutVite();

        $this->actingAs(User::factory()->create())
            ->get('/admin/bookings')
            ->assertOk()
            ->assertSee('<div id="root"></div>', false);
    }

    public function test_admin_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'secret-password',
        ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'admin@example.com')
            ->assertJsonPath('message', 'Logged in successfully.');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_accepts_the_remember_me_option(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'secret-password',
            'remember' => true,
        ])->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->remember_token);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'wrong-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_login_validates_required_fields(): void
    {
        $this->postJson('/api/admin/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_guest_cannot_access_protected_admin_endpoints(): void
    {
        $this->getJson('/api/admin/me')->assertUnauthorized();
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();
        $this->getJson('/api/admin/bookings')->assertUnauthorized();
        $this->getJson('/api/admin/services')->assertUnauthorized();
        $this->postJson('/api/admin/services', [])->assertUnauthorized();
        $this->postJson('/api/admin/logout')->assertUnauthorized();
    }

    public function test_authenticated_admin_can_fetch_profile(): void
    {
        $user = User::factory()->create(['name' => 'Amarpali Admin']);

        $this->actingAs($user)
            ->getJson('/api/admin/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.name', 'Amarpali Admin')
            ->assertJsonPath('user.email', $user->email);
    }

    public function test_admin_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/admin/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out successfully.');

        $this->assertGuest();
    }

    public function test_admin_seeder_creates_an_admin_user_from_config(): void
    {
        config([
            'admin.name' => 'Studio Admin',
            'admin.email' => 'owner@amarpali.test',
            'admin.password' => 'Sup3rSecret!',
        ]);

        $this->seed(AdminUserSeeder::class);

        $user = User::query()->where('email', 'owner@amarpali.test')->first();

        $this->assertNotNull($user);
        $this->assertSame('Studio Admin', $user->name);
        $this->assertTrue(Hash::check('Sup3rSecret!', $user->password));

        $this->seed(AdminUserSeeder::class);

        $this->assertDatabaseCount('users', 1);
    }
}
