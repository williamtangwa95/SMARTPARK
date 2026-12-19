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
    padding: 1.05rem 1.2rem;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
  }
  .dash-kpi:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.07);
    border-color: #bae6fd;
  }
  .dash-kpi-icon {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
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
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.15;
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

    <div class="d-flex flex-wrap gap-2">
      @if(auth()->user()->can('register vehicle entry') || auth()->user()->can('process vehicle exit'))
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

<!-- Crisp 4-Card Executive KPI Strip -->
<div class="row g-3 mb-3">
  <!-- 1. Today's Revenue -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dash-kpi dash-kpi-emerald">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="dash-kpi-label">Today's Revenue</div>
          <div class="dash-kpi-value text-success mt-1">{{ number_format($todayRevenue, 0) }} <span class="fs-6 fw-semibold text-muted">TZS</span></div>
        </div>
        <span class="dash-kpi-icon text-success" style="background:#ecfdf5;"><i class="bi bi-cash-coin"></i></span>
      </div>
      <div class="small text-muted mt-3 pt-2 border-top d-flex justify-content-between align-items-center">
        <span>{{ $todayExits }} checkout{{ $todayExits === 1 ? '' : 's' }} today</span>
        @if($revDeltaPct !== null)
          <span class="badge rounded-pill {{ $revDeltaPct >= 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
            <i class="bi {{ $revDeltaPct >= 0 ? 'bi-arrow-up-short' : 'bi-arrow-down-short' }}"></i>{{ abs($revDeltaPct) }}% vs yest.
          </span>
        @else
          <span class="badge rounded-pill bg-light text-muted border">Live</span>
        @endif
      </div>
    </div>
  </div>

  <!-- 2. Monthly Revenue -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dash-kpi dash-kpi-sky">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="dash-kpi-label">Monthly Revenue</div>
          <div class="dash-kpi-value text-primary mt-1">{{ number_format($monthlyRevenue, 0) }} <span class="fs-6 fw-semibold text-muted">TZS</span></div>
        </div>
        <span class="dash-kpi-icon text-primary" style="background:#f0f9ff;"><i class="bi bi-graph-up-arrow"></i></span>
      </div>
      <div class="mt-3 pt-2 border-top">
        <div class="d-flex justify-content-between small text-muted mb-1">
          <span>Cash: <strong class="text-dark">{{ number_format($cashRevenue, 0) }}</strong></span>
          <span>MoMo: <strong class="text-primary">{{ number_format($mobileRevenue, 0) }}</strong></span>
        </div>
        <div class="progress" style="height: 5px;">
          <div class="progress-bar bg-success" style="width: {{ $cashPct }}%"></div>
          <div class="progress-bar bg-info" style="width: {{ $momoPct }}%"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- 3. Active Vehicles Parked & Live Camera Presence -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dash-kpi dash-kpi-cyan">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="dash-kpi-label">Active Vehicles Parked</div>
          <div class="dash-kpi-value mt-1">{{ $activeSessionsCount }} <span class="fs-6 fw-normal text-muted">/ {{ number_format($totalCapacity) }}</span></div>
        </div>
        <span class="dash-kpi-icon text-info" style="background:#ecfeff;"><i class="bi bi-car-front-fill"></i></span>
      </div>
      <div class="mt-2 pt-2 border-top">
        <div class="d-flex justify-content-between align-items-center small mb-1">
          <span class="text-muted">
            <i class="bi bi-camera-video me-1 text-primary"></i>Live on Parking:
            <strong id="dashCamActual" class="text-dark">{{ $camActual !== null ? $camActual : '—' }}</strong>
          </span>
          <span class="d-inline-flex align-items-center gap-1">
            @if($camStatus === 'matched')
              <span id="dashCamBadge" class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Matched</span>
            @elseif($camStatus === 'unregistered_detected')
              <span id="dashCamBadge" class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle">+{{ $camVariance }} Unreg.</span>
            @elseif($camStatus === 'fewer_detected')
              <span id="dashCamBadge" class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ $camVariance }}</span>
            @elseif($camStatus === 'unchecked')
              <span id="dashCamBadge" class="badge rounded-pill bg-secondary-subtle text-secondary">Not Scanned</span>
            @else
              @if($user->isSuperAdmin())
                <a href="{{ route('cameras.index') }}" class="badge rounded-pill bg-light text-primary border text-decoration-none">+ Add Camera</a>
              @else
                <span class="badge rounded-pill bg-light text-muted border">No Cameras</span>
              @endif
            @endif
            @if($camActiveCount > 0)
              <button type="button" id="btnDashScanCameras" class="btn btn-sm btn-link p-0 text-primary" title="Refresh live camera vehicle count">
                <i class="bi bi-arrow-clockwise"></i>
              </button>
            @endif
          </span>
        </div>
        <div class="d-flex justify-content-between small text-muted mb-1">
          <span>Occupancy</span>
          <span class="fw-semibold text-dark">{{ $overallOccupancyPct }}%</span>
        </div>
        <div class="progress" style="height: 5px;">
          <div class="progress-bar {{ $overallOccupancyPct >= 90 ? 'bg-danger' : 'bg-info' }}" style="width: {{ min(100, $overallOccupancyPct) }}%"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- 4. Today's Traffic & Branches -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dash-kpi dash-kpi-indigo">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="dash-kpi-label">Today's Gate Traffic</div>
          <div class="dash-kpi-value mt-1">{{ $todayEntries + $todayExits }} <span class="fs-6 fw-normal text-muted">moves</span></div>
        </div>
        <a href="{{ route('locations.index') }}" class="dash-kpi-icon text-decoration-none" style="background:#eef2ff;color:#4f46e5;" title="View branches">
          <i class="bi bi-arrow-left-right"></i>
        </a>
      </div>
      <div class="d-flex gap-2 mt-3 pt-2 border-top">
        <div class="dash-traffic-pill">
          <div class="fw-bold text-primary lh-1">{{ $todayEntries }}</div>
          <div class="text-muted" style="font-size:.68rem;">Entries</div>
        </div>
        <div class="dash-traffic-pill">
          <div class="fw-bold text-success lh-1">{{ $todayExits }}</div>
          <div class="text-muted" style="font-size:.68rem;">Exits</div>
        </div>
        <div class="dash-traffic-pill">
          <div class="fw-bold text-dark lh-1">{{ $locations->count() }}</div>
          <div class="text-muted" style="font-size:.68rem;">Branches</div>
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
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-building me-1 text-primary"></i>Live Occupancy by Branch</h6>
        <a href="{{ route('locations.index') }}" class="small text-decoration-none fw-semibold">All Branches &rarr;</a>
      </div>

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
      <div class="dash-branch-item mb-3">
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
    $('#dtDashActive').DataTable(window.spDataTableDefaults({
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
</script>
@endpush
