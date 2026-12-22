@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php
  $totalCapacity = $locations->sum(fn($l) => $l->occupancy->sum('total_spaces'));
  $totalOccupied = $locations->sum(fn($l) => $l->occupancy->sum('occupied_spaces'));
  $overallOccupancyPct = $totalCapacity > 0 ? round(($totalOccupied / $totalCapacity) * 100, 1) : 0;
  $cashPct = $monthlyRevenue > 0 ? round(($cashRevenue / $monthlyRevenue) * 100) : 0;
  $momoPct = $monthlyRevenue > 0 ? (100 - $cashPct) : 0;

  $revDeltaPct = null;
  if ($yesterdayRevenue > 0) {
    $revDeltaPct = round((($todayRevenue - $yesterdayRevenue) / $yesterdayRevenue) * 100);
  } elseif ($todayRevenue > 0) {
    $revDeltaPct = 100;
  }

  $camActual = $cameraReconciliation['camera_actual'] ?? null;
  $camVariance = $cameraReconciliation['variance'] ?? null;
  $camStatus = $cameraReconciliation['status'] ?? 'no_cameras';
  $camActiveCount = $cameraReconciliation['active_cameras'] ?? 0;
@endphp

<style>
  .dash-hero {
    background-color: #ffffff;
    color: #0f172a;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 0.75rem 1.25rem;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
  }
  .dash-kpi {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
  }
  .dash-kpi:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.07);
    border-color: #bae6fd;
  }
  .dash-kpi-body {
    padding: 1.05rem 1.2rem 0.9rem;
  }
  .dash-kpi-footer {
    background: #f8fafc;
    border-top: 1px solid #f1f5f9;
    padding: 0.6rem 1.2rem;
    font-size: 0.78rem;
    color: #64748b;
    min-height: 44px;
    display: flex;
    flex-direction: column;
    justify-content: center;
  }
  .dash-kpi-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
  }
  .dash-kpi-label {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    font-weight: 700;
    color: #64748b;
  }
  .dash-kpi-value {
    font-size: 1.6rem;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.02em;
    font-variant-numeric: tabular-nums;
    line-height: 1.15;
  }
  .dash-kpi-unit {
    font-size: 0.8rem;
    font-weight: 600;
    color: #94a3b8;
    margin-left: 2px;
  }
  .dash-traffic-inline {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
  }
  .dash-traffic-inline .t-item {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-weight: 600;
    color: #475569;
  }
  .dash-chart-box {
    position: relative;
    height: 235px;
    width: 100%;
  }
  .dash-branch-item {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 0.9rem 1rem;
    background: #f8fafc;
    transition: border-color .15s ease, background-color .15s ease;
  }
  .dash-branch-item:hover {
    border-color: #7dd3fc;
    background: #f0f9ff;
  }
  .dash-mini-tabs .nav-link {
    font-size: 0.84rem;
    font-weight: 600;
    color: #475569;
    border-radius: 8px;
    padding: 0.38rem 0.85rem;
  }
  .dash-mini-tabs .nav-link.active {
    background: #0284c7;
    color: #ffffff;
  }
  .dash-traffic-pill {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    padding: 0.35rem 0.55rem;
    text-align: center;
    flex: 1;
  }
</style>

<!-- Clean Single-Line Executive Header -->
<div class="dash-hero mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex align-items-center flex-wrap gap-2">
      <h5 class="fw-bold mb-0 text-dark">Welcome back, {{ $user->name }}</h5>
      <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle fw-semibold">{{ $user->getRoleNames()->first() }}</span>
      @if($anprHealth !== null)
        <span class="badge rounded-pill {{ $anprHealth['reachable'] ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' }}">
          <i class="bi {{ $anprHealth['reachable'] ? 'bi-broadcast' : 'bi-exclamation-triangle-fill' }} me-1"></i>ANPR {{ $anprHealth['reachable'] ? 'Online' : 'Offline' }}
        </span>
      @endif
      <span class="small text-muted d-none d-md-inline-flex align-items-center gap-1 ms-1">
        <i class="bi bi-calendar3 text-primary"></i>{{ now()->format('D, M d, Y') }}
      </span>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
      @if(auth()->user()->can('register vehicle entry') || auth()->user()->can('process vehicle exit'))
        <button type="button" id="btnLiveGateAlerts" class="btn btn-outline-success btn-sm fw-semibold px-3" title="Toggle automatic arrival & exit payment popups">
          <i class="bi bi-bell-fill me-1"></i><span>Live Alerts: ON</span>
        </button>
        <a href="{{ route('gate.scan') }}" class="btn btn-sky btn-sm fw-semibold px-3">
          <i class="bi bi-upc-scan me-1"></i>Gate Scanner
        </a>
      @endif
      @if(auth()->user()->can('view location reports') || auth()->user()->can('view consolidated reports'))
        <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary btn-sm fw-semibold px-3">
          <i class="bi bi-file-earmark-bar-graph me-1"></i>Reports
        </a>
      @endif
    </div>
  </div>
</div>

