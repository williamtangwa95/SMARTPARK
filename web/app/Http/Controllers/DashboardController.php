<?php

namespace App\Http\Controllers;

use App\Models\ParkingBusiness;
use App\Models\ParkingLocation;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Services\AnprService;
use App\Services\CapacityService;
use App\Services\ParkingMonitorService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly CapacityService $capacityService,
        private readonly AnprService $anprService,
        private readonly ParkingMonitorService $monitorService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $locationIds = $user->accessibleLocationIds()->all();
        $safeIds = $locationIds ?: [-1];

        $todayStart = now()->startOfDay();
        $yesterdayStart = now()->subDay()->startOfDay();
        $yesterdayEnd = now()->subDay()->endOfDay();
        $monthStart = now()->startOfMonth();

        $activeSessionsCount = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
            ->count();

        $completedSessionsCount = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->where('session_status', ParkingSession::STATUS_COMPLETED)
            ->count();

        $todayEntries = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->where('entry_time', '>=', $todayStart)
            ->count();

        $todayExits = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->where('session_status', ParkingSession::STATUS_COMPLETED)
            ->where('exit_time', '>=', $todayStart)
            ->count();

        $todayRevenue = (float) Payment::query()
            ->whereIn('location_id', $safeIds)
            ->where('status', Payment::STATUS_COMPLETED)
            ->where('paid_at', '>=', $todayStart)
            ->sum('amount');

        $yesterdayRevenue = (float) Payment::query()
            ->whereIn('location_id', $safeIds)
            ->where('status', Payment::STATUS_COMPLETED)
            ->whereBetween('paid_at', [$yesterdayStart, $yesterdayEnd])
            ->sum('amount');

        $monthlyRevenue = (float) Payment::query()
            ->whereIn('location_id', $safeIds)
            ->where('status', Payment::STATUS_COMPLETED)
            ->where('paid_at', '>=', $monthStart)
            ->sum('amount');

        $cashRevenue = (float) Payment::query()
            ->whereIn('location_id', $safeIds)
            ->where('status', Payment::STATUS_COMPLETED)
            ->where('method', Payment::METHOD_CASH)
            ->where('paid_at', '>=', $monthStart)
            ->sum('amount');

        $mobileRevenue = (float) Payment::query()
            ->whereIn('location_id', $safeIds)
            ->where('status', Payment::STATUS_COMPLETED)
            ->where('method', Payment::METHOD_MOBILE_MONEY)
            ->where('paid_at', '>=', $monthStart)
            ->sum('amount');

        $locations = ParkingLocation::query()
            ->whereIn('id', $safeIds)
            ->get()
            ->map(function (ParkingLocation $loc) {
                $loc->occupancy = $this->capacityService->getLocationOccupancySummary($loc->id);

                return $loc;
            });

        $anprHealth = $user->isSuperAdmin() || $user->isBusinessOwner()
            ? $this->anprService->health()
            : null;

        $businessesCount = $user->isSuperAdmin() ? ParkingBusiness::count() : 1;
        $cameraReconciliation = $this->monitorService->getReconciliationSummary($locationIds);

        // 7-day Revenue & Entries trend for interactive Dashboard chart
        $chartDays = collect(range(6, 0))->map(fn (int $daysAgo) => now()->subDays($daysAgo)->startOfDay());
        $weekStart = $chartDays->first();

        $dailyPayments = Payment::query()
            ->whereIn('location_id', $safeIds)
            ->where('status', Payment::STATUS_COMPLETED)
            ->where('paid_at', '>=', $weekStart)
            ->get(['paid_at', 'amount'])
            ->groupBy(fn ($p) => $p->paid_at?->format('Y-m-d'));

        $dailyEntries = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->where('entry_time', '>=', $weekStart)
            ->get(['entry_time'])
            ->groupBy(fn ($s) => $s->entry_time?->format('Y-m-d'));

        $trendLabels = [];
        $trendRevenue = [];
        $trendEntries = [];
        foreach ($chartDays as $day) {
            $key = $day->format('Y-m-d');
            $trendLabels[] = $day->format('D d');
            $trendRevenue[] = round((float) ($dailyPayments->get($key)?->sum('amount') ?? 0), 0);
            $trendEntries[] = (int) ($dailyEntries->get($key)?->count() ?? 0);
        }

        // Monthly revenue by Vehicle Category for Doughnut chart
        $categoryBreakdown = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->where('payment_status', ParkingSession::PAYMENT_PAID)
            ->where('entry_time', '>=', $monthStart)
            ->selectRaw('vehicle_category_id, SUM(total_amount) as revenue, COUNT(*) as total_sessions')
            ->groupBy('vehicle_category_id')
            ->with('category')
            ->orderByDesc('revenue')
            ->get();

        $catLabels = $categoryBreakdown->map(fn ($r) => $r->category?->name ?? 'Other')->values()->all();
        $catRevenues = $categoryBreakdown->map(fn ($r) => round((float) $r->revenue, 0))->values()->all();

        return view('dashboard.index', compact(
            'user',
            'locations',
            'activeSessionsCount',
            'completedSessionsCount',
            'todayEntries',
            'todayExits',
            'todayRevenue',
            'yesterdayRevenue',
            'monthlyRevenue',
            'cashRevenue',
            'mobileRevenue',
            'anprHealth',
            'businessesCount',
            'cameraReconciliation',
            'trendLabels',
            'trendRevenue',
            'trendEntries',
            'catLabels',
            'catRevenues'
        ));
    }
}
