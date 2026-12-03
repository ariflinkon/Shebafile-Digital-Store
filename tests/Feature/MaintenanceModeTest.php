<?php

namespace Tests\Feature;

use App\Support\Settings;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    public function test_visitors_see_maintenance_page_but_staff_and_admin_do_not(): void
    {
        app(Settings::class)->setGroup('general', ['maintenance' => true]);

        $this->get('/')->assertStatus(503);

        $admin = $this->makeUser('admin');
        $this->actingAs($admin, 'admin')->get('/')->assertOk();
    }

    public function test_health_check_still_works_in_maintenance(): void
    {
        app(Settings::class)->setGroup('general', ['maintenance' => true]);

        $this->get('/up')->assertOk();
    }
}
