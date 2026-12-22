<?php

namespace App\Http\Controllers;

use App\Models\ParkingLocation;
use App\Models\VehicleCategory;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('view location reports') || $user->can('view consolidated reports'), 403);

        $filters = $request->only(['location_id', 'from', 'to', 'status', 'vehicle_category_id']);
        if (! empty($filters['location_id'])) {
            abort_unless($user->canAccessLocation((int) $filters['location_id']), 403);
        }

        $report = $this->reportService->buildSummary($user, $filters, includeLists: false);
        $accessibleLocations = ParkingLocation::query()
            ->whereIn('id', $user->accessibleLocationIds()->all() ?: [-1])
            ->orderBy('name')
            ->get();

        $businessIds = $user->isSuperAdmin()
            ? $accessibleLocations->pluck('business_id')->unique()->all()
            : [$user->business_id];
        $accessibleCategories = VehicleCategory::query()
            ->whereIn('business_id', $businessIds ?: [-1])
            ->orderBy('name')
            ->get();

        return view('reports.index', compact('report', 'filters', 'accessibleLocations', 'accessibleCategories'));
    }

    public function exportPdf(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('view location reports') || $user->can('view consolidated reports'), 403);

        $filters = $request->only(['location_id', 'from', 'to', 'status', 'vehicle_category_id']);
        if (! empty($filters['location_id'])) {
            abort_unless($user->canAccessLocation((int) $filters['location_id']), 403);
        }

        $report = $this->reportService->buildSummary($user, $filters, includeLists: true);

        return $this->reportService->exportPdf($report)->download('smartpark-report.pdf');
    }

    public function exportExcel(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('view location reports') || $user->can('view consolidated reports'), 403);

        $filters = $request->only(['location_id', 'from', 'to', 'status', 'vehicle_category_id']);
        if (! empty($filters['location_id'])) {
            abort_unless($user->canAccessLocation((int) $filters['location_id']), 403);
        }

        $report = $this->reportService->buildSummary($user, $filters, includeLists: true);
        $bytes = $this->reportService->exportExcelBytes($report);

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="smartpark-report.xlsx"',
        ]);
    }
}
