<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_panel_is_served_at_the_admin_path(): void
    {
        $this->withoutVite();

        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('<title>Amarpali Beauty Studio · Admin</title>', false)
            ->assertSee('<div id="root"></div>', false);
    }

    public function test_admin_panel_client_routes_render_the_same_entry_point(): void
    {
        $this->withoutVite();

        $this->actingAs(User::factory()->create())
            ->get('/admin/bookings')
            ->assertOk()
            ->assertSee('<div id="root"></div>', false);
    }
}
