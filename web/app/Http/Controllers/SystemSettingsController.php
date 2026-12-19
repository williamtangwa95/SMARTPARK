<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SystemSettingsController extends Controller
{
    public const FONT_OPTIONS = [
        'system' => [
            'label' => 'System Default (Segoe UI)',
            'css' => '"Segoe UI", system-ui, -apple-system, sans-serif',
            'google_href' => null,
            'description' => 'Fast native OS typography with zero external font download.',
        ],
        'inter' => [
            'label' => 'Inter',
            'css' => '"Inter", "Segoe UI", system-ui, sans-serif',
            'google_href' => 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap',
            'description' => 'Crisp, high-legibility modern interface font built for dashboards.',
        ],
        'poppins' => [
            'label' => 'Poppins',
            'css' => '"Poppins", "Segoe UI", system-ui, sans-serif',
            'google_href' => 'https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap',
            'description' => 'Clean geometric sans-serif with a bold, contemporary presence.',
        ],
        'plus_jakarta' => [
            'label' => 'Plus Jakarta Sans',
            'css' => '"Plus Jakarta Sans", "Segoe UI", system-ui, sans-serif',
            'google_href' => 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap',
            'description' => 'Refined executive typography designed for modern web apps.',
        ],
        'roboto' => [
            'label' => 'Roboto',
            'css' => '"Roboto", "Segoe UI", system-ui, sans-serif',
            'google_href' => 'https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap',
            'description' => 'Balanced, neutral corporate font widely used in enterprise tools.',
        ],
        'nunito' => [
            'label' => 'Nunito',
            'css' => '"Nunito", "Segoe UI", system-ui, sans-serif',
            'google_href' => 'https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap',
            'description' => 'Soft, friendly rounded sans-serif with comfortable readability.',
        ],
        'dm_sans' => [
            'label' => 'DM Sans',
            'css' => '"DM Sans", "Segoe UI", system-ui, sans-serif',
            'google_href' => 'https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap',
            'description' => 'Minimalist low-contrast geometric font for clean data tables.',
        ],
    ];

    public function __construct(
        private readonly AuditLogService $auditLogService
    ) {}

    public static function resolveFontConfig(?string $fontKey = null): array
    {
        $key = $fontKey ?? SystemSetting::getValue('font_family', 'system');

        return self::FONT_OPTIONS[$key] ?? self::FONT_OPTIONS['system'];
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only Super Admin can access system settings.');

        $currentLayout = SystemSetting::getValue('navigation_layout', 'top');
        $currentFont = SystemSetting::getValue('font_family', 'system');
        $fontOptions = self::FONT_OPTIONS;

        return view('settings.index', compact('currentLayout', 'currentFont', 'fontOptions'));
    }

    public function updateAppearance(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403, 'Only Super Admin can update system settings.');

        $data = $request->validate([
            'navigation_layout' => ['required', 'in:top,sidebar'],
            'font_family' => ['required', Rule::in(array_keys(self::FONT_OPTIONS))],
        ]);

        $old = [
            'navigation_layout' => SystemSetting::getValue('navigation_layout', 'top'),
            'font_family' => SystemSetting::getValue('font_family', 'system'),
        ];

        SystemSetting::setValue('navigation_layout', $data['navigation_layout'], 'ui');
        SystemSetting::setValue('font_family', $data['font_family'], 'ui');

        $this->auditLogService->log(
            action: 'system.appearance_updated',
            actor: $user,
            oldValues: $old,
            newValues: $data,
        );

        return back()->with('success', 'System appearance settings (navigation layout & font style) updated.');
    }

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
