<?php

namespace App\Http\Controllers;

use App\Models\ParkingBusiness;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService
    ) {}

    public function edit(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('manage business profile') || $user->can('manage businesses'), 403);

        if ($user->isSuperAdmin()) {
            $businesses = ParkingBusiness::query()
                ->withCount(['locations', 'users'])
                ->orderBy('name')
                ->get();

            $selectedId = $request->integer('business_id');
            $business = ($selectedId ? $businesses->firstWhere('id', $selectedId) : null)
                ?? $businesses->first();
        } else {
            $business = ParkingBusiness::query()
                ->withCount(['locations', 'users'])
                ->findOrFail($user->business_id);
            $businesses = collect([$business]);
        }

        abort_if($business === null, 404, 'No business profile found.');

        $timezones = [
            'Africa/Dar_es_Salaam' => 'Africa/Dar_es_Salaam (EAT, UTC+3)',
            'Africa/Nairobi' => 'Africa/Nairobi (EAT, UTC+3)',
            'Africa/Kampala' => 'Africa/Kampala (EAT, UTC+3)',
            'Africa/Kigali' => 'Africa/Kigali (CAT, UTC+2)',
            'Africa/Johannesburg' => 'Africa/Johannesburg (SAST, UTC+2)',
            'UTC' => 'UTC (Universal Time)',
        ];

        $currencies = ['TZS', 'KES', 'UGX', 'RWF', 'USD'];

        return view('business.edit', compact('business', 'businesses', 'timezones', 'currencies'));
    }

    public function update(Request $request, ParkingBusiness $business): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('manage business profile') || $user->can('manage businesses'), 403);
        abort_unless($user->canAccessBusiness($business->id), 403, 'You are not authorized to update this business.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'timezone' => ['required', 'string', 'timezone'],
            'currency' => ['required', 'string', 'max:10', Rule::in(['TZS', 'KES', 'UGX', 'RWF', 'USD'])],
        ]);

        $old = $business->only(['name', 'phone', 'email', 'address', 'timezone', 'currency']);

        $business->update([
            'name' => trim($validated['name']),
            'phone' => isset($validated['phone']) ? (trim((string) $validated['phone']) ?: null) : null,
            'email' => isset($validated['email']) ? (trim((string) $validated['email']) ?: null) : null,
            'address' => isset($validated['address']) ? (trim((string) $validated['address']) ?: null) : null,
            'timezone' => $validated['timezone'],
            'currency' => strtoupper($validated['currency']),
        ]);

        $this->auditLogService->log(
            action: 'business.updated',
            actor: $user,
            auditable: $business,
            oldValues: $old,
            newValues: $business->only(['name', 'phone', 'email', 'address', 'timezone', 'currency']),
            businessId: $business->id,
        );

        return redirect()
            ->route('business.edit', $user->isSuperAdmin() ? ['business_id' => $business->id] : [])
            ->with('success', "Business details for \"{$business->name}\" have been updated.");
    }
}
