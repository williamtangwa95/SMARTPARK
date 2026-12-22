<?php

namespace App\Services;

use App\Models\AnprScan;
use App\Models\AuditLog;
use App\Models\ParkingLocation;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportService
{
    public function buildSummary(User $user, array $filters = [], bool $includeLists = true): array
    {
        $allowedLocationIds = $user->accessibleLocationIds()->all();
        if (! empty($filters['location_id'])) {
            $requestedId = (int) $filters['location_id'];
            $allowedLocationIds = in_array($requestedId, $allowedLocationIds, true) ? [$requestedId] : [];
        }

        $from = ! empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : now()->startOfMonth();
        $to = ! empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : now()->endOfDay();

        $paymentsQuery = Payment::query()
            ->whereIn('location_id', $allowedLocationIds ?: [-1])
            ->where('status', Payment::STATUS_COMPLETED)
            ->whereBetween('paid_at', [$from, $to]);

        $sessionsQuery = ParkingSession::query()
            ->whereIn('location_id', $allowedLocationIds ?: [-1])
            ->whereBetween('entry_time', [$from, $to]);

        if (! empty($filters['status'])) {
            $sessionsQuery->where('session_status', (string) $filters['status']);
        }
        if (! empty($filters['vehicle_category_id'])) {
            $sessionsQuery->where('vehicle_category_id', (int) $filters['vehicle_category_id']);
        }

        $totalRevenue = (float) (clone $paymentsQuery)->sum('amount');
        $cashRevenue = (float) (clone $paymentsQuery)->where('method', Payment::METHOD_CASH)->sum('amount');
        $mobileMoneyRevenue = (float) (clone $paymentsQuery)->where('method', Payment::METHOD_MOBILE_MONEY)->sum('amount');

        $revenueByLocation = (clone $paymentsQuery)
            ->selectRaw('location_id, SUM(amount) as revenue, COUNT(*) as tx_count')
            ->groupBy('location_id')
            ->with('location')
            ->get();

        $revenueByCategory = ParkingSession::query()
            ->whereIn('parking_sessions.location_id', $allowedLocationIds ?: [-1])
            ->where('parking_sessions.payment_status', ParkingSession::PAYMENT_PAID)
            ->whereBetween('parking_sessions.entry_time', [$from, $to])
            ->selectRaw('vehicle_category_id, SUM(total_amount) as revenue, COUNT(*) as session_count')
            ->groupBy('vehicle_category_id')
            ->with('category')
            ->get();

        $entriesCount = (clone $sessionsQuery)->count();
        $exitsCount = (clone $sessionsQuery)->where('session_status', ParkingSession::STATUS_COMPLETED)->count();
        $activeCount = ParkingSession::query()
            ->whereIn('location_id', $allowedLocationIds ?: [-1])
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT])
            ->count();

        $scansQuery = AnprScan::query()
            ->whereIn('location_id', $allowedLocationIds ?: [-1])
            ->whereBetween('created_at', [$from, $to]);
        $totalScans = (clone $scansQuery)->count();
        $correctedScans = (clone $scansQuery)->where('verification_status', 'corrected')->count();
        $verifiedScans = (clone $scansQuery)->where('verification_status', 'verified')->count();

        $locations = ParkingLocation::query()
            ->whereIn('id', $allowedLocationIds ?: [-1])
            ->get();

        $auditBaseQuery = AuditLog::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('business_id', $user->business_id))
            ->when(! $user->isSuperAdmin() && ! $user->isBusinessOwner(), fn ($q) => $q->whereIn('location_id', $allowedLocationIds ?: [-1]));

        $auditLogsCount = (clone $auditBaseQuery)->count();

        $sessions = $includeLists
            ? (clone $sessionsQuery)
                ->with(['vehicle', 'category', 'location', 'registeredByUser'])
                ->latest('entry_time')
                ->limit(200)
                ->get()
            : collect();

        $auditLogs = $includeLists
            ? (clone $auditBaseQuery)
                ->with('user')
                ->latest('created_at')
                ->limit(100)
                ->get()
            : collect();

        return [
            'from' => $from,
            'to' => $to,
            'total_revenue' => $totalRevenue,
            'cash_revenue' => $cashRevenue,
            'mobile_money_revenue' => $mobileMoneyRevenue,
            'entries_count' => $entriesCount,
            'exits_count' => $exitsCount,
            'active_count' => $activeCount,
            'sessions_count' => $entriesCount,
            'audit_logs_count' => $auditLogsCount,
            'revenue_by_location' => $revenueByLocation,
            'revenue_by_category' => $revenueByCategory,
            'ocr_stats' => [
                'total_scans' => $totalScans,
                'verified_scans' => $verifiedScans,
                'corrected_scans' => $correctedScans,
            ],
            'locations' => $locations,
            'sessions' => $sessions,
            'audit_logs' => $auditLogs,
        ];
    }

    public function exportPdf(array $reportData)
    {
        return Pdf::loadView('reports.pdf', ['report' => $reportData])
            ->setPaper('a4', 'landscape');
    }

    public function exportExcelBytes(array $reportData): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('SmartPark Report');

        $headers = [
            'Ticket #', 'Location', 'Plate', 'Category', 'Entry Time', 'Exit Time',
            'Hourly Rate', 'Billable Hours', 'Total Amount', 'Payment Status', 'Session Status',
        ];
        $sheet->fromArray($headers, null, 'A1');

        $row = 2;
        foreach ($reportData['sessions'] as $s) {
            $sheet->fromArray([
                $s->ticket_number,
                $s->location?->name ?? '-',
                $s->vehicle?->plate_number_raw ?? '-',
                $s->category?->name ?? '-',
                $s->entry_time?->format('Y-m-d H:i') ?? '-',
                $s->exit_time?->format('Y-m-d H:i') ?? '-',
                (float) $s->entry_hourly_rate,
                $s->billable_hours ?? '',
                (float) $s->total_amount,
                $s->payment_status,
                $s->session_status,
            ], null, "A{$row}");
            $row++;
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');

        return (string) ob_get_clean();
    }
}
