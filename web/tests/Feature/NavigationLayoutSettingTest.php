<?php

namespace Tests\Feature;

use App\Models\ParkingBusiness;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationLayoutSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_toggle_navigation_layout_between_top_and_sidebar(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $biz = ParkingBusiness::create([
            'name' => 'SmartPark TZ',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'is_active' => true,
        ]);

        $superAdmin = User::factory()->create(['business_id' => null]);
        $superAdmin->assignRole('Super Admin');

        $owner = User::factory()->create(['business_id' => $biz->id]);
        $owner->assignRole('Business Owner');

        // Default is top navbar
        $this->assertSame('top', SystemSetting::getValue('navigation_layout', 'top'));

        // Business Owner cannot change navigation layout (403)
        $this->actingAs($owner)
            ->post(route('settings.navigation-layout'), ['layout' => 'sidebar'])
            ->assertForbidden();

        // Super Admin switches to Left Sidebar
        $this->actingAs($superAdmin)
            ->post(route('settings.navigation-layout'), ['layout' => 'sidebar'])
            ->assertRedirect();

        $this->assertSame('sidebar', SystemSetting::getValue('navigation_layout', 'top'));

        // Both Super Admin and Business Owner now see the Left Sidebar shell
        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('sp-sidebar-shell', false)
            ->assertDontSee('Switch to Top Navbar');

        $this->actingAs($superAdmin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('sp-sidebar-shell', false)
            ->assertSee('Switch to Top Navbar');

        // Super Admin switches back to Top Navbar
        $this->actingAs($superAdmin)
            ->post(route('settings.navigation-layout'), ['layout' => 'top'])
            ->assertRedirect();

        $this->assertSame('top', SystemSetting::getValue('navigation_layout', 'top'));
    }
}
