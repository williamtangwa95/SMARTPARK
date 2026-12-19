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

        // Business Owner cannot access /settings or change navigation/font settings (403)
        $this->actingAs($owner)->get(route('settings.index'))->assertForbidden();
        $this->actingAs($owner)
            ->post(route('settings.appearance.update'), ['navigation_layout' => 'sidebar', 'font_family' => 'inter'])
            ->assertForbidden();
        $this->actingAs($owner)
            ->post(route('settings.navigation-layout'), ['layout' => 'sidebar'])
            ->assertForbidden();

        // Super Admin opens /settings and updates BOTH navigation layout and font style
        $this->actingAs($superAdmin)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('System Settings')
            ->assertSee('System Font Style');

        $this->actingAs($superAdmin)
            ->post(route('settings.appearance.update'), [
                'navigation_layout' => 'sidebar',
                'font_family' => 'poppins',
            ])
            ->assertRedirect();

        $this->assertSame('sidebar', SystemSetting::getValue('navigation_layout', 'top'));
        $this->assertSame('poppins', SystemSetting::getValue('font_family', 'system'));

        // Both Super Admin and Business Owner now see the Left Sidebar shell and Poppins font
        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('sp-sidebar-shell', false)
            ->assertSee('Poppins', false);

        $this->actingAs($superAdmin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('sp-sidebar-shell', false)
            ->assertSee('Poppins', false);

        // Super Admin switches back to Top Navbar + System font
        $this->actingAs($superAdmin)
            ->post(route('settings.appearance.update'), [
                'navigation_layout' => 'top',
                'font_family' => 'system',
            ])
            ->assertRedirect();

        $this->assertSame('top', SystemSetting::getValue('navigation_layout', 'top'));
        $this->assertSame('system', SystemSetting::getValue('font_family', 'system'));
    }
}
