<?php

namespace App\Http\Controllers;

use App\Models\ParkingCamera;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\Vehicle;
use App\Models\VehicleBrand;
use App\Models\VehicleCategory;
use App\Services\AnprService;
use App\Services\CapacityService;
use App\Services\ParkingWorkflowService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GateController extends Controller
{
    public function __construct(
        private readonly AnprService $anprService,
        private readonly ParkingWorkflowService $workflowService,
        private readonly PaymentService $paymentService,
        private readonly CapacityService $capacityService,
    ) {}

    public function scanView(Request $request, ?string $defaultMode = null): View
    {
        $user = $request->user();
        $canEntry = $user->can('register vehicle entry');
        $canExit = $user->can('process vehicle exit');
        abort_unless($canEntry || $canExit, 403);

        $mode = $defaultMode ?? $request->query('mode', $canEntry ? 'entry' : 'exit');
        if ($mode === 'entry' && ! $canEntry) {
            $mode = 'exit';
        } elseif ($mode === 'exit' && ! $canExit) {
            $mode = 'entry';
        }

        $locations = ParkingLocation::whereIn('id', $user->accessibleLocationIds()->all() ?: [-1])->get();
        $businessIds = $user->isSuperAdmin()
            ? $locations->pluck('business_id')->unique()->all()
            : [$user->business_id];
        $categories = VehicleCategory::whereIn('business_id', $businessIds ?: [-1])->where('is_active', true)->orderBy('name')->get();
        $brands = VehicleBrand::whereIn('business_id', $businessIds ?: [-1])->where('is_active', true)->orderBy('name')->get();

        // Active hourly rates per branch — Entry Gate shows only categories that have an assigned rate at the selected branch
        $branchRates = ParkingRate::query()
            ->whereIn('location_id', $locations->pluck('id')->all() ?: [-1])
            ->where('is_active', true)
            ->with('category')
            ->get()
            ->filter(fn (ParkingRate $r) => $r->category && $r->category->is_active)
            ->groupBy('location_id')
            ->map(fn ($rates) => $rates
                ->sortBy(fn (ParkingRate $r) => strtolower($r->category->name))
                ->map(fn (ParkingRate $r) => [
                    'category_id' => $r->vehicle_category_id,
                    'category_name' => $r->category->name,
                    'hourly_rate' => (float) $r->hourly_rate,
                ])
                ->values()
            );

        $registeredGateCameras = ParkingCamera::query()
            ->whereIn('location_id', $locations->pluck('id')->all() ?: [-1])
            ->whereIn('camera_role', [ParkingCamera::ROLE_ENTRY_GATE, ParkingCamera::ROLE_EXIT_GATE])
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (ParkingCamera $c) => [
                'id' => $c->id,
                'location_id' => $c->location_id,
                'name' => $c->name,
                'zone_name' => $c->zone_name,
                'camera_role' => $c->camera_role,
                'stream_type' => $c->stream_type,
                'stream_type_label' => $c->streamTypeLabel(),
                'has_stream_url' => ! empty($c->stream_url),
            ])
            ->values();

        return view('gate.scan', compact('locations', 'categories', 'brands', 'mode', 'canEntry', 'canExit', 'registeredGateCameras', 'branchRates'));
    }

    public function entryView(Request $request): View
    {
        return $this->scanView($request, 'entry');
    }

    public function exitView(Request $request): View
    {
        return $this->scanView($request, 'exit');
    }

    public function anprScan(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('use anpr'), 403);

        $maxKb = (int) config('smartpark.uploads.max_kb', 10240);
        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'gate_type' => ['required', 'in:entry,exit,manual'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,bmp', "max:{$maxKb}"],
        ]);

        abort_unless($user->canAccessLocation((int) $validated['location_id']), 403);
        $location = ParkingLocation::findOrFail($validated['location_id']);

        try {
            $scan = $this->anprService->scanForGate(
                image: $request->file('image'),
                location: $location,
                gateType: $validated['gate_type'],
                actor: $user,
            );
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json(['scan' => $scan], 200);
    }

    public function anprStreamScan(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('use anpr'), 403);

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'gate_type' => ['required', 'in:entry,exit,manual'],
            'camera_id' => ['nullable', 'integer', 'exists:parking_cameras,id'],
            'stream_url' => ['nullable', 'string', 'max:500', 'regex:/^(rtsp|rtsps|http|https):\/\/.+/i'],
        ]);

        abort_unless($user->canAccessLocation((int) $validated['location_id']), 403);
        $location = ParkingLocation::findOrFail($validated['location_id']);

        $streamUrl = trim((string) ($validated['stream_url'] ?? ''));

        if (! empty($validated['camera_id'])) {
            $camera = ParkingCamera::findOrFail((int) $validated['camera_id']);
            abort_unless($user->canAccessLocation($camera->location_id), 403, 'Unauthorized camera.');
            abort_unless($camera->location_id === $location->id, 422, 'Selected camera does not belong to this branch.');
            if (! $camera->is_active || empty($camera->stream_url)) {
                return response()->json(['error' => 'Selected registered camera is inactive or has no stream URL configured.'], 422);
            }
            $streamUrl = $camera->stream_url;
        }

        if ($streamUrl === '') {
            return response()->json(['error' => 'Select a registered gate camera or provide a valid RTSP/HTTP stream URL.'], 422);
        }

        try {
            $scan = $this->anprService->scanFromStream(
                streamUrl: $streamUrl,
                location: $location,
                gateType: $validated['gate_type'],
                actor: $user,
            );
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json(['scan' => $scan], 200);
    }

    public function registerEntry(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('register vehicle entry'), 403);

        $maxKb = (int) config('smartpark.uploads.max_kb', 10240);
        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'vehicle_category_id' => ['required', 'integer', 'exists:vehicle_categories,id'],
            'vehicle_brand_id' => ['nullable', 'integer', 'exists:vehicle_brands,id'],
            'plate_number' => ['required', 'string', 'max:32'],
            'model' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:40'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'entry_anpr_scan_id' => ['nullable', 'integer', 'exists:anpr_scans,id'],
            'capacity_override_reason' => ['nullable', 'string', 'max:255'],
            'vehicle_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,bmp', "max:{$maxKb}"],
            'plate_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,bmp', "max:{$maxKb}"],
        ]);

        abort_unless($user->canAccessLocation((int) $validated['location_id']), 403);
        $location = ParkingLocation::findOrFail($validated['location_id']);

        $session = $this->workflowService->registerEntry(
            location: $location,
            actor: $user,
            data: $validated,
            vehiclePhoto: $request->file('vehicle_photo'),
            platePhoto: $request->file('plate_photo'),
        );

        return response()->json([
            'session' => $session,
            'occupancy' => $this->capacityService->getLocationOccupancySummary($location->id),
        ], 201);
    }

    public function activeSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('process vehicle exit'), 403);

        $data = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
        ]);

        $locationId = (int) $data['location_id'];
        abort_unless($user->canAccessLocation($locationId), 403);

        $sessions = ParkingSession::query()
            ->where('location_id', $locationId)
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
            ->with(['vehicle', 'category'])
            ->latest('entry_time')
            ->get()
            ->map(fn (ParkingSession $s) => [
                'id' => $s->id,
                'ticket_number' => $s->ticket_number,
                'plate_number' => $s->vehicle?->plate_number_raw ?? '',
                'category_name' => $s->category?->name ?? '-',
                'entry_time_short' => $s->entry_time?->format('H:i d/m') ?? '-',
                'session_status' => $s->session_status,
                'payment_status' => $s->payment_status,
            ]);

        return response()->json(['sessions' => $sessions]);
    }

    public function lookupExit(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('process vehicle exit'), 403);

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'plate_number' => ['required', 'string', 'max:32'],
        ]);

        abort_unless($user->canAccessLocation((int) $validated['location_id']), 403);
        $normalized = Vehicle::normalizePlate($validated['plate_number']);

        $session = ParkingSession::query()
            ->where('location_id', $validated['location_id'])
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
            ->whereHas('vehicle', fn ($q) => $q->where('plate_number_normalized', $normalized))
            ->with(['vehicle.brand', 'category', 'location', 'photos', 'payments', 'entryScan'])
            ->first();

        if (! $session) {
            return response()->json([
                'error' => "No active parking session found for plate '{$validated['plate_number']}' at this location.",
            ], 404);
        }

        $billing = $this->workflowService->previewExit($session);

        return response()->json([
            'session' => $session,
            'billing' => $billing,
        ]);
    }

    public function payCash(Request $request, ParkingSession $session): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('collect cash payment') && $user->canAccessLocation($session->location_id), 403);

        $validated = $request->validate([
            'amount_tendered' => ['nullable', 'numeric', 'min:0'],
        ]);

        $payment = $this->paymentService->recordCashPayment(
            session: $session,
            attendant: $user,
            amountTendered: isset($validated['amount_tendered']) ? (float) $validated['amount_tendered'] : null,
        );

        return response()->json(['payment' => $payment, 'session' => $session->fresh()]);
    }

    public function paySnippe(Request $request, ParkingSession $session): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('initiate mobile money') && $user->canAccessLocation($session->location_id), 403);

        $validated = $request->validate([
            'phone_number' => ['required', 'string', 'max:32'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $tx = $this->paymentService->initiateSnippePayment(
            session: $session,
            attendant: $user,
            phoneNumber: $validated['phone_number'],
            idempotencyKey: $validated['idempotency_key'] ?? null,
        );

        return response()->json(['transaction' => $tx, 'session' => $session->fresh()], 202);
    }

    public function completeCheckout(Request $request, ParkingSession $session): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('process vehicle exit') && $user->canAccessLocation($session->location_id), 403);

        $maxKb = (int) config('smartpark.uploads.max_kb', 10240);
        $validated = $request->validate([
            'exit_anpr_scan_id' => ['nullable', 'integer', 'exists:anpr_scans,id'],
            'exception_reason' => ['nullable', 'string', 'max:255'],
            'exit_vehicle_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,bmp', "max:{$maxKb}"],
            'exit_plate_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,bmp', "max:{$maxKb}"],
        ]);

        $completed = $this->workflowService->completeCheckout(
            session: $session,
            actor: $user,
            exitAnprScanId: $validated['exit_anpr_scan_id'] ?? null,
            exitVehiclePhoto: $request->file('exit_vehicle_photo'),
            exitPlatePhoto: $request->file('exit_plate_photo'),
            exceptionReason: $validated['exception_reason'] ?? null,
        );

        return response()->json([
            'session' => $completed,
            'receipt' => $completed->receipts()->where('receipt_type', 'payment')->latest('id')->first(),
        ]);
    }

    public function cancelSession(Request $request, ParkingSession $session): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('cancel session') && $user->canAccessLocation($session->location_id), 403);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $cancelled = $this->workflowService->cancelSession($session, $user, $validated['reason']);

        return response()->json(['session' => $cancelled]);
    }
}
