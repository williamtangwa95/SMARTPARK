<?php

namespace Tests\Feature;

use App\Models\ParkingBusiness;
use App\Models\ParkingCamera;
use App\Models\ParkingLocation;
use App\Models\ParkingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ParkingCameraMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private ParkingBusiness $business;
    private ParkingLocation $branchA;
    private ParkingLocation $branchB;
    private User $superAdmin;
    private User $owner;
    private User $managerA;
    private User $attendantA;
    private VehicleCategory $carCategory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->business = ParkingBusiness::create([
            'name' => 'SmartPark TZ Ltd',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'is_active' => true,
        ]);

        $this->branchA = ParkingLocation::create([
            'business_id' => $this->business->id,
            'name' => 'Posta Branch',
            'code' => 'POSTA',
            'operating_status' => 'open',
            'is_active' => true,
        ]);

        $this->branchB = ParkingLocation::create([
            'business_id' => $this->business->id,
            'name' => 'Kariakoo Branch',
            'code' => 'KOO',
            'operating_status' => 'open',
            'is_active' => true,
        ]);

        $this->superAdmin = User::factory()->create(['business_id' => null]);
        $this->superAdmin->assignRole('Super Admin');

        $this->owner = User::factory()->create(['business_id' => $this->business->id]);
        $this->owner->assignRole('Business Owner');

        $this->managerA = User::factory()->create(['business_id' => $this->business->id]);
        $this->managerA->assignRole('Location Manager');
        $this->managerA->assignedLocations()->attach($this->branchA->id);

        $this->attendantA = User::factory()->create(['business_id' => $this->business->id]);
        $this->attendantA->assignRole('Parking Attendant');
        $this->attendantA->assignedLocations()->attach($this->branchA->id);

        $this->carCategory = VehicleCategory::create([
            'business_id' => $this->business->id,
            'name' => 'Car',
            'slug' => 'car',
            'is_active' => true,
        ]);
    }

    public function test_multiple_monitoring_cameras_aggregate_and_compare_with_active_vehicles(): void
    {
        Storage::fake('public');

        // Register 2 monitoring cameras at Posta Branch (Super Admin only)
        $this->actingAs($this->superAdmin)->post(route('cameras.store'), [
            'location_id' => $this->branchA->id,
            'name' => 'North Yard Cam',
            'zone_name' => 'Zone A',
            'camera_role' => ParkingCamera::ROLE_MONITORING,
            'stream_type' => ParkingCamera::STREAM_RTSP,
            'stream_url' => 'rtsp://admin:pass@192.168.1.50:554/stream1',
            'is_active' => 1,
        ])->assertRedirect();

        $this->actingAs($this->superAdmin)->post(route('cameras.store'), [
            'location_id' => $this->branchA->id,
            'name' => 'South Yard Cam',
            'zone_name' => 'Zone B',
            'camera_role' => ParkingCamera::ROLE_MONITORING,
            'stream_type' => ParkingCamera::STREAM_HTTP_SNAPSHOT,
            'stream_url' => 'http://192.168.1.51/snapshot.jpg',
            'is_active' => 1,
        ])->assertRedirect();

        $cameras = ParkingCamera::where('location_id', $this->branchA->id)->orderBy('id')->get();
        $this->assertCount(2, $cameras);

        // Create 3 active parked vehicles in the system at Posta Branch
        foreach (['T101AAA', 'T102BBB', 'T103CCC'] as $idx => $plate) {
            $vehicle = Vehicle::create([
                'business_id' => $this->business->id,
                'vehicle_category_id' => $this->carCategory->id,
                'plate_number_raw' => $plate,
                'plate_number_normalized' => $plate,
            ]);
            ParkingSession::create([
                'ticket_number' => 'TKT-'.$idx,
                'business_id' => $this->business->id,
                'location_id' => $this->branchA->id,
                'vehicle_id' => $vehicle->id,
                'vehicle_category_id' => $this->carCategory->id,
                'entry_time' => now()->subMinutes(20),
                'entry_hourly_rate' => 1000,
                'payment_status' => ParkingSession::PAYMENT_UNPAID,
                'session_status' => ParkingSession::STATUS_ACTIVE,
                'registered_by' => $this->attendantA->id,
            ]);
        }

        // Mock Python YOLOv8n vehicle counter returning 3 vehicles on Cam 1 and 2 vehicles on Cam 2 (Total = 5)
        Http::fake([
            '*/api/monitoring/count' => Http::sequence()
                ->push([
                    'event_id' => 'evt-1',
                    'total_vehicles' => 3,
                    'breakdown' => ['car' => 3, 'motorcycle' => 0, 'bus' => 0, 'truck' => 0],
                    'processing_time_ms' => 180.5,
                    'snapshot_base64' => base64_encode('fake-jpg-1'),
                ], 200)
                ->push([
                    'event_id' => 'evt-2',
                    'total_vehicles' => 2,
                    'breakdown' => ['car' => 1, 'motorcycle' => 1, 'bus' => 0, 'truck' => 0],
                    'processing_time_ms' => 165.2,
                    'snapshot_base64' => base64_encode('fake-jpg-2'),
                ], 200),
            '*/health' => Http::response(['status' => 'ok', 'ready' => true], 200),
        ]);

        // Trigger Scan All Streams
        $resp = $this->actingAs($this->owner)->postJson(route('cameras.scan-all'));
        $resp->assertOk()
            ->assertJsonPath('scanned_count', 2)
            ->assertJsonPath('succeeded', 2)
            ->assertJsonPath('reconciliation.camera_actual', 5)
            ->assertJsonPath('reconciliation.system_active', 3)
            ->assertJsonPath('reconciliation.variance', 2)
            ->assertJsonPath('reconciliation.status', 'unregistered_detected');

        // Dashboard reflects both Active Vehicles Parked (3) and Live on Parking (5 / +2 Unregistered)
        $this->actingAs($this->owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Live on Parking')
            ->assertSee('+2 Unregistered');

        // Cameras page loads cleanly for Super Admin
        $this->actingAs($this->superAdmin)->get(route('cameras.index'))
            ->assertOk()
            ->assertSee('North Yard Cam')
            ->assertSee('South Yard Cam');
    }

    public function test_camera_permissions_enforce_role_and_branch_isolation(): void
    {
        $camB = ParkingCamera::create([
            'business_id' => $this->business->id,
            'location_id' => $this->branchB->id,
            'name' => 'Kariakoo Lot Cam',
            'camera_role' => ParkingCamera::ROLE_MONITORING,
            'stream_type' => ParkingCamera::STREAM_MANUAL_TEST,
            'is_active' => true,
        ]);

        // Business Owner, Location Manager & Attendant cannot access /cameras configuration page or create/delete cameras
        $this->actingAs($this->owner)->get(route('cameras.index'))->assertForbidden();
        $this->actingAs($this->owner)->post(route('cameras.store'), [
            'location_id' => $this->branchA->id,
            'name' => 'Owner Cam',
            'stream_type' => ParkingCamera::STREAM_MANUAL_TEST,
        ])->assertForbidden();
        $this->actingAs($this->managerA)->get(route('cameras.index'))->assertForbidden();
        $this->actingAs($this->attendantA)->get(route('cameras.index'))->assertForbidden();

        // Owner, Manager & Attendant still see Live on Parking summary on Dashboard (without + Add Camera link)
        $this->actingAs($this->owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Live on Parking')
            ->assertDontSee('+ Add Camera');

        $this->actingAs($this->managerA)->post(route('cameras.store'), [
            'location_id' => $this->branchA->id,
            'name' => 'Manager Cam',
            'stream_type' => ParkingCamera::STREAM_MANUAL_TEST,
        ])->assertForbidden();

        $this->actingAs($this->managerA)->delete(route('cameras.destroy', $camB))
            ->assertForbidden();

        $this->actingAs($this->attendantA)->post(route('cameras.store'), [
            'location_id' => $this->branchA->id,
            'name' => 'Attendant Cam',
            'stream_type' => ParkingCamera::STREAM_MANUAL_TEST,
        ])->assertForbidden();

        // Both Location Manager & Attendant still see Live on Parking summary on Dashboard (without + Add Camera link)
        $this->actingAs($this->managerA)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Live on Parking')
            ->assertDontSee('+ Add Camera');

        $this->actingAs($this->attendantA)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Live on Parking')
            ->assertDontSee('+ Add Camera');
    }

    public function test_registered_entry_and_exit_gate_cameras_work_on_gate_scanner_with_branch_isolation(): void
    {
        Storage::fake('public');

        // Super Admin registers Entry Gate and Exit Gate cameras for Branch A
        $this->actingAs($this->superAdmin)->post(route('cameras.store'), [
            'location_id' => $this->branchA->id,
            'name' => 'Main Entry ANPR',
            'zone_name' => 'Gate 1',
            'camera_role' => ParkingCamera::ROLE_ENTRY_GATE,
            'stream_type' => ParkingCamera::STREAM_RTSP,
            'stream_url' => 'rtsp://secretuser:secretpass@192.168.1.60:554/stream1',
            'is_active' => 1,
        ])->assertRedirect();

        $this->actingAs($this->superAdmin)->post(route('cameras.store'), [
            'location_id' => $this->branchA->id,
            'name' => 'Main Exit ANPR',
            'zone_name' => 'Gate 2',
            'camera_role' => ParkingCamera::ROLE_EXIT_GATE,
            'stream_type' => ParkingCamera::STREAM_HTTP_SNAPSHOT,
            'stream_url' => 'http://192.168.1.61/shot.jpg',
            'is_active' => 1,
        ])->assertRedirect();

        $entryCam = ParkingCamera::where('camera_role', ParkingCamera::ROLE_ENTRY_GATE)->firstOrFail();

        // Gate Scanner renders registered camera names WITHOUT leaking RTSP password
        $this->actingAs($this->attendantA)->get(route('gate.scan'))
            ->assertOk()
            ->assertSee('Main Entry ANPR')
            ->assertSee('Main Exit ANPR')
            ->assertDontSee('secretpass');

        // Attendant scans via registered camera_id (server resolves RTSP URL securely)
        Http::fake([
            '*/api/gates/entry/recognize-stream' => Http::response([
                'event_id' => 'evt-reg-1',
                'detected' => true,
                'raw_ocr_text' => 'T 103 ABE',
                'normalized_plate' => 'T103ABE',
                'confidence' => 96.2,
                'needs_manual_verification' => false,
                'snapshot_base64' => base64_encode('fake-jpg'),
            ], 200),
        ]);

        $this->actingAs($this->attendantA)->postJson(route('gate.anpr.stream'), [
            'location_id' => $this->branchA->id,
            'gate_type' => 'entry',
            'camera_id' => $entryCam->id,
        ])->assertOk()
            ->assertJsonPath('scan.normalized_plate', 'T103ABE');

        // Branch B camera cannot be used by Branch A attendant
        $camB = ParkingCamera::create([
            'business_id' => $this->business->id,
            'location_id' => $this->branchB->id,
            'name' => 'Branch B Entry Cam',
            'camera_role' => ParkingCamera::ROLE_ENTRY_GATE,
            'stream_type' => ParkingCamera::STREAM_RTSP,
            'stream_url' => 'rtsp://192.168.2.10/stream1',
            'is_active' => true,
        ]);

        $this->actingAs($this->attendantA)->postJson(route('gate.anpr.stream'), [
            'location_id' => $this->branchA->id,
            'gate_type' => 'entry',
            'camera_id' => $camB->id,
        ])->assertForbidden();
    }
}
