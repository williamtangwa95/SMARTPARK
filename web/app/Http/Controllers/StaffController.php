<?php

namespace App\Http\Controllers;

use App\Models\ParkingLocation;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('manage attendants') || $user->can('manage managers'), 403);

        $isSuperAdmin = $user->isSuperAdmin();
        $accessibleLocationIds = $user->accessibleLocationIds()->all();
        $locations = ParkingLocation::query()
            ->whereIn('id', $accessibleLocationIds ?: [-1])
            ->with('business')
            ->get();

        $staff = User::query()
            ->when(! $isSuperAdmin, fn ($q) => $q->where('business_id', $user->business_id))
            ->when($isSuperAdmin, fn ($q) => $q->whereNotNull('business_id'))
            ->when($user->isLocationManager(), fn ($q) => $q->whereHas(
                'assignedLocations',
                fn ($lq) => $lq->whereIn('parking_locations.id', $accessibleLocationIds ?: [-1])
            ))
            ->with(['roles', 'assignedLocations', 'business'])
            ->orderBy('name')
            ->get();

        return view('staff.index', compact('staff', 'locations', 'isSuperAdmin'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:Location Manager,Parking Attendant'],
            'location_ids' => ['required', 'array', 'min:1'],
            'location_ids.*' => ['integer', 'exists:parking_locations,id'],
        ]);

        if ($validated['role'] === 'Location Manager') {
            abort_unless($actor->can('manage managers'), 403, 'Only Business Owners or Super Admins can create Location Managers.');
        } else {
            abort_unless($actor->can('manage attendants'), 403);
        }

        // Enforce server-side location ownership/assignment
        foreach ($validated['location_ids'] as $locId) {
            abort_unless($actor->canAccessLocation((int) $locId), 403, 'Cannot assign staff to an unauthorized location.');
        }

        $firstLocation = ParkingLocation::findOrFail($validated['location_ids'][0]);
        $businessId = $actor->isSuperAdmin() ? $firstLocation->business_id : $actor->business_id;

        $member = User::create([
            'business_id' => $businessId,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => $validated['password'],
            'is_active' => true,
        ]);
        $member->assignRole($validated['role']);

        $syncData = [];
        foreach ($validated['location_ids'] as $locId) {
            $syncData[$locId] = ['assigned_by' => $actor->id];
        }
        $member->assignedLocations()->sync($syncData);

        $this->auditLogService->log(
            action: 'staff.assigned',
            actor: $actor,
            auditable: $member,
            newValues: ['role' => $validated['role'], 'location_ids' => $validated['location_ids']],
            businessId: $actor->business_id,
        );

        if ($request->expectsJson()) {
            return response()->json(['user' => $member->load(['roles', 'assignedLocations'])], 201);
        }

        return back()->with('success', "{$validated['role']} '{$member->name}' created and assigned.");
    }

    public function update(Request $request, User $staff): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin() || $actor->isBusinessOwner(), 403, 'Only Business Owners or Super Admins can edit staff members.');
        abort_unless($actor->canAccessBusiness($staff->business_id), 403);
        abort_if($staff->isSuperAdmin() && ! $actor->isSuperAdmin(), 403);
        abort_if($staff->isBusinessOwner() && ! $actor->isSuperAdmin(), 403, 'Business Owner accounts cannot be modified here.');

        $allowedRoles = $actor->isSuperAdmin()
            ? ['Business Owner', 'Location Manager', 'Parking Attendant']
            : ['Location Manager', 'Parking Attendant'];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($staff->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['required', Rule::in($allowedRoles)],
            'is_active' => ['nullable', 'boolean'],
            'location_ids' => ['nullable', 'array'],
            'location_ids.*' => ['integer', 'exists:parking_locations,id'],
        ]);

        if ($validated['role'] !== 'Business Owner') {
            $request->validate(['location_ids' => ['required', 'array', 'min:1']]);
        }

        if ($validated['role'] === 'Business Owner' || $staff->isBusinessOwner()) {
            abort_unless($actor->isSuperAdmin(), 403, 'Only Super Admins can edit Business Owner accounts.');
        } elseif ($validated['role'] === 'Location Manager' || $staff->isLocationManager()) {
            abort_unless($actor->can('manage managers'), 403, 'Only Business Owners or Super Admins can manage Location Managers.');
        } else {
            abort_unless($actor->can('manage attendants'), 403);
        }

        $locationIds = $validated['location_ids'] ?? [];
        foreach ($locationIds as $locId) {
            abort_unless($actor->canAccessLocation((int) $locId), 403, 'Cannot assign staff to an unauthorized location.');
        }

        $old = [
            'name' => $staff->name,
            'email' => $staff->email,
            'phone' => $staff->phone,
            'is_active' => $staff->is_active,
            'role' => $staff->getRoleNames()->first(),
            'location_ids' => $staff->assignedLocations()->pluck('parking_locations.id')->all(),
        ];

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'is_active' => $request->has('is_active') ? (bool) $request->boolean('is_active') : $staff->is_active,
        ];
        if (! empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
        }

        $staff->update($updateData);
        $staff->syncRoles([$validated['role']]);

        if ($validated['role'] !== 'Business Owner') {
            $syncData = [];
            foreach ($locationIds as $locId) {
                $syncData[$locId] = ['assigned_by' => $actor->id];
            }
            $staff->assignedLocations()->sync($syncData);
        }

        $this->auditLogService->log(
            action: 'staff.updated',
            actor: $actor,
            auditable: $staff,
            oldValues: $old,
            newValues: [
                'name' => $staff->name,
                'email' => $staff->email,
                'phone' => $staff->phone,
                'is_active' => $staff->is_active,
                'role' => $validated['role'],
                'location_ids' => $locationIds,
            ],
            businessId: $staff->business_id,
        );

        if ($request->expectsJson()) {
            return response()->json(['user' => $staff->fresh(['roles', 'assignedLocations'])]);
        }

        return back()->with('success', "Staff member '{$staff->name}' updated successfully.");
    }

    public function destroy(Request $request, User $staff): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin() || $actor->isBusinessOwner(), 403, 'Only Business Owners or Super Admins can delete staff members.');
        abort_unless($actor->canAccessBusiness($staff->business_id), 403);

        if ($staff->id === $actor->id) {
            $msg = 'You cannot delete your own account.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->withErrors(['staff' => $msg]);
        }

        if ($staff->isSuperAdmin() || $staff->isBusinessOwner()) {
            abort(403, 'Owner and Super Admin accounts cannot be deleted from the staff list.');
        }

        if ($staff->isLocationManager()) {
            abort_unless($actor->can('manage managers'), 403);
        } else {
            abort_unless($actor->can('manage attendants'), 403);
        }

        $old = ['name' => $staff->name, 'email' => $staff->email, 'role' => $staff->getRoleNames()->first()];
        $businessId = $staff->business_id;
        $staff->assignedLocations()->detach();
        $staff->delete();

        $this->auditLogService->log(
            action: 'staff.deleted',
            actor: $actor,
            oldValues: $old,
            businessId: $businessId,
        );

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Staff member '{$old['name']}' deleted.");
    }

    public function resetPassword(Request $request, User $staff): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isBusinessOwner() || $actor->isSuperAdmin(), 403, 'Only Business Owners or Super Admins can reset staff passwords.');
        abort_unless($actor->canAccessBusiness($staff->business_id), 403);
        abort_if($staff->isSuperAdmin() && ! $actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
        ]);

        $input = trim($validated['identifier']);
        $inputPhoneNorm = preg_replace('/\s+/', '', $input);
        $staffPhoneNorm = $staff->phone ? preg_replace('/\s+/', '', trim($staff->phone)) : '';

        $emailMatches = strcasecmp($input, trim((string) $staff->email)) === 0;
        $phoneMatches = $staffPhoneNorm !== '' && strcasecmp((string) $inputPhoneNorm, (string) $staffPhoneNorm) === 0;

        if (! $emailMatches && ! $phoneMatches) {
            $msg = 'Entered email or phone number does not match this user.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->withErrors(['identifier' => $msg]);
        }

        $defaultPassword = 'SmartPark@2026';
        $staff->update(['password' => $defaultPassword]);

        $this->auditLogService->log(
            action: 'staff.password_reset_default',
            actor: $actor,
            auditable: $staff,
            newValues: ['matched_by' => $emailMatches ? 'email' : 'phone'],
            businessId: $staff->business_id,
        );

        $msg = "Password for '{$staff->name}' has been reset to default: {$defaultPassword}";
        if ($request->expectsJson()) {
            return response()->json(['reset' => true, 'message' => $msg]);
        }

        return back()->with('success', $msg);
    }
}
