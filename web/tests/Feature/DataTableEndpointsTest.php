<?php

namespace Tests\Feature;

use App\Models\ParkingBusiness;
use App\Models\ParkingLocation;
use App\Models\ParkingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataTableEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_side_datatable_pagination_and_search_work_across_endpoints(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $biz = ParkingBusiness::create([
            'name' => 'SmartPark TZ',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'is_active' => true,
        ]);

        $loc = ParkingLocation::create([
            'business_id' => $biz->id,
            'name' => 'Posta Branch',
            'code' => 'POSTA',
            'operating_status' => 'open',
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['business_id' => $biz->id, 'name' => 'Owner One']);
        $owner->assignRole('Business Owner');

        $cat = VehicleCategory::create([
            'business_id' => $biz->id,
            'name' => 'Car',
            'slug' => 'car',
            'is_active' => true,
        ]);

        // Seed 15 active sessions to test backend pagination (page size 10 -> 10 on page 1, 5 on page 2)
        for ($i = 1; $i <= 15; $i++) {
            $plate = sprintf('T%03dABC', $i);
            $v = Vehicle::create([
                'business_id' => $biz->id,
                'vehicle_category_id' => $cat->id,
                'plate_number_raw' => $plate,
                'plate_number_normalized' => $plate,
            ]);
            ParkingSession::create([
                'ticket_number' => sprintf('TKT-%04d', $i),
                'business_id' => $biz->id,
                'location_id' => $loc->id,
                'vehicle_id' => $v->id,
                'vehicle_category_id' => $cat->id,
                'entry_time' => now()->subMinutes(20 - $i),
                'entry_hourly_rate' => 1000,
                'payment_status' => ParkingSession::PAYMENT_UNPAID,
                'session_status' => ParkingSession::STATUS_ACTIVE,
                'registered_by' => $owner->id,
            ]);
        }

        // Page 1 (10 rows)
        $this->actingAs($owner)
            ->getJson(route('dt.dashboard.active', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonPath('draw', 1)
            ->assertJsonPath('recordsTotal', 15)
            ->assertJsonPath('recordsFiltered', 15)
            ->assertJsonCount(10, 'data');

        // Page 2 (5 rows)
        $this->actingAs($owner)
            ->getJson(route('dt.dashboard.active', ['draw' => 2, 'start' => 10, 'length' => 10]))
            ->assertOk()
            ->assertJsonCount(5, 'data');

        // Backend Search (exact plate match -> 1 row)
        $this->actingAs($owner)
            ->getJson(route('dt.dashboard.active', ['draw' => 3, 'start' => 0, 'length' => 10, 'search' => ['value' => 'T012ABC']]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.plate', 'T012ABC');

        // Other server-side endpoints return valid DataTables JSON
        $this->actingAs($owner)->getJson(route('dt.dashboard.completed'))->assertOk()->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
        $this->actingAs($owner)->getJson(route('dt.reports.sessions'))->assertOk()->assertJsonPath('recordsTotal', 15);
        $this->actingAs($owner)->getJson(route('dt.reports.audits'))->assertOk()->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
        $this->actingAs($owner)->getJson(route('dt.locations.active', $loc))->assertOk()->assertJsonPath('recordsTotal', 15);
        $superAdmin = User::factory()->create(['business_id' => null, 'name' => 'Super Admin']);
        $superAdmin->assignRole('Super Admin');

        $this->actingAs($owner)->getJson(route('dt.staff'))->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->actingAs($owner)->getJson(route('dt.cameras.logs'))->assertForbidden();
        $this->actingAs($superAdmin)->getJson(route('dt.cameras.logs'))->assertOk()->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }
}
