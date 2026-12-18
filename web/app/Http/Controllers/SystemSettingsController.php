<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SystemSettingsController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService
    ) {}

    public function updateNavigationLayout(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403, 'Only Super Admin can change the system navigation layout.');

        $data = $request->validate([
            'layout' => ['required', 'in:top,sidebar'],
        ]);

        $oldLayout = SystemSetting::getValue('navigation_layout', 'top');
        SystemSetting::setValue('navigation_layout', $data['layout'], 'ui');

        $this->auditLogService->log(
            action: 'system.navigation_layout_updated',
            actor: $user,
            oldValues: ['navigation_layout' => $oldLayout],
            newValues: ['navigation_layout' => $data['layout']],
        );

        $label = $data['layout'] === 'sidebar' ? 'Left Sidebar' : 'Top Navbar';

        return back()->with('success', "System navigation layout switched to {$label}.");
    }
}