<!-- Refined 4-Card Executive KPI Strip -->
<div class="row g-3 mb-3">
  <!-- 1. Today's Revenue -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dash-kpi">
      <div class="dash-kpi-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <span class="dash-kpi-label">Today's Revenue</span>
          <span class="dash-kpi-icon text-success" style="background:#ecfdf5;border:1px solid #d1fae5;"><i class="bi bi-cash-coin"></i></span>
        </div>
        <div class="d-flex align-items-baseline justify-content-between flex-wrap gap-1">
          <div class="dash-kpi-value">{{ number_format($todayRevenue, 0) }}<span class="dash-kpi-unit">TZS</span></div>
          @if($revDeltaPct !== null)
            <span class="badge rounded-pill {{ $revDeltaPct >= 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}" style="font-size:.7rem;">
              <i class="bi {{ $revDeltaPct >= 0 ? 'bi-arrow-up-short' : 'bi-arrow-down-short' }}"></i>{{ abs($revDeltaPct) }}%
            </span>
          @endif
        </div>
      </div>
      <div class="dash-kpi-footer">
        <div class="d-flex justify-content-between align-items-center">
          <span><i class="bi bi-receipt me-1 text-success"></i>{{ $todayExits }} checkout{{ $todayExits === 1 ? '' : 's' }} today</span>
          <span class="text-muted">vs yesterday</span>
        </div>
      </div>
    </div>
  </div>

  <!-- 2. Monthly Revenue -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dash-kpi">
      <div class="dash-kpi-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <span class="dash-kpi-label">Monthly Revenue</span>
          <span class="dash-kpi-icon text-primary" style="background:#f0f9ff;border:1px solid #e0f2fe;"><i class="bi bi-graph-up-arrow"></i></span>
        </div>
        <div class="dash-kpi-value">{{ number_format($monthlyRevenue, 0) }}<span class="dash-kpi-unit">TZS</span></div>
      </div>
      <div class="dash-kpi-footer">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <span>Cash: <strong class="text-dark">{{ number_format($cashRevenue, 0) }}</strong></span>
          <span>MoMo: <strong class="text-primary">{{ number_format($mobileRevenue, 0) }}</strong></span>
        </div>
        <div class="progress" style="height: 4px; background:#e2e8f0;">
          <div class="progress-bar bg-success" style="width: {{ $cashPct }}%"></div>
          <div class="progress-bar bg-info" style="width: {{ $momoPct }}%"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- 3. Active Vehicles Parked & Live Camera Presence -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dash-kpi">
      <div class="dash-kpi-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <span class="dash-kpi-label">Active Vehicles</span>
          <span class="dash-kpi-icon text-info" style="background:#ecfeff;border:1px solid #cffafe;"><i class="bi bi-car-front-fill"></i></span>
        </div>
        <div class="d-flex align-items-baseline justify-content-between gap-2">
          <div class="dash-kpi-value">{{ $activeSessionsCount }}<span class="dash-kpi-unit">/ {{ number_format($totalCapacity) }}</span></div>
          <span class="badge rounded-pill {{ $overallOccupancyPct >= 90 ? 'bg-danger-subtle text-danger' : 'bg-info-subtle text-dark' }}" style="font-size:.7rem;">
            {{ $overallOccupancyPct }}% full
          </span>
        </div>
      </div>
      <div class="dash-kpi-footer">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <span>
            <i class="bi bi-camera-video me-1 text-primary"></i>Live on Parking:
            <strong id="dashCamActual" class="text-dark">{{ $camActual !== null ? $camActual : '—' }}</strong>
          </span>
          <span class="d-inline-flex align-items-center gap-1">
            @if($camStatus === 'matched')
              <span id="dashCamBadge" class="badge rounded-pill bg-success-subtle text-success">Matched</span>
            @elseif($camStatus === 'unregistered_detected')
              <span id="dashCamBadge" class="badge rounded-pill bg-danger-subtle text-danger">+{{ $camVariance }} Unregistered</span>
            @elseif($camStatus === 'fewer_detected')
              <span id="dashCamBadge" class="badge rounded-pill bg-warning-subtle text-warning-emphasis">{{ $camVariance }}</span>
            @elseif($camStatus === 'unchecked')
              <span id="dashCamBadge" class="badge rounded-pill bg-secondary-subtle text-secondary">Unchecked</span>
            @else
              @if($user->isSuperAdmin())
                <a href="{{ route('cameras.index') }}" class="text-primary fw-semibold text-decoration-none">+ Add Camera</a>
              @else
                <span class="text-muted">No cameras</span>
              @endif
            @endif
            @if($camActiveCount > 0)
              <button type="button" id="btnDashScanCameras" class="btn btn-sm btn-link p-0 text-primary" title="Refresh live camera vehicle count">
                <i class="bi bi-arrow-clockwise"></i>
              </button>
            @endif
          </span>
        </div>
        <div class="progress" style="height: 4px; background:#e2e8f0;">
          <div class="progress-bar {{ $overallOccupancyPct >= 90 ? 'bg-danger' : 'bg-info' }}" style="width: {{ min(100, $overallOccupancyPct) }}%"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- 4. Today's Gate Traffic & Branches -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dash-kpi">
      <div class="dash-kpi-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <span class="dash-kpi-label">Today's Gate Traffic</span>
          <a href="{{ route('locations.index') }}" class="dash-kpi-icon text-decoration-none" style="background:#eef2ff;border:1px solid #e0e7ff;color:#4f46e5;" title="View branches">
            <i class="bi bi-arrow-left-right"></i>
          </a>
        </div>
        <div class="dash-kpi-value">{{ $todayEntries + $todayExits }}<span class="dash-kpi-unit">moves</span></div>
      </div>
      <div class="dash-kpi-footer">
        <div class="dash-traffic-inline">
          <span class="t-item"><i class="bi bi-box-arrow-in-right text-primary"></i>{{ $todayEntries }} In</span>
          <span class="t-item"><i class="bi bi-box-arrow-right text-success"></i>{{ $todayExits }} Out</span>
          <span class="t-item"><i class="bi bi-geo-alt text-secondary"></i>{{ $locations->count() }} {{ $locations->count() === 1 ? 'Branch' : 'Branches' }}</span>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Visual Analytics Row (Interactive Chart.js Graphs) -->
