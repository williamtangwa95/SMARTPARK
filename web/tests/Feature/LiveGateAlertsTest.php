<?php

namespace Tests\Feature;

use App\Models\AnprScan;
use App\Models\ParkingBusiness;
use App\Models\ParkingCapacity;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveGateAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_arrival_and_exit_camera_events_notify_branch_attendant_with_automatic_exit_bill(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $biz = ParkingBusiness::create([
            'name' => 'Morogoro Municipal Parking',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'is_active' => true,
        ]);

        $branchA = ParkingLocation::create([
            'business_id' => $biz->id,
            'name' => 'Kingalu Market',
            'code' => 'MORO-01',
            'operating_status' => 'open',
            'is_active' => true,
        ]);

        $branchB = ParkingLocation::create([
            'business_id' => $biz->id,
            'name' => 'Msamvu Stand',
            'code' => 'MORO-02',
            'operating_status' => 'open',
            'is_active' => true,
        ]);

        $attendantA = User::factory()->create(['business_id' => $biz->id]);
        $attendantA->assignRole('Parking Attendant');
        $attendantA->assignedLocations()->attach($branchA->id);

        $attendantB = User::factory()->create(['business_id' => $biz->id]);
        $attendantB->assignRole('Parking Attendant');
        $attendantB->assignedLocations()->attach($branchB->id);

        $car = VehicleCategory::create([
            'business_id' => $biz->id,
            'name' => 'Car',
            'slug' => 'car',
            'is_active' => true,
        ]);

        ParkingRate::create([
            'business_id' => $biz->id,
            'location_id' => $branchA->id,
            'vehicle_category_id' => $car->id,
            'hourly_rate' => 500,
            'is_active' => true,
        ]);
        ParkingCapacity::create([
            'business_id' => $biz->id,
            'location_id' => $branchA->id,
            'vehicle_category_id' => $car->id,
            'total_spaces' => 20,
        ]);

        // Seed an initial scan so since_id > 0
        $seedScan = AnprScan::create([
            'event_id' => 'seed-0',
            'business_id' => $biz->id,
            'location_id' => $branchA->id,
            'gate_type' => 'entry',
            'normalized_plate' => 'T000AAA',
            'recognized_at' => now()->subMinutes(15),
            'verification_status' => 'verified',
        ]);

        // 1. Entry camera pushes arrival event via /webhooks/anpr
        config(['smartpark.anpr.api_key' => 'test-anpr-key', 'smartpark.anpr.webhook_secret' => '']);
        $this->withHeaders(['X-API-Key' => 'test-anpr-key'])
            ->postJson(route('webhooks.anpr'), [
                'event_id' => 'evt-arrival-1',
                'location_id' => $branchA->id,
                'gate_type' => 'entry',
                'raw_ocr_text' => 'T 103 ABE',
                'normalized_plate' => 'T103ABE',
                'confidence' => 95.4,
            ])
            ->assertCreated();

        // Attendant A sees the Arrival popup alert with branch rates
        $this->actingAs($attendantA)
            ->getJson(route('dashboard.gate-alerts', ['since_id' => $seedScan->id]))
            ->assertOk()
            ->assertJsonCount(1, 'alerts')
            ->assertJsonPath('alerts.0.gate_type', 'entry')
            ->assertJsonPath('alerts.0.normalized_plate', 'T103ABE')
            ->assertJsonPath('alerts.0.already_parked', false)
            ->assertJsonPath('alerts.0.rates.0.hourly_rate', 500);

        // Attendant B (different branch) does NOT see Branch A's alert
        $this->actingAs($attendantB)
            ->getJson(route('dashboard.gate-alerts', ['since_id' => $seedScan->id]))
            ->assertOk()
            ->assertJsonCount(0, 'alerts');

        // 2. Vehicle is parked (active session created 25 min ago -> 1 billable hr = 500 TZS)
        $vehicle = Vehicle::create([
            'business_id' => $biz->id,
            'vehicle_category_id' => $car->id,
            'plate_number_raw' => 'T 103 ABE',
            'plate_number_normalized' => 'T103ABE',
        ]);
        $session = ParkingSession::create([
            'ticket_number' => 'TKT-EXIT-01',
            'business_id' => $biz->id,
            'location_id' => $branchA->id,
            'vehicle_id' => $vehicle->id,
            'vehicle_category_id' => $car->id,
            'entry_time' => now()->subMinutes(25),
            'entry_hourly_rate' => 500,
            'payment_status' => ParkingSession::PAYMENT_UNPAID,
            'session_status' => ParkingSession::STATUS_ACTIVE,
            'registered_by' => $attendantA->id,
        ]);

        $cursorBeforeExit = (int) AnprScan::max('id');

        // 3. Exit camera pushes departure event via /webhooks/anpr
        $this->withHeaders(['X-API-Key' => 'test-anpr-key'])
            ->postJson(route('webhooks.anpr'), [
                'event_id' => 'evt-exit-1',
                'location_id' => $branchA->id,
                'gate_type' => 'exit',
                'raw_ocr_text' => 'T 103 ABE',
                'normalized_plate' => 'T103ABE',
                'confidence' => 97.1,
            ])
            ->assertCreated();

        // Attendant A receives automatic Exit Checkout & Billing popup payload
        $this->actingAs($attendantA)
            ->getJson(route('dashboard.gate-alerts', ['since_id' => $cursorBeforeExit]))
            ->assertOk()
            ->assertJsonCount(1, 'alerts')
            ->assertJsonPath('alerts.0.gate_type', 'exit')
            ->assertJsonPath('alerts.0.matched', true)
            ->assertJsonPath('alerts.0.session.id', $session->id)
            ->assertJsonPath('alerts.0.billing.billable_hours', 1)
            ->assertJsonPath('alerts.0.billing.total_amount', 500);
    }
}
