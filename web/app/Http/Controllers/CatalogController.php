<?php

namespace App\Http\Controllers;

use App\Models\ParkingBusiness;
use App\Models\ParkingCapacity;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\Vehicle;
use App\Models\VehicleBrand;
use App\Models\VehicleCategory;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(
            $user->can('manage vehicle categories') || $user->can('manage rates') || $user->can('manage capacity'),
            403
        );

        $isSuperAdmin = $user->isSuperAdmin();

        $businesses = $isSuperAdmin
            ? ParkingBusiness::orderBy('name')->get()
            : ParkingBusiness::whereKey($user->business_id)->get();

        $locations = ParkingLocation::query()
            ->when(! $isSuperAdmin, fn ($q) => $q->whereIn('id', $user->accessibleLocationIds()->all() ?: [-1]))
            ->with('business')
            ->orderBy('business_id')
            ->orderBy('name')
            ->get();

        $categories = VehicleCategory::query()
            ->when(! $isSuperAdmin, fn ($q) => $q->where('business_id', $user->business_id))
            ->with('business')
            ->orderBy('business_id')
            ->orderBy('name')
            ->get();

        $brands = VehicleBrand::query()
            ->when(! $isSuperAdmin, fn ($q) => $q->where('business_id', $user->business_id))
            ->orderBy('name')
            ->get();

        $rates = ParkingRate::query()
            ->when(! $isSuperAdmin, fn ($q) => $q->where('business_id', $user->business_id))
            ->with(['business', 'location', 'category'])
            ->orderBy('location_id')
            ->orderBy('vehicle_category_id')
            ->get();

        $capacities = ParkingCapacity::query()
            ->when(! $isSuperAdmin, fn ($q) => $q->where('business_id', $user->business_id))
            ->with(['business', 'location', 'category'])
            ->orderBy('location_id')
            ->orderBy('vehicle_category_id')
            ->get();

        return view('catalog.index', compact(
            'businesses',
            'categories',
            'brands',
            'locations',
            'rates',
            'capacities',
            'isSuperAdmin'
        ));
    }

    public function storeCategory(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage vehicle categories'), 403);

        $validated = $request->validate([
            'business_id' => ['nullable', 'integer', 'exists:parking_businesses,id'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $businessId = $actor->isSuperAdmin()
            ? (int) ($validated['business_id'] ?? ParkingBusiness::query()->value('id'))
            : (int) $actor->business_id;

        if (! $businessId) {
            throw ValidationException::withMessages(['business_id' => 'Please select a business.']);
        }

        $category = VehicleCategory::create([
            'business_id' => $businessId,
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['category' => $category], 201);
        }

        return back()->with('success', "Vehicle category '{$category->name}' added.");
    }

    public function storeBrand(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage vehicle brands'), 403);

        $validated = $request->validate([
            'business_id' => ['nullable', 'integer', 'exists:parking_businesses,id'],
            'name' => ['required', 'string', 'max:80'],
        ]);

        $businessId = $actor->isSuperAdmin()
            ? (int) ($validated['business_id'] ?? ParkingBusiness::query()->value('id'))
            : (int) $actor->business_id;

        if (! $businessId) {
            throw ValidationException::withMessages(['business_id' => 'Please select a business.']);
        }

        $brand = VehicleBrand::firstOrCreate(
            ['business_id' => $businessId, 'name' => $validated['name']],
            ['is_active' => true]
        );

        if ($request->expectsJson()) {
            return response()->json(['brand' => $brand], 201);
        }

        return back()->with('success', "Vehicle brand '{$brand->name}' saved.");
    }

    public function upsertRate(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage rates'), 403, 'You are not authorized to modify parking rates.');

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'vehicle_category_id' => ['required', 'integer', 'exists:vehicle_categories,id'],
            'hourly_rate' => ['required', 'numeric', 'min:0'],
        ]);

        $location = ParkingLocation::findOrFail($validated['location_id']);
        abort_unless($actor->canAccessLocation($location->id), 403);

        $category = VehicleCategory::findOrFail($validated['vehicle_category_id']);
        if ((int) $category->business_id !== (int) $location->business_id) {
            throw ValidationException::withMessages([
                'vehicle_category_id' => 'Selected vehicle category does not belong to this branch\'s business.',
            ]);
        }

        $existing = ParkingRate::where('location_id', $location->id)
            ->where('vehicle_category_id', $category->id)
            ->first();

        $oldRate = $existing?->hourly_rate;

        $rate = ParkingRate::updateOrCreate(
            [
                'location_id' => $location->id,
                'vehicle_category_id' => $category->id,
            ],
            [
                'business_id' => $location->business_id,
                'hourly_rate' => $validated['hourly_rate'],
                'is_active' => true,
            ]
        );

        $this->auditLogService->log(
            action: 'rate.updated',
            actor: $actor,
            auditable: $rate,
            oldValues: $oldRate !== null ? ['hourly_rate' => (float) $oldRate] : null,
            newValues: ['hourly_rate' => (float) $rate->hourly_rate],
            businessId: $location->business_id,
            locationId: $location->id,
        );

        if ($request->expectsJson()) {
            return response()->json(['rate' => $rate->load(['location', 'category'])], 200);
        }

        return back()->with('success', "Hourly rate for {$location->name} ({$category->name}) updated to ".number_format((float) $rate->hourly_rate, 0).' TZS/hr.');
    }

    public function upsertCapacity(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage capacity'), 403, 'You are not authorized to modify parking capacity.');

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'vehicle_category_id' => ['required', 'integer', 'exists:vehicle_categories,id'],
            'total_spaces' => ['required', 'integer', 'min:0'],
        ]);

        $location = ParkingLocation::findOrFail($validated['location_id']);
        abort_unless($actor->canAccessLocation($location->id), 403);

        $category = VehicleCategory::findOrFail($validated['vehicle_category_id']);
        if ((int) $category->business_id !== (int) $location->business_id) {
            throw ValidationException::withMessages([
                'vehicle_category_id' => 'Selected vehicle category does not belong to this branch\'s business.',
            ]);
        }

        $existing = ParkingCapacity::where('location_id', $location->id)
            ->where('vehicle_category_id', $category->id)
            ->first();

        $capacity = ParkingCapacity::updateOrCreate(
            [
                'location_id' => $location->id,
                'vehicle_category_id' => $category->id,
            ],
            [
                'business_id' => $location->business_id,
                'total_spaces' => $validated['total_spaces'],
            ]
        );

        $this->auditLogService->log(
            action: 'capacity.updated',
            actor: $actor,
            auditable: $capacity,
            oldValues: $existing ? ['total_spaces' => $existing->total_spaces] : null,
            newValues: ['total_spaces' => $capacity->total_spaces],
            businessId: $location->business_id,
            locationId: $location->id,
        );

        if ($request->expectsJson()) {
            return response()->json(['capacity' => $capacity], 200);
        }

        return back()->with('success', "Parking capacity for {$location->name} ({$category->name}) updated.");
    }

    public function bulkUpsertRates(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage rates'), 403, 'You are not authorized to modify parking rates.');

        $validated = $request->validate([
            'rates' => ['required', 'array', 'min:1'],
            'rates.*.location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'rates.*.vehicle_category_id' => ['required', 'integer', 'exists:vehicle_categories,id'],
            'rates.*.hourly_rate' => ['required', 'numeric', 'min:0'],
        ]);

        $updatedCount = 0;

        DB::transaction(function () use ($validated, $actor, &$updatedCount) {
            foreach ($validated['rates'] as $item) {
                $location = ParkingLocation::findOrFail($item['location_id']);
                abort_unless($actor->canAccessLocation($location->id), 403);

                $category = VehicleCategory::findOrFail($item['vehicle_category_id']);
                if ((int) $category->business_id !== (int) $location->business_id) {
                    throw ValidationException::withMessages([
                        'rates' => 'Category does not belong to the selected branch business.',
                    ]);
                }

                $newRate = round((float) $item['hourly_rate'], 2);
                $existing = ParkingRate::where('location_id', $location->id)
                    ->where('vehicle_category_id', $category->id)
                    ->first();

                if ($existing && abs((float) $existing->hourly_rate - $newRate) < 0.001) {
                    continue;
                }

                $oldRate = $existing?->hourly_rate;
                $rate = ParkingRate::updateOrCreate(
                    ['location_id' => $location->id, 'vehicle_category_id' => $category->id],
                    ['business_id' => $location->business_id, 'hourly_rate' => $newRate, 'is_active' => true]
                );

                $this->auditLogService->log(
                    action: 'rate.updated',
                    actor: $actor,
                    auditable: $rate,
                    oldValues: $oldRate !== null ? ['hourly_rate' => (float) $oldRate] : null,
                    newValues: ['hourly_rate' => (float) $rate->hourly_rate],
                    businessId: $location->business_id,
                    locationId: $location->id,
                );
                $updatedCount++;
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['updated_count' => $updatedCount], 200);
        }

        $msg = $updatedCount > 0
            ? "Updated {$updatedCount} branch hourly rate(s) successfully."
            : 'No rate changes were detected.';

        return back()->with('success', $msg);
    }

    public function bulkUpsertCapacity(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage capacity'), 403, 'You are not authorized to modify parking capacity.');

        $validated = $request->validate([
            'capacities' => ['required', 'array', 'min:1'],
            'capacities.*.location_id' => ['required', 'integer', 'exists:parking_locations,id'],
            'capacities.*.vehicle_category_id' => ['required', 'integer', 'exists:vehicle_categories,id'],
            'capacities.*.total_spaces' => ['required', 'integer', 'min:0'],
        ]);

        $updatedCount = 0;

        DB::transaction(function () use ($validated, $actor, &$updatedCount) {
            foreach ($validated['capacities'] as $item) {
                $location = ParkingLocation::findOrFail($item['location_id']);
                abort_unless($actor->canAccessLocation($location->id), 403);

                $category = VehicleCategory::findOrFail($item['vehicle_category_id']);
                if ((int) $category->business_id !== (int) $location->business_id) {
                    throw ValidationException::withMessages([
                        'capacities' => 'Category does not belong to the selected branch business.',
                    ]);
                }

                $newSpaces = (int) $item['total_spaces'];
                $existing = ParkingCapacity::where('location_id', $location->id)
                    ->where('vehicle_category_id', $category->id)
                    ->first();

                if ($existing && (int) $existing->total_spaces === $newSpaces) {
                    continue;
                }

                $oldSpaces = $existing?->total_spaces;
                $capacity = ParkingCapacity::updateOrCreate(
                    ['location_id' => $location->id, 'vehicle_category_id' => $category->id],
                    ['business_id' => $location->business_id, 'total_spaces' => $newSpaces]
                );

                $this->auditLogService->log(
                    action: 'capacity.updated',
                    actor: $actor,
                    auditable: $capacity,
                    oldValues: $oldSpaces !== null ? ['total_spaces' => (int) $oldSpaces] : null,
                    newValues: ['total_spaces' => (int) $capacity->total_spaces],
                    businessId: $location->business_id,
                    locationId: $location->id,
                );
                $updatedCount++;
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['updated_count' => $updatedCount], 200);
        }

        $msg = $updatedCount > 0
            ? "Updated {$updatedCount} branch capacity record(s) successfully."
            : 'No capacity changes were detected.';

        return back()->with('success', $msg);
    }

    public function destroyRate(Request $request, ParkingRate $rate): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage rates') && $actor->canAccessLocation($rate->location_id), 403);

        $old = ['location_id' => $rate->location_id, 'vehicle_category_id' => $rate->vehicle_category_id, 'hourly_rate' => (float) $rate->hourly_rate];
        $businessId = $rate->business_id;
        $locationId = $rate->location_id;
        $rate->delete();

        $this->auditLogService->log(
            action: 'rate.deleted',
            actor: $actor,
            oldValues: $old,
            businessId: $businessId,
            locationId: $locationId,
        );

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', 'Hourly rate deleted.');
    }

    public function destroyCapacity(Request $request, ParkingCapacity $capacity): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage capacity') && $actor->canAccessLocation($capacity->location_id), 403);

        $old = ['location_id' => $capacity->location_id, 'vehicle_category_id' => $capacity->vehicle_category_id, 'total_spaces' => (int) $capacity->total_spaces];
        $businessId = $capacity->business_id;
        $locationId = $capacity->location_id;
        $capacity->delete();

        $this->auditLogService->log(
            action: 'capacity.deleted',
            actor: $actor,
            oldValues: $old,
            businessId: $businessId,
            locationId: $locationId,
        );

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', 'Capacity record deleted.');
    }

    public function destroyCategory(Request $request, VehicleCategory $category): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage vehicle categories') && $actor->canAccessBusiness($category->business_id), 403);

        $inUse = Vehicle::where('vehicle_category_id', $category->id)->exists()
            || ParkingSession::where('vehicle_category_id', $category->id)->exists();

        if ($inUse) {
            $msg = "Cannot delete category '{$category->name}' because it is already used by registered vehicles or parking sessions.";
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 422);
            }

            return back()->withErrors(['category' => $msg]);
        }

        $old = ['name' => $category->name, 'slug' => $category->slug];
        $businessId = $category->business_id;
        $category->delete();

        $this->auditLogService->log(
            action: 'category.deleted',
            actor: $actor,
            oldValues: $old,
            businessId: $businessId,
        );

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Vehicle category '{$old['name']}' deleted.");
    }

    public function destroyBrand(Request $request, VehicleBrand $brand): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage vehicle brands') && $actor->canAccessBusiness($brand->business_id), 403);

        $old = ['name' => $brand->name];
        $businessId = $brand->business_id;
        $brand->delete();

        $this->auditLogService->log(
            action: 'brand.deleted',
            actor: $actor,
            oldValues: $old,
            businessId: $businessId,
        );

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Vehicle brand '{$old['name']}' deleted.");
    }

    public function updateCategory(Request $request, VehicleCategory $category): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage vehicle categories') && $actor->canAccessBusiness($category->business_id), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $newSlug = Str::slug($validated['name']);
        $duplicate = VehicleCategory::where('business_id', $category->business_id)
            ->where('slug', $newSlug)
            ->whereKeyNot($category->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['name' => "A category named '{$validated['name']}' already exists."]);
        }

        $old = ['name' => $category->name, 'slug' => $category->slug, 'description' => $category->description];
        $category->update([
            'name' => $validated['name'],
            'slug' => $newSlug,
            'description' => $validated['description'] ?? null,
        ]);

        $this->auditLogService->log(
            action: 'category.updated',
            actor: $actor,
            auditable: $category,
            oldValues: $old,
            newValues: ['name' => $category->name, 'slug' => $category->slug, 'description' => $category->description],
            businessId: $category->business_id,
        );

        if ($request->expectsJson()) {
            return response()->json(['category' => $category->fresh()]);
        }

        return back()->with('success', "Vehicle category updated to '{$category->name}'.");
    }

    public function updateBrand(Request $request, VehicleBrand $brand): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage vehicle brands') && $actor->canAccessBusiness($brand->business_id), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ]);

        $duplicate = VehicleBrand::where('business_id', $brand->business_id)
            ->where('name', $validated['name'])
            ->whereKeyNot($brand->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['name' => "A brand named '{$validated['name']}' already exists."]);
        }

        $old = ['name' => $brand->name];
        $brand->update(['name' => $validated['name']]);

        $this->auditLogService->log(
            action: 'brand.updated',
            actor: $actor,
            auditable: $brand,
            oldValues: $old,
            newValues: ['name' => $brand->name],
            businessId: $brand->business_id,
        );

        if ($request->expectsJson()) {
            return response()->json(['brand' => $brand->fresh()]);
        }

        return back()->with('success', "Vehicle brand updated to '{$brand->name}'.");
    }
}