<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="sp-card p-3 p-md-4 h-100">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
          <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart-line-fill text-primary me-1"></i>7-Day Revenue &amp; Vehicle Traffic</h6>
          <div class="small text-muted">Daily revenue collected (TZS) vs. vehicle entries</div>
        </div>
        <span class="badge bg-light text-muted border">Last 7 Days</span>
      </div>
      <div class="dash-chart-box">
        <canvas id="dashTrendChart"></canvas>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="sp-card p-3 p-md-4 h-100 d-flex flex-column justify-content-between">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <div>
          <h6 class="fw-bold mb-0"><i class="bi bi-pie-chart-fill text-primary me-1"></i>Revenue by Category</h6>
          <div class="small text-muted">This month's share</div>
        </div>
        <span class="badge bg-primary-subtle text-primary">{{ now()->format('M Y') }}</span>
      </div>
      @if(count($catLabels) > 0 && array_sum($catRevenues) > 0)
        <div class="dash-chart-box" style="height: 215px;">
          <canvas id="dashCategoryChart"></canvas>
        </div>
      @else
        <div class="text-center text-muted py-5 small">
          <i class="bi bi-pie-chart fs-2 text-primary opacity-50 d-block mb-2"></i>
          Paid checkouts this month will visualize here by vehicle category.
        </div>
      @endif
    </div>
  </div>
</div>

