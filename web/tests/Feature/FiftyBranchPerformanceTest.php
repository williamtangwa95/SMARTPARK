<?php

namespace Tests\Feature;

use App\Models\ParkingBusiness;
use App\Models\ParkingCapacity;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FiftyBranchPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_55_concurrent_branches_with_3_categories_execute_in_constant_queries(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $biz = ParkingBusiness::create([
            'name' => 'Morogoro Municipal Council Parking',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['business_id' => $biz->id, 'name' => 'Municipal Director']);
        $owner->assignRole('Business Owner');

        $cats = collect(['Car', 'Motorcycle', 'Tricycle'])->map(fn ($name) => VehicleCategory::create([
            'business_id' => $biz->id,
            'name' => $name,
            'slug' => strtolower($name),
            'is_active' => true,
        ]));

        // Seed 55 branches x 3 categories = 165 capacities + 165 rates + 110 active/completed sessions
        for ($i = 1; $i <= 55; $i++) {
            $loc = ParkingLocation::create([
                'business_id' => $biz->id,
                'name' => sprintf('Morogoro Branch %02d', $i),
                'code' => sprintf('MORO-%02d', $i),
                'operating_status' => 'open',
                'is_active' => true,
            ]);

            foreach ($cats as $cat) {
                ParkingCapacity::create([
                    'business_id' => $biz->id,
                    'location_id' => $loc->id,
                    'vehicle_category_id' => $cat->id,
                    'total_spaces' => 40,
                ]);
                ParkingRate::create([
                    'business_id' => $biz->id,
                    'location_id' => $loc->id,
                    'vehicle_category_id' => $cat->id,
                    'hourly_rate' => 500,
                    'is_active' => true,
                ]);
            }

            $v = Vehicle::create([
                'business_id' => $biz->id,
                'vehicle_category_id' => $cats[0]->id,
                'plate_number_raw' => sprintf('T%03dMRG', $i),
                'plate_number_normalized' => sprintf('T%03dMRG', $i),
            ]);

            $session = ParkingSession::create([
                'ticket_number' => sprintf('TKT-MRG-%03d', $i),
                'business_id' => $biz->id,
                'location_id' => $loc->id,
                'vehicle_id' => $v->id,
                'vehicle_category_id' => $cats[0]->id,
                'entry_time' => now()->subMinutes(25),
                'entry_hourly_rate' => 500,
                'payment_status' => $i % 2 === 0 ? ParkingSession::PAYMENT_PAID : ParkingSession::PAYMENT_UNPAID,
                'session_status' => $i % 2 === 0 ? ParkingSession::STATUS_COMPLETED : ParkingSession::STATUS_ACTIVE,
                'exit_time' => $i % 2 === 0 ? now()->subMinutes(5) : null,
                'billable_hours' => $i % 2 === 0 ? 1 : null,
                'total_amount' => $i % 2 === 0 ? 500 : 0,
                'registered_by' => $owner->id,
            ]);

            if ($i % 2 === 0) {
                Payment::create([
                    'business_id' => $biz->id,
                    'location_id' => $loc->id,
                    'parking_session_id' => $session->id,
                    'amount' => 500,
                    'method' => Payment::METHOD_CASH,
                    'status' => Payment::STATUS_COMPLETED,
                    'paid_at' => now()->subMinutes(5),
                    'received_by' => $owner->id,
                ]);
            }
        }

        Http::fake(['*/health' => Http::response(['status' => 'ok', 'ready' => true], 200)]);

        // 1. Dashboard with 55 branches x 3 categories must run in O(1) queries (<= 30, NOT 350+!)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($owner)->get(route('dashboard'))->assertOk();
        $dashQueries = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(30, $dashQueries, "Dashboard executed {$dashQueries} queries for 55 branches (N+1 regression!).");

        // 2. Locations index with 55 branches x 3 categories must run in O(1) queries (<= 15!)
        DB::flushQueryLog();
        $this->actingAs($owner)->get(route('locations.index'))->assertOk();
        $locQueries = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(15, $locQueries, "Locations page executed {$locQueries} queries for 55 branches (N+1 regression!).");

        // 3. Reports index with 55 branches must run in O(1) queries (<= 25!)
        DB::flushQueryLog();
        $this->actingAs($owner)->get(route('reports.index'))->assertOk();
        $repQueries = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(25, $repQueries, "Reports page executed {$repQueries} queries for 55 branches (N+1 regression!).");

        // 4. Server-side DataTable returns only page 1 (5 rows) cleanly
        $this->actingAs($owner)
            ->getJson(route('dt.dashboard.active', ['draw' => 1, 'start' => 0, 'length' => 5]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 28)
            ->assertJsonCount(5, 'data');
    }
}
