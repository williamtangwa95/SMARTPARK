<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CameraVehicleCount;
use App\Models\ParkingLocation;
use App\Models\ParkingSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DataTableController extends Controller
{
    private function paginationParams(Request $request): array
    {
        $draw = max(1, (int) $request->input('draw', 1));
        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 10);
        if ($length <= 0 || $length > 100) {
            $length = 10;
        }
        $search = trim((string) data_get($request->all(), 'search.value', ''));
        $orderColIdx = (int) data_get($request->all(), 'order.0.column', 0);
        $orderDir = strtolower((string) data_get($request->all(), 'order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        return [$draw, $start, $length, $search, $orderColIdx, $orderDir];
    }

    /**
     * Dashboard -> Active Sessions (server-side paginated).
     */
    public function dashboardActiveSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $safeIds = $user->accessibleLocationIds()->all() ?: [-1];
        [$draw, $start, $length, $search, $orderColIdx, $orderDir] = $this->paginationParams($request);

        $baseQuery = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT]);

        $recordsTotal = (clone $baseQuery)->count();

        if ($search !== '') {
            $like = "%{$search}%";
            $baseQuery->where(function ($q) use ($like) {
                $q->where('ticket_number', 'like', $like)
                    ->orWhere('session_status', 'like', $like)
                    ->orWhereHas('vehicle', fn ($vq) => $vq->where('plate_number_raw', 'like', $like)
                        ->orWhere('plate_number_normalized', 'like', $like))
                    ->orWhereHas('location', fn ($lq) => $lq->where('name', 'like', $like))
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like));
            });
        }

        $recordsFiltered = (clone $baseQuery)->count();

        $sortMap = [
            1 => 'ticket_number',
            4 => 'entry_time',
            5 => 'session_status',
        ];
        $sortCol = $sortMap[$orderColIdx] ?? 'entry_time';

        $rows = $baseQuery
            ->with(['vehicle', 'category', 'location'])
            ->orderBy($sortCol, $orderDir)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(fn (ParkingSession $s) => [
                'ticket_number' => $s->ticket_number,
                'plate' => $s->vehicle?->plate_number_raw ?? '-',
                'location_name' => $s->location?->name ?? '-',
                'category_name' => $s->category?->name ?? '-',
                'entry_time' => $s->entry_time?->format('H:i d/m') ?? '-',
                'session_status' => $s->session_status,
                'payment_status' => $s->payment_status,
            ]);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    /**
     * Dashboard -> Completed Checkouts (server-side paginated).
     */
    public function dashboardCompletedSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $safeIds = $user->accessibleLocationIds()->all() ?: [-1];
        [$draw, $start, $length, $search, $orderColIdx, $orderDir] = $this->paginationParams($request);

        $baseQuery = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->where('session_status', ParkingSession::STATUS_COMPLETED);

        $recordsTotal = (clone $baseQuery)->count();

        if ($search !== '') {
            $like = "%{$search}%";
            $baseQuery->where(function ($q) use ($like) {
                $q->where('ticket_number', 'like', $like)
                    ->orWhereHas('vehicle', fn ($vq) => $vq->where('plate_number_raw', 'like', $like)
                        ->orWhere('plate_number_normalized', 'like', $like))
                    ->orWhereHas('location', fn ($lq) => $lq->where('name', 'like', $like))
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like));
            });
        }

        $recordsFiltered = (clone $baseQuery)->count();

        $sortMap = [
            3 => 'exit_time',
            4 => 'billable_hours',
            5 => 'total_amount',
        ];
        $sortCol = $sortMap[$orderColIdx] ?? 'exit_time';

        $rows = $baseQuery
            ->with(['vehicle', 'category', 'location'])
            ->orderBy($sortCol, $orderDir)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(fn (ParkingSession $c) => [
                'plate' => $c->vehicle?->plate_number_raw ?? '-',
                'location_name' => $c->location?->name ?? '-',
                'category_name' => $c->category?->name ?? '-',
                'exit_time' => $c->exit_time?->format('H:i d/m') ?? '-',
                'billable_hours' => $c->billable_hours ?? 1,
                'total_amount' => (float) $c->total_amount,
            ]);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    /**
     * Reports -> Parking Sessions Log (server-side paginated).
     */
    public function reportSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('view location reports') || $user->can('view consolidated reports'), 403);

        $locationIds = $user->accessibleLocationIds()->all();
        $locationFilter = $request->integer('location_id');
        if ($locationFilter) {
            abort_unless($user->canAccessLocation($locationFilter), 403);
            $locationIds = [$locationFilter];
        }
        $safeIds = $locationIds ?: [-1];

        $from = $request->filled('from')
            ? Carbon::parse((string) $request->input('from'))->startOfDay()
            : now()->startOfMonth();
        $to = $request->filled('to')
            ? Carbon::parse((string) $request->input('to'))->endOfDay()
            : now()->endOfDay();

        [$draw, $start, $length, $search, $orderColIdx, $orderDir] = $this->paginationParams($request);

        $baseQuery = ParkingSession::query()
            ->whereIn('location_id', $safeIds)
            ->whereBetween('entry_time', [$from, $to]);

        $recordsTotal = (clone $baseQuery)->count();

        $statusFilter = trim((string) $request->input('status', ''));
        if ($statusFilter !== '') {
            $baseQuery->where('session_status', $statusFilter);
        }

        $categoryFilter = $request->integer('vehicle_category_id');
        if ($categoryFilter > 0) {
            $baseQuery->where('vehicle_category_id', $categoryFilter);
        }

        if ($search !== '') {
            $like = "%{$search}%";
            $baseQuery->where(function ($q) use ($like) {
                $q->where('ticket_number', 'like', $like)
                    ->orWhere('session_status', 'like', $like)
                    ->orWhereHas('vehicle', fn ($vq) => $vq->where('plate_number_raw', 'like', $like)
                        ->orWhere('plate_number_normalized', 'like', $like))
                    ->orWhereHas('location', fn ($lq) => $lq->where('name', 'like', $like))
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like));
            });
        }

        $recordsFiltered = (clone $baseQuery)->count();

        $sortMap = [
            1 => 'ticket_number',
            4 => 'entry_time',
            5 => 'exit_time',
            6 => 'billable_hours',
            7 => 'total_amount',
            8 => 'session_status',
        ];
        $sortCol = $sortMap[$orderColIdx] ?? 'entry_time';

        $rows = $baseQuery
            ->with(['vehicle', 'category', 'location'])
            ->orderBy($sortCol, $orderDir)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(fn (ParkingSession $s) => [
                'ticket_number' => $s->ticket_number,
                'plate' => $s->vehicle?->plate_number_raw ?? '-',
                'location_name' => $s->location?->name ?? '-',
                'category_name' => $s->category?->name ?? '-',
                'entry_hourly_rate' => (float) $s->entry_hourly_rate,
                'entry_time' => $s->entry_time?->format('Y-m-d H:i') ?? '-',
                'exit_time' => $s->exit_time?->format('Y-m-d H:i') ?? '—',
                'billable_hours' => $s->billable_hours,
                'total_amount' => (float) $s->total_amount,
                'session_status' => $s->session_status,
            ]);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    /**
     * Reports -> Audit Trail (server-side paginated).
     */
    public function reportAudits(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('view location reports') || $user->can('view consolidated reports'), 403);

        $locationIds = $user->accessibleLocationIds()->all();
        $locationFilter = $request->integer('location_id');
        if ($locationFilter) {
            abort_unless($user->canAccessLocation($locationFilter), 403);
            $locationIds = [$locationFilter];
        }
        $safeIds = $locationIds ?: [-1];

        $from = $request->filled('from')
            ? Carbon::parse((string) $request->input('from'))->startOfDay()
            : now()->startOfMonth();
        $to = $request->filled('to')
            ? Carbon::parse((string) $request->input('to'))->endOfDay()
            : now()->endOfDay();

        [$draw, $start, $length, $search, $orderColIdx, $orderDir] = $this->paginationParams($request);

        $baseQuery = AuditLog::query()
            ->where(function ($q) use ($safeIds, $user) {
                $q->whereIn('location_id', $safeIds);
                if ($user->isSuperAdmin() || $user->isBusinessOwner()) {
                    $q->orWhere('business_id', $user->business_id);
                }
            })
            ->whereBetween('created_at', [$from, $to]);

        $recordsTotal = (clone $baseQuery)->count();

        if ($search !== '') {
            $like = "%{$search}%";
            $baseQuery->where(function ($q) use ($like) {
                $q->where('action', 'like', $like)
                    ->orWhere('reason', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like));
            });
        }

        $recordsFiltered = (clone $baseQuery)->count();

        $sortMap = [
            1 => 'created_at',
            2 => 'action',
            4 => 'reason',
            5 => 'ip_address',
        ];
        $sortCol = $sortMap[$orderColIdx] ?? 'created_at';

        $rows = $baseQuery
            ->with('user')
            ->orderBy($sortCol, $orderDir)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(fn (AuditLog $a) => [
                'created_at' => $a->created_at?->format('Y-m-d H:i:s') ?? '-',
                'action' => $a->action,
                'user_name' => $a->user?->name ?? 'System / Webhook',
                'reason' => $a->reason ?: '—',
                'ip_address' => $a->ip_address ?: '—',
            ]);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    /**
     * Location Detail -> Active Vehicles Parked at Branch (server-side paginated).
     */
    public function locationActiveSessions(Request $request, ParkingLocation $location): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAccessLocation($location->id), 403);

        [$draw, $start, $length, $search, $orderColIdx, $orderDir] = $this->paginationParams($request);

        $baseQuery = ParkingSession::query()
            ->where('location_id', $location->id)
            ->whereIn('session_status', [ParkingSession::STATUS_ACTIVE, ParkingSession::STATUS_PENDING_PAYMENT]);

        $recordsTotal = (clone $baseQuery)->count();

        if ($search !== '') {
            $like = "%{$search}%";
            $baseQuery->where(function ($q) use ($like) {
                $q->where('ticket_number', 'like', $like)
                    ->orWhere('session_status', 'like', $like)
                    ->orWhereHas('vehicle', fn ($vq) => $vq->where('plate_number_raw', 'like', $like)
                        ->orWhere('plate_number_normalized', 'like', $like))
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', $like));
            });
        }

        $recordsFiltered = (clone $baseQuery)->count();

        $sortMap = [
            1 => 'ticket_number',
            4 => 'entry_time',
            5 => 'session_status',
        ];
        $sortCol = $sortMap[$orderColIdx] ?? 'entry_time';

        $rows = $baseQuery
            ->with(['vehicle', 'category'])
            ->orderBy($sortCol, $orderDir)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(fn (ParkingSession $s) => [
                'ticket_number' => $s->ticket_number,
                'plate' => $s->vehicle?->plate_number_raw ?? '-',
                'category_name' => $s->category?->name ?? '-',
                'entry_time' => $s->entry_time?->format('Y-m-d H:i') ?? '-',
                'session_status' => $s->session_status,
            ]);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    /**
     * Staff Management -> Staff List (server-side paginated).
     */
    public function staff(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('manage attendants') || $actor->can('manage managers'), 403);

        $isSuperAdmin = $actor->isSuperAdmin();
        $accessibleLocationIds = $actor->accessibleLocationIds()->all();
        [$draw, $start, $length, $search, $orderColIdx, $orderDir] = $this->paginationParams($request);

        $baseQuery = User::query()
            ->when(! $isSuperAdmin, fn ($q) => $q->where('business_id', $actor->business_id))
            ->when($isSuperAdmin, fn ($q) => $q->whereNotNull('business_id'))
            ->when($actor->isLocationManager(), fn ($q) => $q->whereHas(
                'assignedLocations',
                fn ($lq) => $lq->whereIn('parking_locations.id', $accessibleLocationIds ?: [-1])
            ));

        $recordsTotal = (clone $baseQuery)->count();

        $roleFilter = trim((string) $request->input('role', ''));
        if ($roleFilter !== '') {
            $baseQuery->whereHas('roles', fn ($rq) => $rq->where('name', $roleFilter));
        }

        if ($search !== '') {
            $like = "%{$search}%";
            $baseQuery->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhereHas('assignedLocations', fn ($lq) => $lq->where('name', 'like', $like));
            });
        }

        $recordsFiltered = (clone $baseQuery)->count();

        $sortMap = [
            1 => 'name',
            5 => 'is_active',
        ];
        $sortCol = $sortMap[$orderColIdx] ?? 'name';

        $rows = $baseQuery
            ->with(['roles', 'assignedLocations', 'business'])
            ->orderBy($sortCol, $orderDir)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(function (User $s) use ($actor, $isSuperAdmin) {
                $role = $s->getRoleNames()->first() ?? 'User';
                $isManagedRole = in_array($role, ['Location Manager', 'Parking Attendant'], true);
                $isOwnerRow = $role === 'Business Owner';
                $canEdit = $s->id !== $actor->id
                    && (($isSuperAdmin && ($isManagedRole || $isOwnerRow)) || ($actor->isBusinessOwner() && $isManagedRole));
                $canDelete = $s->id !== $actor->id
                    && ($isSuperAdmin || $actor->isBusinessOwner())
                    && $isManagedRole;
                $canResetPw = $s->id !== $actor->id
                    && (($isSuperAdmin && ($isManagedRole || $isOwnerRow)) || ($actor->isBusinessOwner() && $isManagedRole));

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'email' => $s->email,
                    'phone' => $s->phone ?? '',
                    'role' => $role,
                    'business_name' => $s->business?->name ?? 'All Businesses',
                    'is_active' => (bool) $s->is_active,
                    'created_at' => $s->created_at?->format('M d, Y') ?? '-',
                    'location_names' => $s->assignedLocations->pluck('name')->values()->all(),
                    'location_ids' => $s->assignedLocations->pluck('id')->values()->all(),
                    'can_edit' => $canEdit,
                    'can_delete' => $canDelete,
                    'can_reset_pw' => $canResetPw,
                    'update_url' => route('staff.update', $s),
                    'delete_url' => route('staff.destroy', $s),
                    'reset_url' => route('staff.reset-password', $s),
                ];
            });

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    /**
     * Cameras -> Recent Camera Scan Log (server-side paginated).
     */
    public function cameraLogs(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403);

        $locationIds = $user->accessibleLocationIds()->all();
        $locationFilter = $request->integer('location_id');
        if ($locationFilter && in_array($locationFilter, $locationIds, true)) {
            $locationIds = [$locationFilter];
        }
        $safeIds = $locationIds ?: [-1];

        [$draw, $start, $length, $search, $orderColIdx, $orderDir] = $this->paginationParams($request);

        $baseQuery = CameraVehicleCount::query()
            ->whereIn('location_id', $safeIds);

        $recordsTotal = (clone $baseQuery)->count();

        if ($search !== '') {
            $like = "%{$search}%";
            $baseQuery->where(function ($q) use ($like) {
                $q->whereHas('camera', fn ($cq) => $cq->where('name', 'like', $like)->orWhere('zone_name', 'like', $like))
                    ->orWhereHas('location', fn ($lq) => $lq->where('name', 'like', $like));
            });
        }

        $recordsFiltered = (clone $baseQuery)->count();

        $sortMap = [
            1 => 'captured_at',
            3 => 'detected_total',
            4 => 'location_camera_total',
            5 => 'variance',
        ];
        $sortCol = $sortMap[$orderColIdx] ?? 'captured_at';

        $rows = $baseQuery
            ->with(['camera', 'location'])
            ->orderBy($sortCol, $orderDir)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(fn (CameraVehicleCount $log) => [
                'captured_at' => $log->captured_at?->format('H:i d/m') ?? '-',
                'camera_name' => $log->camera?->name ?? '-',
                'location_name' => $log->location?->name ?? '-',
                'detected_total' => (int) $log->detected_total,
                'location_camera_total' => (int) $log->location_camera_total,
                'system_active_count' => (int) $log->system_active_count,
                'variance' => (int) $log->variance,
            ]);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }
}