<!-- Live Operations Row -->
<div class="row g-3">
  <!-- Left: Live Occupancy by Branch -->
  <div class="col-lg-5">
    <div class="sp-card p-3 p-md-4 h-100">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-building me-1 text-primary"></i>Live Occupancy by Branch <span class="badge bg-light text-dark border ms-1">{{ $locations->count() }}</span></h6>
        <a href="{{ route('locations.index') }}" class="small text-decoration-none fw-semibold">All Branches &rarr;</a>
      </div>
      @if($locations->count() > 4)
        <div class="input-group input-group-sm mb-3">
          <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
          <input type="text" id="dashBranchFilter" class="form-control" placeholder="Filter {{ $locations->count() }} branches...">
        </div>
      @endif

      <div id="dashBranchList" style="max-height: 430px; overflow-y: auto; padding-right: 2px;">
      @forelse($locations as $loc)
      @php
        $locOcc = $loc->occupancy->sum('occupied_spaces');
        $locCap = $loc->occupancy->sum('total_spaces');
        $locCam = $cameraReconciliation['by_location'][$loc->id] ?? null;
        $stBadge = match($loc->operating_status) {
          'open' => 'bg-success-subtle text-success border border-success-subtle',
          'closed' => 'bg-danger-subtle text-danger border border-danger-subtle',
          default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        };
      @endphp
      <div class="dash-branch-item mb-3" data-branch-name="{{ strtolower($loc->name . ' ' . ($loc->code ?? '')) }}">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <div>
            <a href="{{ route('locations.show', $loc) }}" class="fw-bold text-dark text-decoration-none">{{ $loc->name }}</a>
            <span class="badge rounded-pill ms-1 {{ $stBadge }}" style="font-size:.66rem;">{{ strtoupper($loc->operating_status) }}</span>
          </div>
          <span class="small fw-bold text-primary">{{ $locOcc }} / {{ $locCap }}</span>
        </div>
        @if($locCam && ($locCam['active_cameras'] ?? 0) > 0)
          <div class="d-flex justify-content-between align-items-center bg-white border rounded-2 px-2 py-1 mb-2" style="font-size:.75rem;">
            <span class="text-muted">
              <i class="bi bi-camera-video text-primary me-1"></i>Live on Parking ({{ $locCam['active_cameras'] }} cam{{ $locCam['active_cameras'] > 1 ? 's' : '' }}):
              <strong class="text-dark">{{ $locCam['camera_actual'] !== null ? $locCam['camera_actual'] : '—' }}</strong>
            </span>
            @if($locCam['status'] === 'matched')
              <span class="badge bg-success-subtle text-success">Matched</span>
            @elseif($locCam['status'] === 'unregistered_detected')
              <span class="badge bg-danger-subtle text-danger">+{{ $locCam['variance'] }} Unregistered</span>
            @elseif($locCam['status'] === 'fewer_detected')
              <span class="badge bg-warning-subtle text-warning-emphasis">{{ $locCam['variance'] }} vs System</span>
            @else
              @if($user->isSuperAdmin())
                <a href="{{ route('cameras.index', ['location_id' => $loc->id]) }}" class="text-primary text-decoration-none fw-semibold">Scan &rarr;</a>
              @else
                <span class="badge bg-secondary-subtle text-secondary">Not Scanned</span>
              @endif
            @endif
          </div>
        @endif
        @forelse($loc->occupancy as $occ)
          <div class="mb-2">
            <div class="d-flex justify-content-between" style="font-size:.77rem;">
              <span class="text-muted">{{ $occ['category_name'] }}</span>
              <span class="fw-semibold {{ $occ['is_full'] ? 'text-danger' : 'text-dark' }}">{{ $occ['occupied_spaces'] }} / {{ $occ['total_spaces'] }} ({{ $occ['occupancy_percent'] }}%)</span>
            </div>
            <div class="progress mt-1" style="height: 6px;">
              <div class="progress-bar {{ $occ['is_full'] ? 'bg-danger' : 'bg-info' }}" style="width: {{ min(100, $occ['occupancy_percent']) }}%"></div>
            </div>
          </div>
        @empty
          <div class="small text-muted fst-italic">No capacity configured.</div>
        @endforelse
      </div>
      @empty
        <div class="text-center text-muted py-4 small">No parking locations assigned yet.</div>
      @endforelse
      </div>
    </div>
  </div>

  <!-- Right: Active Sessions & Recent Completed Exits -->
  <div class="col-lg-7">
    <div class="sp-card p-3 p-md-4 h-100">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <ul class="nav nav-pills dash-mini-tabs gap-1" role="tablist">
          <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#dash-active" type="button">
              <i class="bi bi-car-front me-1"></i>Active Sessions <span class="badge bg-light text-dark ms-1">{{ $activeSessionsCount }}</span>
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="pill" data-bs-target="#dash-recent" type="button">
              <i class="bi bi-check2-circle me-1"></i>Recent Checkouts <span class="badge bg-light text-dark ms-1">{{ $completedSessionsCount }}</span>
            </button>
          </li>
        </ul>
      </div>

      <div class="tab-content">
        <!-- Active Sessions Tab (Server-Side DataTable) -->
        <div class="tab-pane fade show active" id="dash-active">
          <div class="table-responsive">
            <table id="dtDashActive" class="table table-hover table-sm align-middle mb-0 w-100">
              <thead class="table-light">
                <tr>
                  <th style="width:42px;">#</th>
                  <th>Ticket</th>
                  <th>Plate</th>
                  <th>Branch &amp; Category</th>
                  <th>Entry Time</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>

        <!-- Recent Completed Exits Tab (Server-Side DataTable) -->
        <div class="tab-pane fade" id="dash-recent">
          <div class="table-responsive">
            <table id="dtDashCompleted" class="table table-hover table-sm align-middle mb-0 w-100">
              <thead class="table-light">
                <tr>
                  <th style="width:42px;">#</th>
                  <th>Plate</th>
                  <th>Branch</th>
                  <th>Exit Time</th>
                  <th class="text-center">Hours</th>
                  <th class="text-end">Amount (TZS)</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
@if(auth()->user()->can('register vehicle entry') || auth()->user()->can('process vehicle exit'))
<!-- Automatic Vehicle Arrival Notification Modal -->
<div class="modal fade" id="gateArrivalModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header border-bottom bg-light">
        <div class="d-flex align-items-center gap-2">
          <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-2 py-1"><i class="bi bi-box-arrow-in-right me-1"></i>ARRIVAL</span>
          <h6 class="modal-title fw-bold mb-0">Vehicle Arrived at Entry Gate</h6>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="arrivalModalBody"></div>
      </div>
    </div>
  </div>
</div>

<!-- Automatic Vehicle Exit Checkout & Payment Modal -->
<div class="modal fade" id="gateExitModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header border-bottom bg-light">
        <div class="d-flex align-items-center gap-2">
          <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1"><i class="bi bi-box-arrow-right me-1"></i>EXIT BILL</span>
          <h6 class="modal-title fw-bold mb-0">Vehicle Ready for Checkout</h6>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="exitModalBody"></div>
      </div>
    </div>
  </div>
