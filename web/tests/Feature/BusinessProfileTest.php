<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ParkingBusiness;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_and_super_admin_can_update_business_details_with_isolation(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $bizA = ParkingBusiness::create([
            'name' => 'Alpha Parking Ltd',
            'phone' => '+255700000001',
            'email' => 'alpha@smartpark.tz',
            'address' => 'Dar es Salaam',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'is_active' => true,
        ]);

        $bizB = ParkingBusiness::create([
            'name' => 'Beta Parking Ltd',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'is_active' => true,
        ]);

        $ownerA = User::factory()->create(['business_id' => $bizA->id]);
        $ownerA->assignRole('Business Owner');

        $managerA = User::factory()->create(['business_id' => $bizA->id]);
        $managerA->assignRole('Location Manager');

        $attendantA = User::factory()->create(['business_id' => $bizA->id]);
        $attendantA->assignRole('Parking Attendant');

        $superAdmin = User::factory()->create(['business_id' => null]);
        $superAdmin->assignRole('Super Admin');

        // Owner A can view and update Business A
        $this->actingAs($ownerA)->get(route('business.edit'))
            ->assertOk()
            ->assertSee('Alpha Parking Ltd');

        $this->actingAs($ownerA)->patch(route('business.update', $bizA), [
            'name' => 'SmartPark Metro Tanzania',
            'phone' => '+255712345678',
            'email' => 'info@metro.co.tz',
            'address' => 'Samora Avenue, Posta, Dar es Salaam',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
        ])->assertRedirect(route('business.edit'));

        $bizA->refresh();
        $this->assertSame('SmartPark Metro Tanzania', $bizA->name);
        $this->assertSame('+255712345678', $bizA->phone);
        $this->assertSame('info@metro.co.tz', $bizA->email);
        $this->assertSame('Samora Avenue, Posta, Dar es Salaam', $bizA->address);
        $this->assertTrue(AuditLog::where('action', 'business.updated')->where('business_id', $bizA->id)->exists());

        // Owner A cannot update Business B
        $this->actingAs($ownerA)->patch(route('business.update', $bizB), [
            'name' => 'Hacked Name',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
        ])->assertForbidden();

        // Super Admin can update Business B
        $this->actingAs($superAdmin)->patch(route('business.update', $bizB), [
            'name' => 'Beta Updated Ltd',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ])->assertRedirect();
        $this->assertSame('Beta Updated Ltd', $bizB->fresh()->name);

        // Manager & Attendant cannot access or update business profile
        $this->actingAs($managerA)->get(route('business.edit'))->assertForbidden();
        $this->actingAs($attendantA)->get(route('business.edit'))->assertForbidden();
    }
}
