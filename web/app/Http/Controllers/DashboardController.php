<?php

namespace App\Http\Controllers;

use App\Models\AnprScan;
use App\Models\ParkingBusiness;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Services\AnprService;
use App\Services\BillingEngine;
use App\Services\CapacityService;
use App\Services\ParkingMonitorService;
use App\Services\ParkingWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly CapacityService $capacityService,
        private readonly AnprService $anprService,
        private readonly ParkingMonitorService $monitorService,
        private readonly ParkingWorkflowService $workflowService,
        private readonly BillingEngine $billingEngine,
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

        $occupancyByLocation = $this->capacityService->getBulkLocationOccupancySummary($locationIds);

        $locations = ParkingLocation::query()
            ->whereIn('id', $safeIds)
            ->orderBy('name')
            ->get()
            ->map(function (ParkingLocation $loc) use ($occupancyByLocation) {
                $loc->occupancy = $occupancyByLocation->get($loc->id, collect());

                return $loc;
            });

        $anprHealth = $user->isSuperAdmin() || $user->isBusinessOwner()
            ? $this->anprService->health()
            : null;

        $businessesCount = $user->isSuperAdmin() ? ParkingBusiness::count() : 1;
        $cameraReconciliation = $this->monitorService->getReconciliationSummary($locationIds);

        // 7-day Revenue & Entries trend via pure SQL GROUP BY (zero row hydration in PHP)
        $chartDays = collect(range(6, 0))->map(fn (int $daysAgo) => now()->subDays($daysAgo)->startOfDay());
        $weekStart = $chartDays->first();

        $dailyPayments = Payment::query()
            ->selectRaw('DATE(paid_at) as day_key, SUM(amount) as total_amount')
            ->whereIn('location_id', $safeIds)
            ->where('status', Payment::STATUS_COMPLETED)
            ->where('paid_at', '>=', $weekStart)
            ->groupByRaw('DATE(paid_at)')
            ->pluck('total_amount', 'day_key');

        $dailyEntries = ParkingSession::query()
            ->selectRaw('DATE(entry_time) as day_key, COUNT(*) as total_entries')
            ->whereIn('location_id', $safeIds)
            ->where('entry_time', '>=', $weekStart)
            ->groupByRaw('DATE(entry_time)')
            ->pluck('total_entries', 'day_key');

        $trendLabels = [];
        $trendRevenue = [];
        $trendEntries = [];
        foreach ($chartDays as $day) {
            $key = $day->format('Y-m-d');
            $trendLabels[] = $day->format('D d');
            $trendRevenue[] = round((float) ($dailyPayments[$key] ?? 0), 0);
            $trendEntries[] = (int) ($dailyEntries[$key] ?? 0);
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

    /**
     * Live polling feed for Dashboard automatic Arrival & Exit Checkout popups.
     *
     * Returns newly detected Entry/Exit ANPR camera events within the attendant's
     * accessible branches, including automatic exit session lookup & live billing calculation.
     */
    public function gateAlerts(Request $request): JsonResponse
    {
        $user = $request->user();
        $locationIds = $user->accessibleLocationIds()->all();
        $safeIds = $locationIds ?: [-1];

        $latestId = (int) AnprScan::query()
            ->whereIn('location_id', $safeIds)
            ->max('id');

        $sinceId = $request->integer('since_id', 0);
        if ($sinceId <= 0) {
            return response()->json([
                'latest_id' => $latestId,
                'alerts' => [],
            ]);
        }

        $scans = AnprScan::query()
            ->whereIn('location_id', $safeIds)
            ->where('id', '>', $sinceId)
            ->whereIn('gate_type', ['entry', 'exit'])
            ->whereNotNull('normalized_plate')
            ->where('normalized_plate', '!=', '')
            ->where('created_at', '>=', now()->subMinutes(10))
            ->with('location')
            ->orderBy('id')
            ->limit(5)
            ->get();

        $disk = config('smartpark.uploads.disk', 'public');
        $alerts = [];

        foreach ($scans as $scan) {
            $location = $scan->location;
            if (! $location) {
                continue;
            }

            $plateDisplay = $scan->raw_ocr_text ?: $scan->normalized_plate;
            $snapshotUrl = $scan->snapshot_path ? Storage::disk($disk)->url($scan->snapshot_path) : null;

            if ($scan->gate_type === 'exit') {
                $activeSession = ParkingSession::query()
                    ->where('location_id', $location->id)
                    ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
                    ->whereHas('vehicle', fn ($q) => $q->where('plate_number_normalized', $scan->normalized_plate))
                    ->with(['vehicle', 'category'])
                    ->first();
                $billing = $activeSession ? $this->workflowService->previewExit($activeSession) : null;

                $alerts[] = [
                    'scan_id' => $scan->id,
                    'gate_type' => 'exit',
                    'location_id' => $location->id,
                    'location_name' => $location->name,
                    'plate' => $plateDisplay,
                    'normalized_plate' => $scan->normalized_plate,
                    'confidence' => $scan->confidence,
                    'snapshot_url' => $snapshotUrl,
                    'recognized_at' => $scan->recognized_at?->format('H:i:s') ?? now()->format('H:i:s'),
                    'matched' => $activeSession !== null,
                    'session' => $activeSession ? [
                        'id' => $activeSession->id,
                        'ticket_number' => $activeSession->ticket_number,
                        'plate' => $activeSession->vehicle?->plate_number_raw ?? $plateDisplay,
                        'category_name' => $activeSession->category?->name ?? '-',
                        'entry_time' => $activeSession->entry_time?->format('d/m H:i') ?? '-',
                        'payment_status' => $activeSession->payment_status,
                    ] : null,
                    'billing' => $billing,
                ];
            } else {
                $existingActive = ParkingSession::query()
                    ->where('location_id', $location->id)
                    ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
                    ->whereHas('vehicle', fn ($q) => $q->where('plate_number_normalized', $scan->normalized_plate))
                    ->first();
                $rates = ParkingRate::query()
                    ->where('location_id', $location->id)
                    ->where('is_active', true)
                    ->with('category:id,name,is_active')
                    ->get()
                    ->filter(fn (ParkingRate $r) => $r->category && $r->category->is_active)
                    ->map(fn (ParkingRate $r) => [
                        'category_id' => $r->vehicle_category_id,
                        'category_name' => $r->category->name,
                        'hourly_rate' => (float) $r->hourly_rate,
                    ])
                    ->values()
                    ->all();

                $alerts[] = [
                    'scan_id' => $scan->id,
                    'gate_type' => 'entry',
                    'location_id' => $location->id,
                    'location_name' => $location->name,
                    'plate' => $plateDisplay,
                    'normalized_plate' => $scan->normalized_plate,
                    'confidence' => $scan->confidence,
                    'snapshot_url' => $snapshotUrl,
                    'recognized_at' => $scan->recognized_at?->format('H:i:s') ?? now()->format('H:i:s'),
                    'already_parked' => $existingActive !== null,
                    'active_ticket' => $existingActive?->ticket_number,
                    'rates' => $rates,
                ];
            }
        }

        return response()->json([
            'latest_id' => $latestId,
            'alerts' => $alerts,
        ]);
    }
}