</div>
@endif
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
  $(function () {
    // 1. 7-Day Revenue & Traffic Combined Chart
    const trendCanvas = document.getElementById('dashTrendChart');
    if (trendCanvas && typeof Chart !== 'undefined') {
      new Chart(trendCanvas, {
        data: {
          labels: @json($trendLabels),
          datasets: [
            {
              type: 'bar',
              label: 'Revenue (TZS)',
              data: @json($trendRevenue),
              backgroundColor: 'rgba(2, 132, 199, 0.82)',
              hoverBackgroundColor: '#0284c7',
              borderRadius: 6,
              maxBarThickness: 34,
              yAxisID: 'yRev',
            },
            {
              type: 'line',
              label: 'Vehicle Entries',
              data: @json($trendEntries),
              borderColor: '#10b981',
              backgroundColor: 'rgba(16, 185, 129, 0.14)',
              borderWidth: 2.5,
              tension: 0.35,
              pointRadius: 3.5,
              pointBackgroundColor: '#10b981',
              fill: false,
              yAxisID: 'yCount',
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          plugins: {
            legend: { position: 'top', align: 'end', labels: { boxWidth: 10, usePointStyle: true, font: { size: 11 } } },
            tooltip: {
              callbacks: {
                label: (ctx) => ctx.dataset.yAxisID === 'yRev'
                  ? ` Revenue: ${Number(ctx.raw || 0).toLocaleString()} TZS`
                  : ` Entries: ${ctx.raw} vehicle(s)`
              }
            }
          },
          scales: {
            x: { grid: { display: false }, ticks: { font: { size: 11 }, color: '#64748b' } },
            yRev: {
              position: 'left',
              beginAtZero: true,
              grid: { color: '#f1f5f9' },
              ticks: { font: { size: 11 }, color: '#64748b', callback: (v) => Number(v).toLocaleString() }
            },
            yCount: {
              position: 'right',
              beginAtZero: true,
              grid: { drawOnChartArea: false },
              ticks: { precision: 0, font: { size: 11 }, color: '#10b981' }
            }
          }
        }
      });
    }

    // 2. Monthly Revenue by Category Doughnut Chart
    const catCanvas = document.getElementById('dashCategoryChart');
    if (catCanvas && typeof Chart !== 'undefined') {
      new Chart(catCanvas, {
        type: 'doughnut',
        data: {
          labels: @json($catLabels),
          datasets: [{
            data: @json($catRevenues),
            backgroundColor: ['#0284c7', '#10b981', '#f59e0b', '#6366f1', '#ec4899', '#14b8a6'],
            borderWidth: 2,
            borderColor: '#ffffff',
            hoverOffset: 5,
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          cutout: '64%',
          plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, padding: 12, font: { size: 11 } } },
            tooltip: {
              callbacks: {
                label: (ctx) => ` ${ctx.label}: ${Number(ctx.raw || 0).toLocaleString()} TZS`
              }
            }
          }
        }
      });
    }

    // 3. Server-Side Paginated Active & Completed DataTables
    const dtDashActive = $('#dtDashActive').DataTable(window.spDataTableDefaults({
      serverSide: true,
      pageLength: 5,
      lengthMenu: [[5, 10, 25, 50], [5, 10, 25, 50]],
      ajax: "{{ route('dt.dashboard.active') }}",
      order: [[4, 'desc']],
      columns: [
        window.spSnColumn(),
        { data: 'ticket_number', className: 'small font-monospace text-nowrap' },
        { data: 'plate', orderable: false, render: (d) => window.spPlateCell(d) },
        {
          data: 'location_name',
          orderable: false,
          className: 'small',
          render: (_, __, row) => `<div class="fw-semibold">${window.spEscapeHtml(row.location_name)}</div><div class="text-muted">${window.spEscapeHtml(row.category_name)}</div>`
        },
        { data: 'entry_time', className: 'small text-nowrap' },
        {
          data: 'session_status',
          render: (d, _, row) => {
            const cls = row.payment_status === 'paid' ? 'bg-success-subtle text-success' : 'bg-info-subtle text-dark';
            return `<span class="badge rounded-pill ${cls}">${window.spEscapeHtml(String(d || '').replace('_', ' ').toUpperCase())}</span>`;
          }
        }
      ],
    }));

    let dtCompleted = null;
    $('button[data-bs-target="#dash-recent"]').on('shown.bs.tab', function () {
      if (!dtCompleted) {
        dtCompleted = $('#dtDashCompleted').DataTable(window.spDataTableDefaults({
          serverSide: true,
          pageLength: 5,
          lengthMenu: [[5, 10, 25, 50], [5, 10, 25, 50]],
          ajax: "{{ route('dt.dashboard.completed') }}",
          order: [[3, 'desc']],
          columns: [
            window.spSnColumn(),
            { data: 'plate', orderable: false, render: (d) => window.spPlateCell(d) },
            {
              data: 'location_name',
              orderable: false,
              className: 'small',
              render: (_, __, row) => `<div class="fw-semibold">${window.spEscapeHtml(row.location_name)}</div><div class="text-muted">${window.spEscapeHtml(row.category_name)}</div>`
            },
            { data: 'exit_time', className: 'small text-nowrap' },
            { data: 'billable_hours', className: 'text-center fw-semibold' },
            {
              data: 'total_amount',
              className: 'text-end fw-bold text-success text-nowrap',
              render: (d) => Number(d || 0).toLocaleString()
            }
          ],
        }));
      } else {
        dtCompleted.columns.adjust();
      }
    });
  });

  $('#dashBranchFilter').on('input', function () {
    const q = ($(this).val() || '').trim().toLowerCase();
    $('#dashBranchList .dash-branch-item').each(function () {
      const name = String($(this).data('branch-name') || '');
      $(this).toggleClass('d-none', !!q && !name.includes(q));
    });
  });

  $('#btnDashScanCameras').on('click', function () {
    const $btn = $(this);
    const $icon = $btn.find('i');
    $btn.prop('disabled', true);
    $icon.addClass('spinner-border spinner-border-sm').removeClass('bi bi-arrow-clockwise');
    $.post("{{ route('cameras.scan-all') }}")
      .done(function (res) {
        if (res && res.reconciliation) {
          window.location.reload();
        }
      })
      .always(function () {
        $btn.prop('disabled', false);
        $icon.removeClass('spinner-border spinner-border-sm').addClass('bi bi-arrow-clockwise');
      });
  });

  // 4. Live Gate Arrival & Exit Payment Popup Engine
  @if(auth()->user()->can('register vehicle entry') || auth()->user()->can('process vehicle exit'))
  (function () {
    let alertsEnabled = localStorage.getItem('smartpark_live_alerts') !== 'off';
    let lastSeenScanId = 0;
    let alertQueue = [];
    let activeModalOpen = false;
    let currentExitAlert = null;

    const arrivalModalEl = document.getElementById('gateArrivalModal');
    const exitModalEl = document.getElementById('gateExitModal');
    const arrivalModal = arrivalModalEl ? new bootstrap.Modal(arrivalModalEl) : null;
    const exitModal = exitModalEl ? new bootstrap.Modal(exitModalEl) : null;

    function syncAlertsToggleBtn() {
      const $btn = $('#btnLiveGateAlerts');
      if (!$btn.length) return;
      if (alertsEnabled) {
        $btn.removeClass('btn-outline-secondary').addClass('btn-outline-success')
          .html('<i class="bi bi-bell-fill me-1"></i><span>Live Alerts: ON</span>');
      } else {
        $btn.removeClass('btn-outline-success').addClass('btn-outline-secondary')
          .html('<i class="bi bi-bell-slash me-1"></i><span>Live Alerts: OFF</span>');
      }
    }
    syncAlertsToggleBtn();

    $('#btnLiveGateAlerts').on('click', function () {
      alertsEnabled = !alertsEnabled;
      localStorage.setItem('smartpark_live_alerts', alertsEnabled ? 'on' : 'off');
      syncAlertsToggleBtn();
    });

    function showNextAlert() {
      if (activeModalOpen || !alertQueue.length) return;
      const ev = alertQueue.shift();
      activeModalOpen = true;
      if (ev.gate_type === 'exit') {
        renderExitPopup(ev);
        if (exitModal) exitModal.show();
      } else {
        renderArrivalPopup(ev);
        if (arrivalModal) arrivalModal.show();
      }
    }

    if (arrivalModalEl) {
      arrivalModalEl.addEventListener('hidden.bs.modal', () => {
        activeModalOpen = false;
        setTimeout(showNextAlert, 250);
      });
    }
    if (exitModalEl) {
      exitModalEl.addEventListener('hidden.bs.modal', () => {
        activeModalOpen = false;
        currentExitAlert = null;
        setTimeout(showNextAlert, 250);
      });
    }

    function renderArrivalPopup(ev) {
      const esc = window.spEscapeHtml;
      const snapHtml = ev.snapshot_url
        ? `<img src="${esc(ev.snapshot_url)}" class="img-fluid rounded-3 border mb-3 w-100" style="max-height:170px;object-fit:cover;">`
        : '';
      const confBadge = ev.confidence !== null && ev.confidence !== undefined
        ? `<span class="badge bg-info-subtle text-dark">${Number(ev.confidence).toFixed(1)}% OCR</span>`
        : '';

      if (ev.already_parked) {
        $('#arrivalModalBody').html(`
          ${snapHtml}
          <div class="alert alert-info small mb-3">
            <i class="bi bi-info-circle-fill me-1"></i>
            Vehicle <strong>${esc(ev.plate)}</strong> already has an active session (<strong>${esc(ev.active_ticket || '')}</strong>) at <strong>${esc(ev.location_name)}</strong>.
          </div>
          <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Dismiss</button>
            <a href="{{ route('gate.scan', ['mode' => 'entry']) }}" class="btn btn-sky btn-sm">Open Gate Scanner</a>
          </div>
        `);
        return;
      }

      const rateOpts = (ev.rates || []).map(r =>
        `<option value="${r.category_id}">${esc(r.category_name)} — ${Number(r.hourly_rate).toLocaleString()} TZS/hr</option>`
      ).join('');

      $('#arrivalModalBody').html(`
        ${snapHtml}
        <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
          <span><i class="bi bi-geo-alt text-primary me-1"></i><strong>${esc(ev.location_name)}</strong></span>
          <span>${esc(ev.recognized_at)} ${confBadge}</span>
        </div>
        <div id="arrivalPopupAlert"></div>
        <form id="dashQuickArrivalForm">
          <input type="hidden" name="location_id" value="${ev.location_id}">
          <input type="hidden" name="entry_anpr_scan_id" value="${ev.scan_id}">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Plate Number (Verify / Correct) *</label>
            <input type="text" name="plate_number" class="form-control fw-bold font-monospace text-uppercase" value="${esc(ev.plate)}" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Vehicle Category *</label>
            <select name="vehicle_category_id" class="form-select" required>
              ${rateOpts || '<option value="">No rates assigned to branch</option>'}
            </select>
          </div>
          <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Dismiss</button>
            <button type="submit" class="btn btn-sky btn-sm px-3" ${rateOpts ? '' : 'disabled'}>
              <i class="bi bi-check-circle me-1"></i>Confirm Check-In
            </button>
          </div>
        </form>
      `);
    }

    function renderExitPopup(ev) {
      currentExitAlert = ev;
      const esc = window.spEscapeHtml;
      const snapHtml = ev.snapshot_url
        ? `<img src="${esc(ev.snapshot_url)}" class="img-fluid rounded-3 border mb-3 w-100" style="max-height:160px;object-fit:cover;">`
        : '';

      if (!ev.matched || !ev.session || !ev.billing) {
        $('#exitModalBody').html(`
          ${snapHtml}
          <div class="alert alert-warning small mb-3">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            Exit camera detected <strong>${esc(ev.plate)}</strong> at <strong>${esc(ev.location_name)}</strong> (${esc(ev.recognized_at)}),
            but <strong>no active parking session</strong> was found.
          </div>
          <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Dismiss</button>
            <a href="{{ route('gate.scan', ['mode' => 'exit']) }}" class="btn btn-sky btn-sm">Resolve on Exit Gate</a>
          </div>
        `);
        return;
      }

      const s = ev.session;
      const b = ev.billing;
      const isPaid = s.payment_status === 'paid';

      $('#exitModalBody').html(`
        ${snapHtml}
        <div class="border rounded-3 p-3 bg-light mb-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="plate-badge">${esc(s.plate)}</span>
            <span id="popupExitPayBadge" class="badge rounded-pill ${isPaid ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis'}">
              ${isPaid ? 'PAID' : 'PAYMENT REQUIRED'}
            </span>
          </div>
          <div class="row small g-1 mb-2">
            <div class="col-6 text-muted">Branch: <strong class="text-dark">${esc(ev.location_name)}</strong></div>
            <div class="col-6 text-muted">Ticket: <strong class="text-dark font-monospace">${esc(s.ticket_number)}</strong></div>
            <div class="col-6 text-muted">Category: <strong class="text-dark">${esc(s.category_name)}</strong></div>
            <div class="col-6 text-muted">Entry: <strong class="text-dark">${esc(s.entry_time)}</strong></div>
            <div class="col-12 text-muted">Duration: <strong class="text-dark">${esc(b.duration_formatted)} &rarr; ${b.billable_hours} billable hr(s) @ ${Number(b.entry_hourly_rate).toLocaleString()} TZS</strong></div>
          </div>
          <div class="d-flex justify-content-between align-items-center rounded-2 px-3 py-2 bg-white border">
            <span class="small fw-bold text-uppercase text-muted">Bill Amount Due</span>
            <span class="fs-4 fw-bold text-primary">${Number(b.total_amount).toLocaleString()} <span class="fs-6">TZS</span></span>
          </div>
        </div>

        <div id="exitPopupAlert"></div>

        <div id="exitPopupPaymentControls" class="${isPaid ? 'd-none' : ''}">
          <div class="mb-2">
            <label class="form-label small fw-semibold mb-1"><i class="bi bi-cash-coin text-success me-1"></i>Option 1: Confirm Cash Payment</label>
            <div class="input-group input-group-sm">
              <input type="number" id="popupCashAmount" class="form-control fw-semibold" value="${b.total_amount}">
              <button type="button" id="btnPopupCashAndCheckout" class="btn btn-success fw-semibold px-3">
                <i class="bi bi-check2-all me-1"></i>Confirm Cash &amp; Issue Receipt
              </button>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold mb-1"><i class="bi bi-phone text-primary me-1"></i>Option 2: Mobile Money (Snippe)</label>
            <div class="input-group input-group-sm">
              <input type="text" id="popupMomoPhone" class="form-control" placeholder="+2557...">
              <button type="button" id="btnPopupSendSnippe" class="btn btn-outline-primary fw-semibold px-3">Send Snippe</button>
            </div>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
          <button type="button" id="btnPopupCompleteCheckout" class="btn btn-sky btn-sm px-3" ${isPaid ? '' : 'disabled'}>
            <i class="bi bi-printer me-1"></i>Complete Checkout &amp; Receipt
          </button>
        </div>
      `);
    }

    // Handle Quick Arrival Check-In inside Popup
    $(document).on('submit', '#dashQuickArrivalForm', function (e) {
      e.preventDefault();
      const $form = $(this);
      const $btn = $form.find('button[type="submit"]').prop('disabled', true);
      $.post('{{ route("gate.entry.store") }}', $form.serialize())
        .done(res => {
          if (arrivalModal) arrivalModal.hide();
          window.spSwalSuccess('', 'Vehicle Checked In', `Ticket <strong>${res.session.ticket_number}</strong> created for <strong>${res.session.vehicle.plate_number_raw}</strong>.`);
          $('#dtDashActive').DataTable().ajax.reload(null, false);
        })
        .fail(xhr => {
          const msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) || 'Check-in failed.';
          $('#arrivalPopupAlert').html(`<div class="alert alert-danger py-2 small">${window.spEscapeHtml(msg)}</div>`);
        })
        .always(() => $btn.prop('disabled', false));
    });

    // Handle 1-Click Cash Payment + Checkout + Receipt inside Exit Popup
    $(document).on('click', '#btnPopupCashAndCheckout', function () {
      if (!currentExitAlert || !currentExitAlert.session) return;
      const sid = currentExitAlert.session.id;
      const scanId = currentExitAlert.scan_id;
      const $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Processing...');

      $.post(`/gate/exit/${sid}/pay-cash`, { amount_tendered: $('#popupCashAmount').val() })
        .done(() => {
          $.post(`/gate/exit/${sid}/checkout`, { exit_anpr_scan_id: scanId })
            .done(res => {
              if (exitModal) exitModal.hide();
              const pdfBtn = res.receipt
                ? `<div class="mt-2"><a class="btn btn-sm btn-outline-primary" href="/receipts/${res.receipt.id}/pdf" target="_blank"><i class="bi bi-printer me-1"></i>Print / Download Receipt PDF</a></div>`
                : '';
              window.spSwalSuccess('', 'Payment Confirmed & Checked Out', `Cash payment confirmed and receipt issued!${pdfBtn}`);
              $('#dtDashActive').DataTable().ajax.reload(null, false);
            })
            .fail(xhr => {
              $('#exitPopupAlert').html(`<div class="alert alert-danger py-2 small">${window.spEscapeHtml(xhr.responseJSON?.message || 'Checkout failed.')}</div>`);
            });
        })
        .fail(xhr => {
          $('#exitPopupAlert').html(`<div class="alert alert-danger py-2 small">${window.spEscapeHtml(xhr.responseJSON?.message || 'Cash payment failed.')}</div>`);
        })
        .always(() => $btn.prop('disabled', false).html('<i class="bi bi-check2-all me-1"></i>Confirm Cash &amp; Issue Receipt'));
    });

    // Handle Snippe Mobile Money inside Exit Popup
    $(document).on('click', '#btnPopupSendSnippe', function () {
      if (!currentExitAlert || !currentExitAlert.session) return;
      const sid = currentExitAlert.session.id;
      const $btn = $(this).prop('disabled', true);
      $.post(`/gate/exit/${sid}/pay-snippe`, { phone_number: $('#popupMomoPhone').val() })
        .done(res => {
          $('#exitPopupAlert').html(`<div class="alert alert-info py-2 small">Snippe payment request sent (Ref: <strong>${window.spEscapeHtml(res.transaction.external_reference)}</strong>). Waiting for driver confirmation...</div>`);
        })
        .fail(xhr => {
          $('#exitPopupAlert').html(`<div class="alert alert-danger py-2 small">${window.spEscapeHtml(xhr.responseJSON?.message || 'Snippe payment error.')}</div>`);
        })
        .always(() => $btn.prop('disabled', false));
    });

    // Handle Checkout when already paid (e.g. via Snippe webhook)
    $(document).on('click', '#btnPopupCompleteCheckout', function () {
      if (!currentExitAlert || !currentExitAlert.session) return;
      const sid = currentExitAlert.session.id;
      const scanId = currentExitAlert.scan_id;
      $.post(`/gate/exit/${sid}/checkout`, { exit_anpr_scan_id: scanId })
        .done(res => {
          if (exitModal) exitModal.hide();
          const pdfBtn = res.receipt
            ? `<div class="mt-2"><a class="btn btn-sm btn-outline-primary" href="/receipts/${res.receipt.id}/pdf" target="_blank"><i class="bi bi-printer me-1"></i>Print / Download Receipt PDF</a></div>`
            : '';
          window.spSwalSuccess('', 'Checkout Completed', `Receipt generated!${pdfBtn}`);
          $('#dtDashActive').DataTable().ajax.reload(null, false);
        })
        .fail(xhr => {
          $('#exitPopupAlert').html(`<div class="alert alert-danger py-2 small">${window.spEscapeHtml(xhr.responseJSON?.message || 'Checkout blocked until payment is verified.')}</div>`);
        });
    });

    // Initialize cursor & poll every 3 seconds
    function pollGateAlerts() {
      $.getJSON("{{ route('dashboard.gate-alerts') }}", { since_id: lastSeenScanId })
        .done(res => {
          if (!res) return;
          if (lastSeenScanId === 0) {
            lastSeenScanId = Number(res.latest_id || 0);
            return;
          }
          if (res.latest_id && Number(res.latest_id) > lastSeenScanId) {
            lastSeenScanId = Number(res.latest_id);
          }
          if (alertsEnabled && Array.isArray(res.alerts) && res.alerts.length) {
            res.alerts.forEach(a => alertQueue.push(a));
            showNextAlert();
          }
        });
    }

    pollGateAlerts();
    setInterval(pollGateAlerts, 3000);
  })();
  @endif
</script>
@endpush
