<?php

namespace App\Services;

use App\Models\AnprScan;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\ParkingReceipt;
use App\Models\ParkingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParkingWorkflowService
{
    public function __construct(
        private readonly BillingEngine $billingEngine,
        private readonly CapacityService $capacityService,
        private readonly AnprService $anprService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Register a vehicle entry at a location inside a concurrency-safe DB transaction.
     */
    public function registerEntry(
        ParkingLocation $location,
        User $actor,
        array $data,
        ?UploadedFile $vehiclePhoto = null,
        ?UploadedFile $platePhoto = null,
        ?CarbonInterface $entryTime = null,
    ): ParkingSession {
        $rawPlate = trim((string) ($data['plate_number'] ?? ''));
        $normalizedPlate = Vehicle::normalizePlate($rawPlate);
        if ($normalizedPlate === '') {
            throw ValidationException::withMessages(['plate_number' => 'Valid vehicle registration plate is required.']);
        }

        $categoryId = (int) $data['vehicle_category_id'];
        $overrideReason = trim((string) ($data['capacity_override_reason'] ?? ''));

        return DB::transaction(function () use (
            $location,
            $actor,
            $data,
            $rawPlate,
            $normalizedPlate,
            $categoryId,
            $overrideReason,
            $vehiclePhoto,
            $platePhoto,
            $entryTime
        ) {
            // 1. Lock capacity row to prevent concurrent overruns
            $occupancy = $this->capacityService->getCategoryOccupancy($location->id, $categoryId, lockCapacityRow: true);

            if ($occupancy['is_full']) {
                if ($overrideReason === '' || ! $actor->can('override capacity')) {
                    throw ValidationException::withMessages([
                        'vehicle_category_id' => 'Parking capacity is full for this vehicle category at '.$location->name.'. An authorized capacity override with a reason is required.',
                    ]);
                }
            }

            // 2. Find or create vehicle (preserving original display plate)
            $vehicle = Vehicle::query()
                ->where('business_id', $location->business_id)
                ->where('plate_number_normalized', $normalizedPlate)
                ->lockForUpdate()
                ->first();

            if (! $vehicle) {
                $vehicle = Vehicle::create([
                    'business_id' => $location->business_id,
                    'vehicle_category_id' => $categoryId,
                    'vehicle_brand_id' => $data['vehicle_brand_id'] ?? null,
                    'plate_number_raw' => $rawPlate,
                    'plate_number_normalized' => $normalizedPlate,
                    'model' => $data['model'] ?? null,
                    'color' => $data['color'] ?? null,
                    'customer_name' => $data['customer_name'] ?? null,
                    'customer_phone' => $data['customer_phone'] ?? null,
                ]);
            } else {
                $vehicle->update(array_filter([
                    'vehicle_category_id' => $categoryId,
                    'vehicle_brand_id' => $data['vehicle_brand_id'] ?? $vehicle->vehicle_brand_id,
                    'model' => $data['model'] ?? $vehicle->model,
                    'color' => $data['color'] ?? $vehicle->color,
                    'customer_name' => $data['customer_name'] ?? $vehicle->customer_name,
                    'customer_phone' => $data['customer_phone'] ?? $vehicle->customer_phone,
                ], fn ($v) => $v !== null));
            }

            // 3. Prevent duplicate active session for same vehicle at same location
            $existingActive = ParkingSession::query()
                ->where('location_id', $location->id)
                ->where('vehicle_id', $vehicle->id)
                ->whereIn('session_status', [
                    ParkingSession::STATUS_ACTIVE,
                    ParkingSession::STATUS_PENDING_PAYMENT,
                ])
                ->exists();

            if ($existingActive) {
                throw ValidationException::withMessages([
                    'plate_number' => "Vehicle {$vehicle->plate_number_raw} already has an active parking session at {$location->name}.",
                ]);
            }

            // 4. Snapshot applicable hourly rate
            $rate = ParkingRate::query()
                ->where('location_id', $location->id)
                ->where('vehicle_category_id', $categoryId)
                ->where('is_active', true)
                ->first();

            if (! $rate) {
                throw ValidationException::withMessages([
                    'vehicle_category_id' => 'No active parking rate is configured for this vehicle category at this location.',
                ]);
            }

            // 5. Link & verify ANPR scan if provided
            $entryScanId = null;
            if (! empty($data['entry_anpr_scan_id'])) {
                $scan = AnprScan::query()
                    ->where('id', $data['entry_anpr_scan_id'])
                    ->where('location_id', $location->id)
                    ->first();
                if ($scan) {
                    $this->anprService->verifyOrCorrect($scan, $actor, $rawPlate);
                    $entryScanId = $scan->id;
                }
            }

            // 6. Create parking session with rate snapshot
            $session = ParkingSession::create([
                'business_id' => $location->business_id,
                'location_id' => $location->id,
                'vehicle_id' => $vehicle->id,
                'vehicle_category_id' => $categoryId,
                'ticket_number' => 'TKT-'.strtoupper(Str::random(8)),
                'entry_time' => $entryTime ?? now(),
                'entry_hourly_rate' => $rate->hourly_rate,
                'payment_status' => ParkingSession::PAYMENT_UNPAID,
                'session_status' => ParkingSession::STATUS_ACTIVE,
                'entry_anpr_scan_id' => $entryScanId,
                'registered_by' => $actor->id,
                'capacity_override_reason' => $occupancy['is_full'] ? $overrideReason : null,
            ]);

            if ($entryScanId) {
                AnprScan::where('id', $entryScanId)->update(['parking_session_id' => $session->id]);
            }

            // 7. Save entry photos
            $disk = config('smartpark.uploads.disk', 'public');
            if ($vehiclePhoto) {
                VehiclePhoto::create([
                    'business_id' => $location->business_id,
                    'vehicle_id' => $vehicle->id,
                    'parking_session_id' => $session->id,
                    'photo_type' => 'entry_vehicle',
                    'file_path' => $vehiclePhoto->store("photos/{$location->business_id}/{$location->id}", $disk),
                    'uploaded_by' => $actor->id,
                ]);
            }
            if ($platePhoto) {
                VehiclePhoto::create([
                    'business_id' => $location->business_id,
                    'vehicle_id' => $vehicle->id,
                    'parking_session_id' => $session->id,
                    'photo_type' => 'entry_plate',
                    'file_path' => $platePhoto->store("photos/{$location->business_id}/{$location->id}", $disk),
                    'uploaded_by' => $actor->id,
                ]);
            }

            // 8. Generate entry ticket receipt
            ParkingReceipt::create([
                'business_id' => $location->business_id,
                'location_id' => $location->id,
                'parking_session_id' => $session->id,
                'receipt_number' => 'ENT-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'receipt_type' => 'entry',
                'issued_by' => $actor->id,
                'issued_at' => now(),
                'snapshot_json' => [
                    'ticket_number' => $session->ticket_number,
                    'plate_number' => $vehicle->plate_number_raw,
                    'entry_hourly_rate' => (float) $rate->hourly_rate,
                ],
            ]);

            // 9. Audit logs
            $this->auditLogService->log(
                action: 'vehicle.registered',
                actor: $actor,
                auditable: $session,
                newValues: [
                    'ticket_number' => $session->ticket_number,
                    'plate' => $vehicle->plate_number_raw,
                    'entry_hourly_rate' => (float) $rate->hourly_rate,
                ],
                businessId: $location->business_id,
                locationId: $location->id,
            );

            if ($occupancy['is_full']) {
                $this->auditLogService->log(
                    action: 'capacity.overridden',
                    actor: $actor,
                    auditable: $session,
                    newValues: ['occupied' => $occupancy['occupied_spaces'], 'total_spaces' => $occupancy['total_spaces']],
                    reason: $overrideReason,
                    businessId: $location->business_id,
                    locationId: $location->id,
                );
            }

            return $session->load(['vehicle', 'category', 'location', 'photos', 'entryScan']);
        });
    }

    /**
     * Preview exit fee calculation without completing the session.
     */
    public function previewExit(ParkingSession $session, ?CarbonInterface $exitTime = null): array
    {
        return $this->billingEngine->calculate($session, $exitTime);
    }

    /**
     * Complete checkout. Blocks unpaid vehicles unless an authorized exception checkout is audited.
     */
    public function completeCheckout(
        ParkingSession $session,
        User $actor,
        ?CarbonInterface $exitTime = null,
        ?int $exitAnprScanId = null,
        ?UploadedFile $exitVehiclePhoto = null,
        ?UploadedFile $exitPlatePhoto = null,
        ?string $exceptionReason = null,
    ): ParkingSession {
        return DB::transaction(function () use (
            $session,
            $actor,
            $exitTime,
            $exitAnprScanId,
            $exitVehiclePhoto,
            $exitPlatePhoto,
            $exceptionReason
        ) {
            /** @var ParkingSession $locked */
            $locked = ParkingSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->session_status === ParkingSession::STATUS_COMPLETED) {
                throw ValidationException::withMessages(['session' => 'This parking session is already completed.']);
            }
            if ($locked->session_status === ParkingSession::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['session' => 'Cannot check out a cancelled parking session.']);
            }

            $isPaid = $locked->payment_status === ParkingSession::PAYMENT_PAID;
            $cleanException = trim((string) $exceptionReason);

            if (! $isPaid) {
                if ($cleanException === '' || ! $actor->can('exception checkout')) {
                    throw ValidationException::withMessages([
                        'payment' => 'Payment must be verified before completing vehicle checkout.',
                    ]);
                }
            }

            $calc = $this->billingEngine->calculate($locked, $exitTime);
            $storedExitTime = $calc['exit_time']->copy()->setTimezone((string) config('app.timezone', 'Africa/Dar_es_Salaam'));

            $locked->update([
                'exit_time' => $storedExitTime,
                'billable_hours' => $calc['billable_hours'],
                'total_amount' => $locked->total_amount > 0 ? $locked->total_amount : $calc['total_amount'],
                'session_status' => ParkingSession::STATUS_COMPLETED,
                'payment_status' => $isPaid ? ParkingSession::PAYMENT_PAID : ParkingSession::PAYMENT_WAIVED,
                'exit_anpr_scan_id' => $exitAnprScanId ?? $locked->exit_anpr_scan_id,
                'checkout_by' => $actor->id,
                'exception_checkout_reason' => $isPaid ? null : $cleanException,
            ]);

            if ($exitAnprScanId) {
                AnprScan::where('id', $exitAnprScanId)->update(['parking_session_id' => $locked->id]);
            }

            $disk = config('smartpark.uploads.disk', 'public');
            if ($exitVehiclePhoto) {
                VehiclePhoto::create([
                    'business_id' => $locked->business_id,
                    'vehicle_id' => $locked->vehicle_id,
                    'parking_session_id' => $locked->id,
                    'photo_type' => 'exit_vehicle',
                    'file_path' => $exitVehiclePhoto->store("photos/{$locked->business_id}/{$locked->location_id}", $disk),
                    'uploaded_by' => $actor->id,
                ]);
            }
            if ($exitPlatePhoto) {
                VehiclePhoto::create([
                    'business_id' => $locked->business_id,
                    'vehicle_id' => $locked->vehicle_id,
                    'parking_session_id' => $locked->id,
                    'photo_type' => 'exit_plate',
                    'file_path' => $exitPlatePhoto->store("photos/{$locked->business_id}/{$locked->location_id}", $disk),
                    'uploaded_by' => $actor->id,
                ]);
            }

            $latestPayment = $locked->payments()->where('status', 'completed')->latest('paid_at')->first();
            if (! $locked->receipts()->where('receipt_type', 'payment')->exists()) {
                ParkingReceipt::create([
                    'business_id' => $locked->business_id,
                    'location_id' => $locked->location_id,
                    'parking_session_id' => $locked->id,
                    'payment_id' => $latestPayment?->id,
                    'receipt_number' => 'RCP-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                    'receipt_type' => 'payment',
                    'issued_by' => $actor->id,
                    'issued_at' => now(),
                    'snapshot_json' => [
                        'ticket_number' => $locked->ticket_number,
                        'billable_hours' => $locked->billable_hours,
                        'entry_hourly_rate' => (float) $locked->entry_hourly_rate,
                        'total_amount' => (float) $locked->total_amount,
                        'payment_method' => $latestPayment?->method ?? 'exception',
                        'payment_reference' => $latestPayment?->reference,
                    ],
                ]);
            }

            $this->auditLogService->log(
                action: $isPaid ? 'session.completed' : 'session.exception_checkout',
                actor: $actor,
                auditable: $locked,
                newValues: [
                    'exit_time' => $locked->exit_time?->toIso8601String(),
                    'billable_hours' => $locked->billable_hours,
                    'total_amount' => (float) $locked->total_amount,
                    'payment_status' => $locked->payment_status,
                ],
                reason: $isPaid ? null : $cleanException,
                businessId: $locked->business_id,
                locationId: $locked->location_id,
            );

            return $locked->fresh(['vehicle', 'category', 'location', 'payments', 'photos', 'receipts']);
        });
    }

    public function cancelSession(ParkingSession $session, User $actor, string $reason): ParkingSession
    {
        if ($session->session_status === ParkingSession::STATUS_COMPLETED) {
            throw ValidationException::withMessages(['session' => 'Completed sessions cannot be cancelled.']);
        }

        $old = ['session_status' => $session->session_status];
        $session->update([
            'session_status' => ParkingSession::STATUS_CANCELLED,
            'cancellation_reason' => trim($reason),
        ]);

        $this->auditLogService->log(
            action: 'session.cancelled',
            actor: $actor,
            auditable: $session,
            oldValues: $old,
            newValues: ['session_status' => ParkingSession::STATUS_CANCELLED],
            reason: trim($reason),
            businessId: $session->business_id,
            locationId: $session->location_id,
        );

        return $session->fresh();
    }
}
