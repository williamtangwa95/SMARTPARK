<?php

namespace Tests\Feature;

use App\Models\ParkingBusiness;
use App\Models\ParkingLocation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffScopingTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_list_and_actions_are_properly_scoped_for_super_admin_owner_and_manager(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $biz1 = ParkingBusiness::create(['name' => 'Biz One', 'timezone' => 'Africa/Dar_es_Salaam', 'currency' => 'TZS', 'is_active' => true]);
        $biz2 = ParkingBusiness::create(['name' => 'Biz Two', 'timezone' => 'Africa/Dar_es_Salaam', 'currency' => 'TZS', 'is_active' => true]);

        $loc1A = ParkingLocation::create(['business_id' => $biz1->id, 'name' => 'Branch 1A', 'operating_status' => 'open', 'is_active' => true]);
        $loc1B = ParkingLocation::create(['business_id' => $biz1->id, 'name' => 'Branch 1B', 'operating_status' => 'open', 'is_active' => true]);
        $loc2A = ParkingLocation::create(['business_id' => $biz2->id, 'name' => 'Branch 2A', 'operating_status' => 'open', 'is_active' => true]);

        $superAdmin = User::factory()->create(['business_id' => null, 'name' => 'Super Admin']);
        $superAdmin->assignRole('Super Admin');

        $owner1 = User::factory()->create(['business_id' => $biz1->id, 'name' => 'Owner One']);
        $owner1->assignRole('Business Owner');

        $manager1A = User::factory()->create(['business_id' => $biz1->id, 'name' => 'Manager 1A']);
        $manager1A->assignRole('Location Manager');
        $manager1A->assignedLocations()->attach($loc1A->id);

        $attendant1A = User::factory()->create(['business_id' => $biz1->id, 'name' => 'Attendant 1A']);
        $attendant1A->assignRole('Parking Attendant');
        $attendant1A->assignedLocations()->attach($loc1A->id);

        $attendant1B = User::factory()->create(['business_id' => $biz1->id, 'name' => 'Attendant 1B']);
        $attendant1B->assignRole('Parking Attendant');
        $attendant1B->assignedLocations()->attach($loc1B->id);

        $attendant2A = User::factory()->create(['business_id' => $biz2->id, 'name' => 'Attendant 2A']);
        $attendant2A->assignRole('Parking Attendant');
        $attendant2A->assignedLocations()->attach($loc2A->id);

        // 1. Super Admin sees staff across ALL businesses
        $this->actingAs($superAdmin)->getJson(route('dt.staff'))
            ->assertOk()
            ->assertSee('Attendant 1A')
            ->assertSee('Attendant 1B')
            ->assertSee('Attendant 2A');

        // 2. Owner 1 sees ONLY Biz 1 staff (not Biz 2)
        $this->actingAs($owner1)->getJson(route('dt.staff'))
            ->assertOk()
            ->assertSee('Manager 1A')
            ->assertSee('Attendant 1A')
            ->assertSee('Attendant 1B')
            ->assertDontSee('Attendant 2A');

        // 3. Location Manager 1A sees ONLY Branch 1A staff (NOT Branch 1B or Biz 2) and can_edit is false
        $mgrRes = $this->actingAs($manager1A)->getJson(route('dt.staff'))
            ->assertOk()
            ->assertSee('Manager 1A')
            ->assertSee('Attendant 1A')
            ->assertDontSee('Attendant 1B')
            ->assertDontSee('Attendant 2A');

        foreach ($mgrRes->json('data') as $row) {
            $this->assertFalse($row['can_edit']);
            $this->assertFalse($row['can_reset_pw']);
        }

        // Location Manager cannot edit or delete even attendants in their own location
        $this->actingAs($manager1A)->patchJson(route('staff.update', $attendant1A), [
            'name' => 'Renamed',
            'email' => $attendant1A->email,
            'role' => 'Parking Attendant',
            'location_ids' => [$loc1A->id],
        ])->assertForbidden();

        $this->actingAs($manager1A)->deleteJson(route('staff.destroy', $attendant1A))
            ->assertForbidden();
    }
}
