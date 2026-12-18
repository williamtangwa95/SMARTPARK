<?php

namespace App\Http\Controllers;

use App\Models\CameraVehicleCount;
use App\Models\ParkingCamera;
use App\Models\ParkingLocation;
use App\Services\AuditLogService;
use App\Services\ParkingMonitorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CameraController extends Controller
{
    public function __construct(
        private readonly ParkingMonitorService $monitorService,
        private readonly AuditLogService $auditLogService,
    ) {}

    private function ensureCanManageCameras($user): void
    {
        if (! $user->isSuperAdmin()) {
            abort(403, 'Only Super Admin can configure parking monitoring cameras.');
        }
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->ensureCanManageCameras($user);
        $locationIds = $user->accessibleLocationIds()->all();
        $safeIds = $locationIds ?: [-1];

        $locations = ParkingLocation::query()
            ->whereIn('id', $safeIds)
            ->orderBy('name')
            ->get();

        $selectedLocationId = $request->integer('location_id');
        $filterIds = ($selectedLocationId && in_array($selectedLocationId, $locationIds, true))
            ? [$selectedLocationId]
            : $locationIds;

        $cameras = ParkingCamera::query()
            ->whereIn('location_id', $filterIds ?: [-1])
            ->with('location')
            ->orderBy('location_id')
            ->orderByRaw("CASE camera_role WHEN 'entry_gate' THEN 1 WHEN 'exit_gate' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get();

        $reconciliation = $this->monitorService->getReconciliationSummary($filterIds);

        $recentCounts = CameraVehicleCount::query()
            ->whereIn('location_id', $filterIds ?: [-1])
            ->with(['camera', 'location', 'triggeredBy'])
            ->latest('captured_at')
            ->limit(15)
            ->get();

        $canManage = $user->isSuperAdmin();

        return view('cameras.index', compact(
            'locations',
            'cameras',
            'reconciliation',
            'recentCounts',
            'selectedLocationId',
            'canManage'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureCanManageCameras($user);

        $data = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'name' => ['required', 'string', 'max:120'],
            'zone_name' => ['nullable', 'string', 'max:120'],
            'camera_role' => ['required', Rule::in([
                ParkingCamera::ROLE_MONITORING,
                ParkingCamera::ROLE_ENTRY_GATE,
                ParkingCamera::ROLE_EXIT_GATE,
            ])],
            'stream_type' => ['required', Rule::in([
                ParkingCamera::STREAM_RTSP,
                ParkingCamera::STREAM_HTTP_SNAPSHOT,
                ParkingCamera::STREAM_MJPEG,
                ParkingCamera::STREAM_MANUAL_TEST,
            ])],
            'stream_url' => ['nullable', 'string', 'max:500'],
            'confidence_threshold' => ['nullable', 'numeric', 'min:0.10', 'max:0.95'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $location = ParkingLocation::findOrFail($data['location_id']);
        abort_unless($user->canAccessLocation($location->id), 403, 'Unauthorized branch.');

        if ($data['stream_type'] !== ParkingCamera::STREAM_MANUAL_TEST && empty(trim((string) ($data['stream_url'] ?? '')))) {
            return back()->withErrors(['stream_url' => 'Stream URL is required for RTSP, HTTP Snapshot, or MJPEG cameras.'])->withInput();
        }

        $camera = ParkingCamera::create([
            'business_id' => $location->business_id,
            'location_id' => $location->id,
            'name' => trim($data['name']),
            'zone_name' => isset($data['zone_name']) ? trim((string) $data['zone_name']) ?: null : null,
            'camera_role' => $data['camera_role'],
            'stream_type' => $data['stream_type'],
            'stream_url' => isset($data['stream_url']) ? trim((string) $data['stream_url']) ?: null : null,
            'confidence_threshold' => $data['confidence_threshold'] ?? 0.30,
            'is_active' => $request->boolean('is_active', true),
            'created_by' => $user->id,
        ]);

        $this->auditLogService->log(
            action: 'camera.created',
            actor: $user,
            auditable: $camera,
            newValues: [
                'name' => $camera->name,
                'zone_name' => $camera->zone_name,
                'camera_role' => $camera->camera_role,
                'stream_type' => $camera->stream_type,
                'is_active' => $camera->is_active,
            ],
            businessId: $location->business_id,
            locationId: $location->id,
        );

        return back()->with('success', "{$camera->roleLabel()} camera \"{$camera->name}\" registered for {$location->name}.");
    }

    public function update(Request $request, ParkingCamera $camera): RedirectResponse
    {
        $user = $request->user();
        $this->ensureCanManageCameras($user);
        abort_unless($user->canAccessLocation($camera->location_id), 403, 'Unauthorized camera.');

        $data = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'name' => ['required', 'string', 'max:120'],
            'zone_name' => ['nullable', 'string', 'max:120'],
            'camera_role' => ['required', Rule::in([
                ParkingCamera::ROLE_MONITORING,
                ParkingCamera::ROLE_ENTRY_GATE,
                ParkingCamera::ROLE_EXIT_GATE,
            ])],
            'stream_type' => ['required', Rule::in([
                ParkingCamera::STREAM_RTSP,
                ParkingCamera::STREAM_HTTP_SNAPSHOT,
                ParkingCamera::STREAM_MJPEG,
                ParkingCamera::STREAM_MANUAL_TEST,
            ])],
            'stream_url' => ['nullable', 'string', 'max:500'],
            'confidence_threshold' => ['nullable', 'numeric', 'min:0.10', 'max:0.95'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $location = ParkingLocation::findOrFail($data['location_id']);
        abort_unless($user->canAccessLocation($location->id), 403, 'Unauthorized branch.');

        if ($data['stream_type'] !== ParkingCamera::STREAM_MANUAL_TEST && empty(trim((string) ($data['stream_url'] ?? '')))) {
            return back()->withErrors(['stream_url' => 'Stream URL is required for RTSP, HTTP Snapshot, or MJPEG cameras.'])->withInput();
        }

        $old = $camera->only(['location_id', 'name', 'zone_name', 'camera_role', 'stream_type', 'is_active']);

        $camera->update([
            'business_id' => $location->business_id,
            'location_id' => $location->id,
            'name' => trim($data['name']),
            'zone_name' => isset($data['zone_name']) ? trim((string) $data['zone_name']) ?: null : null,
            'camera_role' => $data['camera_role'],
            'stream_type' => $data['stream_type'],
            'stream_url' => isset($data['stream_url']) ? trim((string) $data['stream_url']) ?: null : null,
            'confidence_threshold' => $data['confidence_threshold'] ?? $camera->confidence_threshold,
            'is_active' => $request->boolean('is_active'),
        ]);

        $this->auditLogService->log(
            action: 'camera.updated',
            actor: $user,
            auditable: $camera,
            oldValues: $old,
            newValues: $camera->only(['location_id', 'name', 'zone_name', 'camera_role', 'stream_type', 'is_active']),
            businessId: $location->business_id,
            locationId: $location->id,
        );

        return back()->with('success', "Camera \"{$camera->name}\" updated.");
    }

    public function destroy(Request $request, ParkingCamera $camera): RedirectResponse
    {
        $user = $request->user();
        $this->ensureCanManageCameras($user);
        abort_unless($user->canAccessLocation($camera->location_id), 403, 'Unauthorized camera.');

        $name = $camera->name;
        $businessId = $camera->business_id;
        $locationId = $camera->location_id;

        $this->auditLogService->log(
            action: 'camera.deleted',
            actor: $user,
            auditable: $camera,
            oldValues: ['name' => $name, 'zone_name' => $camera->zone_name],
            businessId: $businessId,
            locationId: $locationId,
        );

        $camera->delete();

        return back()->with('success', "Monitoring camera \"{$name}\" removed.");
    }

    /**
     * Trigger a live vehicle count on a single registered monitoring camera
     * (either from its configured RTSP/HTTP stream or via an uploaded test photo).
     */
    public function scan(Request $request, ParkingCamera $camera): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAccessLocation($camera->location_id), 403, 'Unauthorized camera.');

        $request->validate([
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,bmp', 'max:15360'],
        ]);

        $result = $this->monitorService->scanCamera(
            camera: $camera,
            actor: $user,
            testImage: $request->file('image')
        );

        $reconciliation = $this->monitorService->getReconciliationSummary($user->accessibleLocationIds()->all());

        return response()->json([
            'ok' => $result['ok'],
            'error' => $result['error'] ?? null,
            'camera_id' => $camera->id,
            'camera_name' => $camera->name,
            'detected_total' => $result['detected_total'] ?? null,
            'breakdown' => $result['breakdown'] ?? null,
            'location_camera_total' => $result['location_camera_total'] ?? null,
            'system_active_count' => $result['system_active_count'] ?? null,
            'variance' => $result['variance'] ?? null,
            'snapshot_url' => $result['snapshot_url'] ?? null,
            'processing_time_ms' => $result['processing_time_ms'] ?? null,
            'checked_at' => now()->format('H:i:s'),
            'reconciliation' => $reconciliation,
        ], $result['ok'] ? 200 : 502);
    }

    /**
     * Trigger a live scan across all active stream-enabled monitoring cameras in accessible branches.
     */
    public function scanAll(Request $request): JsonResponse
    {
        $user = $request->user();
        $locationIds = $user->accessibleLocationIds()->all();

        $selectedLocationId = $request->integer('location_id');
        if ($selectedLocationId && in_array($selectedLocationId, $locationIds, true)) {
            $locationIds = [$selectedLocationId];
        }

        $cameras = ParkingCamera::query()
            ->whereIn('location_id', $locationIds ?: [-1])
            ->where('camera_role', ParkingCamera::ROLE_MONITORING)
            ->where('is_active', true)
            ->whereNotNull('stream_url')
            ->where('stream_url', '!=', '')
            ->get();

        $results = [];
        $succeeded = 0;
        $failed = 0;

        foreach ($cameras as $camera) {
            $res = $this->monitorService->scanCamera($camera, $user);
            if ($res['ok']) {
                $succeeded++;
            } else {
                $failed++;
            }
            $results[] = [
                'camera_id' => $camera->id,
                'camera_name' => $camera->name,
                'location_id' => $camera->location_id,
                'ok' => $res['ok'],
                'detected_total' => $res['detected_total'] ?? null,
                'error' => $res['error'] ?? null,
            ];
        }

        $reconciliation = $this->monitorService->getReconciliationSummary($user->accessibleLocationIds()->all());

        return response()->json([
            'ok' => true,
            'scanned_count' => $cameras->count(),
            'succeeded' => $succeeded,
            'failed' => $failed,
            'results' => $results,
            'reconciliation' => $reconciliation,
        ]);
    }
}
