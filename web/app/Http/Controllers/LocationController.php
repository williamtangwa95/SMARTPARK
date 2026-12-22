<?php

namespace App\Http\Controllers;

use App\Models\ParkingBusiness;
use App\Models\ParkingLocation;
use App\Models\ParkingSession;
use App\Services\AuditLogService;
use App\Services\CapacityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LocationController extends Controller
{
    public function __construct(
        private readonly CapacityService $capacityService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $isSuperAdmin = $user->isSuperAdmin();
        $businesses = $isSuperAdmin
            ? ParkingBusiness::orderBy('name')->get()
            : ParkingBusiness::whereKey($user->business_id)->get();

        $accessibleIds = $user->accessibleLocationIds()->all();
        $occupancyByLocation = $this->capacityService->getBulkLocationOccupancySummary($accessibleIds);

        $locations = ParkingLocation::query()
            ->whereIn('id', $accessibleIds ?: [-1])
            ->with(['business:id,name'])
            ->withCount('users')
            ->orderBy('name')
            ->get()
            ->map(function (ParkingLocation $loc) use ($occupancyByLocation) {
                $loc->occupancy = $occupancyByLocation->get($loc->id, collect());

                return $loc;
            });

        return view('locations.index', compact('locations', 'businesses', 'isSuperAdmin'));
    }

    public function show(Request $request, ParkingLocation $location): View|JsonResponse
    {
        abort_unless($request->user()->canAccessLocation($location->id), 403, 'You are not authorized to access this parking location.');

        $occupancy = $this->capacityService->getLocationOccupancySummary($location->id);
        if ($request->expectsJson()) {
            return response()->json(['location' => $location, 'occupancy' => $occupancy]);
        }

        $location->load(['business', 'rates.category', 'capacities.category', 'users.roles']);
        $activeSessionsCount = ParkingSession::query()
            ->where('location_id', $location->id)
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
            ->count();

        $ratesByCategory = $location->rates->keyBy('vehicle_category_id');

        return view('locations.show', compact('location', 'occupancy', 'activeSessionsCount', 'ratesByCategory'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('manage locations'), 403);

        $validated = $request->validate([
            'business_id' => ['nullable', 'integer', 'exists:parking_businesses,id'],
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'contact_email' => ['nullable', 'email'],
            'operating_status' => ['nullable', 'in:open,closed,maintenance'],
        ]);

        $businessId = $request->user()->isSuperAdmin()
            ? (int) ($validated['business_id'] ?? ParkingBusiness::query()->value('id'))
            : (int) $request->user()->business_id;

        $location = ParkingLocation::create([
            'business_id' => $businessId,
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'address' => $validated['address'] ?? null,
            'description' => $validated['description'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'operating_status' => $validated['operating_status'] ?? 'open',
            'is_active' => true,
        ]);

        $this->auditLogService->log(
            action: 'location.created',
            actor: $request->user(),
            auditable: $location,
            newValues: $location->toArray(),
            businessId: $location->business_id,
            locationId: $location->id,
        );

        if ($request->expectsJson()) {
            return response()->json(['location' => $location], 201);
        }

        return back()->with('success', "Parking location '{$location->name}' created.");
    }

    public function update(Request $request, ParkingLocation $location): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage locations') && $actor->canAccessLocation($location->id), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'contact_email' => ['nullable', 'email'],
            'operating_status' => ['required', 'in:open,closed,maintenance'],
        ]);

        $old = $location->only(['name', 'code', 'address', 'contact_phone', 'operating_status']);
        $location->update($validated);

        $this->auditLogService->log(
            action: 'location.updated',
            actor: $actor,
            auditable: $location,
            oldValues: $old,
            newValues: $location->only(['name', 'code', 'address', 'contact_phone', 'operating_status']),
            businessId: $location->business_id,
            locationId: $location->id,
        );

        if ($request->expectsJson()) {
            return response()->json(['location' => $location->fresh()]);
        }

        return back()->with('success', "Parking location '{$location->name}' updated.");
    }

    public function destroy(Request $request, ParkingLocation $location): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage locations') && $actor->canAccessLocation($location->id), 403);

        if (ParkingSession::where('location_id', $location->id)->exists()) {
            $msg = "Cannot delete '{$location->name}' because it has recorded parking sessions. Set its status to Closed instead.";
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 422);
            }

            return back()->withErrors(['location' => $msg]);
        }

        $old = ['name' => $location->name, 'code' => $location->code];
        $businessId = $location->business_id;
        $locationId = $location->id;
        $location->delete();

        $this->auditLogService->log(
            action: 'location.deleted',
            actor: $actor,
            oldValues: $old,
            businessId: $businessId,
            locationId: $locationId,
        );

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Parking location '{$old['name']}' deleted.");
    }
}
