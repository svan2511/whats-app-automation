<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    public function test_admin_panel_is_served_at_the_admin_path(): void
    {
        $this->withoutVite();

        $this->get('/admin')
            ->assertOk()
            ->assertSee('<title>Amarpali Beauty Studio · Admin</title>', false)
            ->assertSee('<div id="root"></div>', false);
    }

    public function test_admin_panel_client_routes_render_the_same_entry_point(): void
    {
        $this->withoutVite();

        $this->get('/admin/bookings')
            ->assertOk()
            ->assertSee('<div id="root"></div>', false);
    }

    public function test_root_status_endpoint_still_returns_json(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertJson([
                'name' => config('whatsapp.studio_name'),
                'status' => 'ok',
            ]);
    }
}
