<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user()->load(['roles', 'business', 'assignedLocations']);

        return view('profile.index', compact('user'));
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        $old = $user->only(['name', 'email', 'phone']);
        $user->update($validated);

        $this->auditLogService->log(
            action: 'profile.updated',
            actor: $user,
            auditable: $user,
            oldValues: $old,
            newValues: $user->only(['name', 'email', 'phone']),
            businessId: $user->business_id,
        );

        return back()->with('success', 'Your profile details have been updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->update(['password' => $validated['password']]);

        $this->auditLogService->log(
            action: 'profile.password_changed',
            actor: $user,
            auditable: $user,
            businessId: $user->business_id,
        );

        return back()->with('success', 'Your password has been changed successfully.');
    }
}
