<?php

namespace Tests\Feature;

use App\Models\AnprScan;
use App\Models\AuditLog;
use App\Models\ParkingBusiness;
use App\Models\ParkingCapacity;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\ParkingReceipt;
use App\Models\ParkingSession;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Services\BillingEngine;
use App\Services\ParkingWorkflowService;
use App\Services\PaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class SmartParkAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private ParkingBusiness $business;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->assignRole('Business Owner');

        $this->business = ParkingBusiness::create([
            'owner_id' => $this->owner->id,
            'name' => 'SmartPark TZ',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'is_active' => true,
        ]);
        $this->owner->update(['business_id' => $this->business->id]);
    }

    /**
     * Scenarios 1–6 & 23: Multi-location, categories, different rates, manager/attendant isolation, attendant blocked from rates.
     */
    public function test_scenarios_1_to_6_and_23_locations_rates_and_role_isolation(): void
    {
        // 1. Owner creates two parking locations
        $resA = $this->actingAs($this->owner)->postJson('/locations', ['name' => 'Parking A', 'code' => 'PK-A']);
        $resB = $this->actingAs($this->owner)->postJson('/locations', ['name' => 'Parking B', 'code' => 'PK-B']);
        $resA->assertCreated();
        $resB->assertCreated();
        $locA = ParkingLocation::findOrFail($resA->json('location.id'));
        $locB = ParkingLocation::findOrFail($resB->json('location.id'));

        // 2. Owner creates vehicle categories
        $catCarRes = $this->actingAs($this->owner)->postJson('/catalog/categories', ['name' => 'Car']);
        $catMotoRes = $this->actingAs($this->owner)->postJson('/catalog/categories', ['name' => 'Motorcycle']);
        $catCarRes->assertCreated();
        $catMotoRes->assertCreated();
        $carCatId = $catCarRes->json('category.id');

        // 3. Owner configures different rates at each location
        $this->actingAs($this->owner)->postJson('/catalog/rates', [
            'location_id' => $locA->id, 'vehicle_category_id' => $carCatId, 'hourly_rate' => 2000,
        ])->assertOk();
        $this->actingAs($this->owner)->postJson('/catalog/rates', [
            'location_id' => $locB->id, 'vehicle_category_id' => $carCatId, 'hourly_rate' => 3500,
        ])->assertOk();

        $this->assertEquals(2000.0, (float) ParkingRate::where('location_id', $locA->id)->first()->hourly_rate);
        $this->assertEquals(3500.0, (float) ParkingRate::where('location_id', $locB->id)->first()->hourly_rate);

        // 4. Owner assigns a manager to Parking A only
        $mgrRes = $this->actingAs($this->owner)->postJson('/staff', [
            'name' => 'Manager A', 'email' => 'mgr.a@smartpark.tz', 'password' => 'Secret123!',
            'role' => 'Location Manager', 'location_ids' => [$locA->id],
        ]);
        $mgrRes->assertCreated();
        $managerA = User::findOrFail($mgrRes->json('user.id'));

        // 5. Manager cannot access Parking B
        $this->actingAs($managerA)->getJson("/locations/{$locA->id}")->assertOk();
        $this->actingAs($managerA)->getJson("/locations/{$locB->id}")->assertForbidden();

        // 6. Manager assigns an attendant to Parking A (and cannot assign to Parking B)
        $attRes = $this->actingAs($managerA)->postJson('/staff', [
            'name' => 'Attendant A', 'email' => 'att.a@smartpark.tz', 'password' => 'Secret123!',
            'role' => 'Parking Attendant', 'location_ids' => [$locA->id],
        ]);
        $attRes->assertCreated();
        $attendant = User::findOrFail($attRes->json('user.id'));

        $this->actingAs($managerA)->postJson('/staff', [
            'name' => 'Illegal Attendant', 'email' => 'illegal@smartpark.tz', 'password' => 'Secret123!',
            'role' => 'Parking Attendant', 'location_ids' => [$locB->id],
        ])->assertForbidden();

        // 23. Attendant cannot modify rates
        $this->actingAs($attendant)->postJson('/catalog/rates', [
            'location_id' => $locA->id, 'vehicle_category_id' => $carCatId, 'hourly_rate' => 100,
        ])->assertForbidden();
    }

    /**
     * Scenarios 7–11: ANPR scan, manual OCR correction, duplicate active rejection, capacity full & authorized override.
     */
    public function test_scenarios_7_to_11_anpr_correction_duplicate_and_capacity(): void
    {
        Storage::fake('public');
        Http::fake([
            '*/api/gates/entry/recognize' => Http::response([
                'event_id' => '11111111-1111-1111-1111-111111111111',
                'gate_type' => 'entry',
                'detected' => true,
                'raw_ocr_text' => 'T103 A8E', // Slight OCR error to be corrected by attendant
                'normalized_plate' => 'T103A8E',
                'confidence' => 79.5,
                'needs_manual_verification' => true,
                'candidates' => [['plate' => 'T103 A8E', 'confidence' => 79.5]],
                'recognized_at' => now()->toIso8601String(),
            ], 200),
        ]);

        $loc = ParkingLocation::create(['business_id' => $this->business->id, 'name' => 'Parking A']);
        $cat = VehicleCategory::create(['business_id' => $this->business->id, 'name' => 'Car', 'slug' => 'car']);
        ParkingRate::create(['business_id' => $this->business->id, 'location_id' => $loc->id, 'vehicle_category_id' => $cat->id, 'hourly_rate' => 2000]);
        ParkingCapacity::create(['business_id' => $this->business->id, 'location_id' => $loc->id, 'vehicle_category_id' => $cat->id, 'total_spaces' => 1]);

        $attendant = User::factory()->create(['business_id' => $this->business->id, 'is_active' => true]);
        $attendant->assignRole('Parking Attendant');
        $attendant->assignedLocations()->attach($loc->id);

        $manager = User::factory()->create(['business_id' => $this->business->id, 'is_active' => true]);
        $manager->assignRole('Location Manager');
        $manager->assignedLocations()->attach($loc->id);

        // 7. Attendant scans car using ANPR
        $scanRes = $this->actingAs($attendant)->postJson('/gate/anpr-scan', [
            'location_id' => $loc->id,
            'gate_type' => 'entry',
            'image' => UploadedFile::fake()->image('plate.jpg', 300, 150),
        ]);
        $scanRes->assertOk();
        $scanId = $scanRes->json('scan.id');
        $this->assertEquals('needs_review', AnprScan::find($scanId)->verification_status);

        // 8. Attendant corrects OCR plate ('T103 A8E' -> 'T103 ABE') and registers entry with photos
        $entryRes = $this->actingAs($attendant)->post('/gate/entry', [
            'location_id' => $loc->id,
            'vehicle_category_id' => $cat->id,
            'plate_number' => 'T103 ABE',
            'entry_anpr_scan_id' => $scanId,
            'vehicle_photo' => UploadedFile::fake()->image('car.jpg', 400, 300),
            'plate_photo' => UploadedFile::fake()->image('plate_close.jpg', 300, 150),
        ], ['Accept' => 'application/json']);
        $entryRes->assertCreated();

        $scan = AnprScan::find($scanId);
        $this->assertEquals('corrected', $scan->verification_status);
        $this->assertEquals('T103 ABE', $scan->corrected_plate);
        $this->assertDatabaseHas('audit_logs', ['action' => 'anpr.plate_corrected']);

        // 9. System rejects duplicate active entry for same vehicle at same location
        // Temporarily bump capacity to 2 so duplicate check (not capacity) triggers
        ParkingCapacity::where('location_id', $loc->id)->update(['total_spaces' => 2]);
        $this->actingAs($attendant)->postJson('/gate/entry', [
            'location_id' => $loc->id,
            'vehicle_category_id' => $cat->id,
            'plate_number' => 'T 103-ABE', // same normalized plate
        ])->assertStatus(422);

        // 10. System rejects entry when capacity is full (set back to 1)
        ParkingCapacity::where('location_id', $loc->id)->update(['total_spaces' => 1]);
        $this->actingAs($attendant)->postJson('/gate/entry', [
            'location_id' => $loc->id,
            'vehicle_category_id' => $cat->id,
            'plate_number' => 'T691 EHT',
        ])->assertStatus(422);

        // 11. System allows authorized capacity override with a reason (Manager)
        $overrideRes = $this->actingAs($manager)->postJson('/gate/entry', [
            'location_id' => $loc->id,
            'vehicle_category_id' => $cat->id,
            'plate_number' => 'T691 EHT',
            'capacity_override_reason' => 'VIP emergency overflow slot',
        ]);
        $overrideRes->assertCreated();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'capacity.overridden',
            'reason' => 'VIP emergency overflow slot',
        ]);
    }

    /**
     * Scenarios 12–14: Billing rules (20m = 1h, 1h10m = 2h, 0m = 1h, 2h = 2h, 2h5m = 3h) & entry rate snapshot immutability.
     */
    public function test_scenarios_12_to_14_billing_and_rate_snapshot_immutability(): void
    {
        $loc = ParkingLocation::create(['business_id' => $this->business->id, 'name' => 'Parking A']);
        $cat = VehicleCategory::create(['business_id' => $this->business->id, 'name' => 'Car', 'slug' => 'car']);
        $rate = ParkingRate::create(['business_id' => $this->business->id, 'location_id' => $loc->id, 'vehicle_category_id' => $cat->id, 'hourly_rate' => 2000]);

        $workflow = app(ParkingWorkflowService::class);
        $billing = app(BillingEngine::class);

        $entryTime = now()->subMinutes(130);
        $session = $workflow->registerEntry($loc, $this->owner, [
            'vehicle_category_id' => $cat->id,
            'plate_number' => 'MC321 BAZ',
        ], entryTime: $entryTime);

        // 14. Owner changes rate while vehicle is parked (2000 -> 5000); existing session MUST stay at 2000
        $rate->update(['hourly_rate' => 5000]);
        $session->refresh();

        // 0 min = 1 hr
        $c0 = $billing->calculate($session, $entryTime->copy());
        $this->assertEquals(1, $c0['billable_hours']);
        $this->assertEquals(2000.0, $c0['total_amount']);

        // 12. 20 minutes = 1 hour
        $c20 = $billing->calculate($session, $entryTime->copy()->addMinutes(20));
        $this->assertEquals(1, $c20['billable_hours']);
        $this->assertEquals(2000.0, $c20['total_amount']);

        // 13. 1 hour 10 minutes = 2 hours
        $c70 = $billing->calculate($session, $entryTime->copy()->addMinutes(70));
        $this->assertEquals(2, $c70['billable_hours']);
        $this->assertEquals(4000.0, $c70['total_amount']);

        // Exactly 2 hours = 2 hours
        $c120 = $billing->calculate($session, $entryTime->copy()->addMinutes(120));
        $this->assertEquals(2, $c120['billable_hours']);

        // 2 hours 5 minutes = 3 hours
        $c125 = $billing->calculate($session, $entryTime->copy()->addMinutes(125));
        $this->assertEquals(3, $c125['billable_hours']);
        $this->assertEquals(6000.0, $c125['total_amount']);
    }

    /**
     * Scenarios 15–20 & 24: Cash, Snippe pending->verified, duplicate webhook idempotency, unpaid checkout blocked, paid checkout, photos, no deleting completed sessions.
     */
    public function test_scenarios_15_to_20_and_24_payments_webhooks_checkout_and_immutability(): void
    {
        Storage::fake('public');
        config(['smartpark.snippe.webhook_secret' => 'test-snippe-secret']);

        $loc = ParkingLocation::create(['business_id' => $this->business->id, 'name' => 'Parking A']);
        $cat = VehicleCategory::create(['business_id' => $this->business->id, 'name' => 'Car', 'slug' => 'car']);
        ParkingRate::create(['business_id' => $this->business->id, 'location_id' => $loc->id, 'vehicle_category_id' => $cat->id, 'hourly_rate' => 2000]);

        $attendant = User::factory()->create(['business_id' => $this->business->id, 'is_active' => true]);
        $attendant->assignRole('Parking Attendant');
        $attendant->assignedLocations()->attach($loc->id);

        $workflow = app(ParkingWorkflowService::class);

        // Session 1: Cash payment flow
        $s1 = $workflow->registerEntry($loc, $attendant, [
            'vehicle_category_id' => $cat->id, 'plate_number' => 'T103 ABE',
        ], vehiclePhoto: UploadedFile::fake()->image('entry1.jpg'));

        // 18. Unpaid vehicle cannot complete normal checkout
        $this->actingAs($attendant)->postJson("/gate/exit/{$s1->id}/checkout")->assertStatus(422);

        // 15. Cash payment is recorded
        $this->actingAs($attendant)->postJson("/gate/exit/{$s1->id}/pay-cash", ['amount_tendered' => 2000])->assertOk();
        $this->assertEquals('paid', $s1->fresh()->payment_status);

        // 19 & 20. Paid vehicle checks out successfully with exit photograph
        $checkoutRes = $this->actingAs($attendant)->post("/gate/exit/{$s1->id}/checkout", [
            'exit_vehicle_photo' => UploadedFile::fake()->image('exit1.jpg'),
        ], ['Accept' => 'application/json']);
        $checkoutRes->assertOk();
        $this->assertEquals('completed', $s1->fresh()->session_status);
        $this->assertEquals(2, $s1->photos()->count()); // entry + exit photos available

        // 24. Completed sessions cannot be silently deleted
        $this->expectException(LogicException::class);
        $s1->fresh()->delete();
    }

    /**
     * Scenarios 16 & 17: Snippe mobile money stays pending until signed webhook; duplicate webhook is idempotent.
     */
    public function test_scenarios_16_and_17_snippe_pending_and_idempotent_webhook(): void
    {
        config(['smartpark.snippe.webhook_secret' => 'test-snippe-secret', 'smartpark.snippe.api_key' => '']);

        $loc = ParkingLocation::create(['business_id' => $this->business->id, 'name' => 'Parking A']);
        $cat = VehicleCategory::create(['business_id' => $this->business->id, 'name' => 'Car', 'slug' => 'car']);
        ParkingRate::create(['business_id' => $this->business->id, 'location_id' => $loc->id, 'vehicle_category_id' => $cat->id, 'hourly_rate' => 3000]);

        $workflow = app(ParkingWorkflowService::class);
        $s = $workflow->registerEntry($loc, $this->owner, [
            'vehicle_category_id' => $cat->id, 'plate_number' => 'T691 EHT',
        ]);

        // 16. Initiate Snippe payment -> stays pending
        $initRes = $this->actingAs($this->owner)->postJson("/gate/exit/{$s->id}/pay-snippe", [
            'phone_number' => '+255712345678',
        ]);
        $initRes->assertStatus(202);
        $ref = $initRes->json('transaction.external_reference');
        $this->assertEquals('pending', $s->fresh()->payment_status);

        // Signed webhook marks payment verified
        $payload = json_encode(['reference' => $ref, 'status' => 'completed', 'amount' => 3000]);
        $sig = hash_hmac('sha256', $payload, 'test-snippe-secret');

        $wh1 = $this->call('POST', '/webhooks/snippe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SNIPPE_SIGNATURE' => $sig,
        ], $payload);
        $wh1->assertOk()->assertJson(['processed' => true, 'already_processed' => false]);
        $this->assertEquals('paid', $s->fresh()->payment_status);

        // 17. Duplicate webhook is NOT processed twice
        $wh2 = $this->call('POST', '/webhooks/snippe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SNIPPE_SIGNATURE' => $sig,
        ], $payload);
        $wh2->assertOk()->assertJson(['processed' => false, 'already_processed' => true]);
        $this->assertEquals(1, AuditLog::where('action', 'payment.mobile_money_verified')->count());
    }

    /**
     * Scenarios 21, 22 & 25: Consolidated Owner reports, scoped Manager reports, PDF & Excel exports, PDF receipt.
     */
    public function test_scenarios_21_22_and_25_reports_scoping_and_pdf_excel_exports(): void
    {
        $locA = ParkingLocation::create(['business_id' => $this->business->id, 'name' => 'Parking A']);
        $locB = ParkingLocation::create(['business_id' => $this->business->id, 'name' => 'Parking B']);
        $cat = VehicleCategory::create(['business_id' => $this->business->id, 'name' => 'Car', 'slug' => 'car']);
        ParkingRate::create(['business_id' => $this->business->id, 'location_id' => $locA->id, 'vehicle_category_id' => $cat->id, 'hourly_rate' => 2000]);
        ParkingRate::create(['business_id' => $this->business->id, 'location_id' => $locB->id, 'vehicle_category_id' => $cat->id, 'hourly_rate' => 3000]);

        $managerA = User::factory()->create(['business_id' => $this->business->id, 'is_active' => true]);
        $managerA->assignRole('Location Manager');
        $managerA->assignedLocations()->attach($locA->id);

        $workflow = app(ParkingWorkflowService::class);
        $payments = app(PaymentService::class);

        $sA = $workflow->registerEntry($locA, $this->owner, ['vehicle_category_id' => $cat->id, 'plate_number' => 'T111 AAA']);
        $payments->recordCashPayment($sA, $this->owner, 2000);
        $workflow->completeCheckout($sA, $this->owner);

        $sB = $workflow->registerEntry($locB, $this->owner, ['vehicle_category_id' => $cat->id, 'plate_number' => 'T222 BBB']);
        $payments->recordCashPayment($sB, $this->owner, 3000);
        $workflow->completeCheckout($sB, $this->owner);

        // 21. Owner sees consolidated reports (both locations) via page + server-side DataTable
        $this->actingAs($this->owner)->get('/reports')->assertOk();
        $ownerDt = $this->actingAs($this->owner)->getJson(route('dt.reports.sessions'));
        $ownerDt->assertOk()->assertSee('T111 AAA')->assertSee('T222 BBB');

        // 22. Location Manager sees ONLY Parking A reports and gets 403 if filtering to Parking B
        $this->actingAs($managerA)->get('/reports')->assertOk();
        $mgrDt = $this->actingAs($managerA)->getJson(route('dt.reports.sessions'));
        $mgrDt->assertOk()->assertSee('T111 AAA')->assertDontSee('T222 BBB');
        $this->actingAs($managerA)->get("/reports?location_id={$locB->id}")->assertForbidden();
        $this->actingAs($managerA)->getJson(route('dt.reports.sessions', ['location_id' => $locB->id]))->assertForbidden();

        // 25. PDF report, Excel (.xlsx) report, and PDF receipt generate validly
        $pdfRes = $this->actingAs($this->owner)->get('/reports/export/pdf');
        $pdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());

        $xlsxRes = $this->actingAs($this->owner)->get('/reports/export/excel');
        $xlsxRes->assertOk();
        $this->assertStringStartsWith('PK', $xlsxRes->getContent()); // Valid ZIP/XLSX binary header

        $receipt = ParkingReceipt::where('parking_session_id', $sA->id)->where('receipt_type', 'payment')->firstOrFail();
        $rcpPdf = $this->actingAs($this->owner)->get("/receipts/{$receipt->id}/pdf");
        $rcpPdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $rcpPdf->getContent());
    }

    public function test_super_admin_can_set_hourly_rate_for_every_branch(): void
    {
        $superAdmin = User::factory()->create(['business_id' => null, 'is_active' => true]);
        $superAdmin->assignRole('Super Admin');

        $locA = ParkingLocation::create(['business_id' => $this->business->id, 'name' => 'Branch A']);
        $locB = ParkingLocation::create(['business_id' => $this->business->id, 'name' => 'Branch B']);
        $cat = VehicleCategory::create(['business_id' => $this->business->id, 'name' => 'Car', 'slug' => 'car']);

        $this->actingAs($superAdmin)->get('/catalog')->assertOk()->assertSee('Branch A')->assertSee('Branch B');

        $this->actingAs($superAdmin)->postJson('/catalog/rates', [
            'location_id' => $locA->id,
            'vehicle_category_id' => $cat->id,
            'hourly_rate' => 2500,
        ])->assertOk();

        $this->actingAs($superAdmin)->postJson('/catalog/rates', [
            'location_id' => $locB->id,
            'vehicle_category_id' => $cat->id,
            'hourly_rate' => 4000,
        ])->assertOk();

        $this->assertEquals(2500.0, (float) ParkingRate::where('location_id', $locA->id)->first()->hourly_rate);
        $this->assertEquals(4000.0, (float) ParkingRate::where('location_id', $locB->id)->first()->hourly_rate);
        $this->assertEquals(2, AuditLog::where('action', 'rate.updated')->where('user_id', $superAdmin->id)->count());

        // Bulk update multiple rates and multiple capacities in one request each
        $this->actingAs($superAdmin)->postJson('/catalog/rates/bulk', [
            'rates' => [
                ['location_id' => $locA->id, 'vehicle_category_id' => $cat->id, 'hourly_rate' => 3000],
                ['location_id' => $locB->id, 'vehicle_category_id' => $cat->id, 'hourly_rate' => 4500],
            ],
        ])->assertOk()->assertJson(['updated_count' => 2]);

        $this->actingAs($superAdmin)->postJson('/catalog/capacity/bulk', [
            'capacities' => [
                ['location_id' => $locA->id, 'vehicle_category_id' => $cat->id, 'total_spaces' => 120],
                ['location_id' => $locB->id, 'vehicle_category_id' => $cat->id, 'total_spaces' => 90],
            ],
        ])->assertOk()->assertJson(['updated_count' => 2]);

        $this->assertEquals(3000.0, (float) ParkingRate::where('location_id', $locA->id)->first()->hourly_rate);
        $this->assertEquals(4500.0, (float) ParkingRate::where('location_id', $locB->id)->first()->hourly_rate);
        $this->assertEquals(120, (int) ParkingCapacity::where('location_id', $locA->id)->first()->total_spaces);
        $this->assertEquals(90, (int) ParkingCapacity::where('location_id', $locB->id)->first()->total_spaces);

        // Delete a rate and a capacity cleanly with audit logs
        $rateB = ParkingRate::where('location_id', $locB->id)->firstOrFail();
        $capB = ParkingCapacity::where('location_id', $locB->id)->firstOrFail();
        $this->actingAs($superAdmin)->deleteJson("/catalog/rates/{$rateB->id}")->assertOk();
        $this->actingAs($superAdmin)->deleteJson("/catalog/capacity/{$capB->id}")->assertOk();
        $this->assertDatabaseMissing('parking_rates', ['id' => $rateB->id]);
        $this->assertDatabaseMissing('parking_capacity', ['id' => $capB->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'rate.deleted']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'capacity.deleted']);

        // Edit category and brand with audit logging
        $this->actingAs($superAdmin)->patchJson("/catalog/categories/{$cat->id}", [
            'name' => 'Saloon Car',
            'description' => 'Updated passenger car category',
        ])->assertOk();
        $this->assertEquals('Saloon Car', $cat->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'category.updated']);

        $brandRes = $this->actingAs($superAdmin)->postJson('/catalog/brands', [
            'business_id' => $this->business->id,
            'name' => 'Toyot',
        ])->assertCreated();
        $brandId = $brandRes->json('brand.id');
        $this->actingAs($superAdmin)->patchJson("/catalog/brands/{$brandId}", ['name' => 'Toyota'])->assertOk();
        $this->assertDatabaseHas('vehicle_brands', ['id' => $brandId, 'name' => 'Toyota']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'brand.updated']);
    }

    public function test_logged_in_user_can_view_edit_profile_and_change_password(): void
    {
        $user = User::factory()->create([
            'business_id' => $this->business->id,
            'name' => 'Original Name',
            'email' => 'profile.user@smartpark.tz',
            'password' => 'OldPassword123!',
            'is_active' => true,
        ]);
        $user->assignRole('Parking Attendant');

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Original Name');

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Updated Attendant',
            'email' => 'profile.user@smartpark.tz',
            'phone' => '+255711223344',
        ])->assertRedirect();

        $this->assertEquals('Updated Attendant', $user->fresh()->name);
        $this->assertEquals('+255711223344', $user->fresh()->phone);
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.updated', 'user_id' => $user->id]);

        // Wrong current password rejected
        $this->actingAs($user)->patch('/profile/password', [
            'current_password' => 'WrongPass!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertSessionHasErrors('current_password');

        // Correct current password succeeds
        $this->actingAs($user)->patch('/profile/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewPassword123!', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.password_changed', 'user_id' => $user->id]);

        // Owner password reset to default ('SmartPark@2026') after verifying email or phone
        // 1. Mismatch rejected (422)
        $this->actingAs($this->owner)->postJson("/staff/{$user->id}/reset-password", [
            'identifier' => 'wrong@smartpark.tz',
        ])->assertStatus(422);

        // 2. Non-owner (attendant) blocked (403)
        $this->actingAs($user)->postJson("/staff/{$user->id}/reset-password", [
            'identifier' => '+255711223344',
        ])->assertForbidden();

        // 3. Matching phone resets password to SmartPark@2026
        $this->actingAs($this->owner)->postJson("/staff/{$user->id}/reset-password", [
            'identifier' => '+255711223344',
        ])->assertOk()->assertJson(['reset' => true]);

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('SmartPark@2026', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.password_reset_default', 'user_id' => $this->owner->id]);

        // Forgot password flow: requires BOTH matching email and phone -> signed reset link -> new password
        $this->get('/forgot-password')->assertOk();

        // Wrong phone rejected
        $this->post('/forgot-password', [
            'email' => 'profile.user@smartpark.tz',
            'phone' => '+255799999999',
        ])->assertSessionHasErrors('email');

        // Matching email + phone issues a valid 15-min signed reset link
        $verifyRes = $this->post('/forgot-password', [
            'email' => 'profile.user@smartpark.tz',
            'phone' => '+255 711 223 344',
        ]);
        $verifyRes->assertSessionHas('reset_link');
        $resetLink = session('reset_link');

        // Visiting the signed link shows the reset form
        $this->get($resetLink)->assertOk()->assertSee('Set New Password');

        // Extract token from signed link and submit new password
        parse_str((string) parse_url($resetLink, PHP_URL_QUERY), $query);
        $this->post("/reset-password/{$user->id}", [
            'token' => $query['token'],
            'password' => 'BrandNewPass#2026',
            'password_confirmation' => 'BrandNewPass#2026',
        ])->assertRedirect('/login');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('BrandNewPass#2026', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset_completed', 'user_id' => $user->id]);
    }
}
