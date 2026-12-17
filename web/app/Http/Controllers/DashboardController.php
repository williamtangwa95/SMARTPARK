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
        $monthStart = now()->startOfMonth();

        $activeSessions = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
            ->with(['vehicle', 'category', 'location'])
            ->latest('entry_time')
            ->get();

        $recentCompleted = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->where('session_status', ParkingSession::STATUS_COMPLETED)
            ->with(['vehicle', 'category', 'location'])
            ->latest('exit_time')
            ->limit(10)
            ->get();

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

        return view('dashboard.index', compact(
            'user',
            'locations',
            'activeSessions',
            'recentCompleted',
            'todayEntries',
            'todayExits',
            'todayRevenue',
            'monthlyRevenue',
            'cashRevenue',
            'mobileRevenue',
            'anprHealth',
            'businessesCount',
            'cameraReconciliation'
        ));
    }
}
