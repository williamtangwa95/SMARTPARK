@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php
  $totalCapacity = $locations->sum(fn($l) => $l->occupancy->sum('total_spaces'));
  $totalOccupied = $locations->sum(fn($l) => $l->occupancy->sum('occupied_spaces'));
  $overallOccupancyPct = $totalCapacity > 0 ? round(($totalOccupied / $totalCapacity) * 100, 1) : 0;
  $cashPct = $monthlyRevenue > 0 ? round(($cashRevenue / $monthlyRevenue) * 100) : 0;
  $momoPct = $monthlyRevenue > 0 ? (100 - $cashPct) : 0;
@endphp

<style>
  .dash-hero {
    background-color: #0284c7;
    color: #ffffff;
    border-radius: 12px;
    padding: 0.9rem 1.3rem;
    box-shadow: 0 4px 12px rgba(2, 132, 199, 0.14);
  }
  .dash-kpi {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 1.15rem 1.25rem;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
  }
  .dash-kpi:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(14, 165, 233, 0.09);
    border-color: #bae6fd;
  }
  .dash-kpi-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    flex-shrink: 0;
  }
  .dash-kpi-label {
    font-size: 0.76rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    font-weight: 700;
    color: #64748b;
  }
  .dash-kpi-value {
    font-size: 1.65rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.15;
  }
  .dash-branch-item {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 1rem;
    background: #f8fafc;
    transition: border-color .15s ease, background-color .15s ease;
  }
  .dash-branch-item:hover {
    border-color: #bae6fd;
    background: #f0f9ff;
  }
  .dash-mini-tabs .nav-link {
    font-size: 0.84rem;
    font-weight: 600;
    color: #475569;
    border-radius: 8px;
    padding: 0.38rem 0.8rem;
  }
  .dash-mini-tabs .nav-link.active {
    background: #0ea5e9;
    color: #ffffff;
  }
</style>

<!-- Compact Solid Header Banner -->
<div class="dash-hero mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <div class="d-flex align-items-center flex-wrap gap-2">
        <h5 class="fw-bold mb-0">Welcome back, {{ $user->name }}</h5>
        <span class="badge bg-white bg-opacity-25 text-white fw-semibold">{{ $user->getRoleNames()->first() }}</span>
        @if($anprHealth !== null)
          <span class="badge rounded-pill {{ $anprHealth['reachable'] ? 'bg-success' : 'bg-warning text-dark' }}">
            <i class="bi {{ $anprHealth['reachable'] ? 'bi-broadcast' : 'bi-exclamation-triangle-fill' }} me-1"></i>ANPR {{ $anprHealth['reachable'] ? 'Online' : 'Offline' }}
          </span>
        @endif
      </div>
      <div class="small text-white-50 mt-1">
        <i class="bi bi-calendar3 me-1"></i>{{ now()->format('D, M d, Y') }} &bull; {{ $user->business?->name ?? 'All Businesses' }}
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
      @if(auth()->user()->can('register vehicle entry') || auth()->user()->can('process vehicle exit'))
        <a href="{{ route('gate.scan') }}" class="btn btn-light btn-sm fw-semibold px-3">
          <i class="bi bi-upc-scan me-1 text-primary"></i>Open Gate Scanner
        </a>
      @endif
      @if(auth()->user()->can('view location reports') || auth()->user()->can('view consolidated reports'))
        <a href="{{ route('reports.index') }}" class="btn btn-outline-light btn-sm fw-semibold px-3">
          <i class="bi bi-file-earmark-bar-graph me-1"></i>View Reports
        </a>
      @endif
    </div>
  </div>
</div>

<!-- Equal-Height Executive KPI Grid -->
<div class="row g-3 mb-4">
  <div class="col-12 col-sm-6 col-xl-4">
    <div class="dash-kpi">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="dash-kpi-label">Today's Revenue</div>
          <div class="dash-kpi-value text-success mt-1">{{ number_format($todayRevenue, 0) }} <span class="fs-6 fw-semibold text-muted">TZS</span></div>
        </div>
        <span class="dash-kpi-icon text-success" style="background:#f0fdf4;"><i class="bi bi-cash-coin"></i></span>
      </div>
      <div class="small text-muted mt-3 pt-2 border-top d-flex justify-content-between">
        <span>Collected today</span>
        <span class="fw-semibold text-dark">{{ $todayExits }} checkout(s)</span>
      </div>
    </div>
  </div>

  <div class="col-12 col-sm-6 col-xl-4">
    <div class="dash-kpi">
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

  <div class="col-12 col-sm-6 col-xl-4">
    @php
      $camActual = $cameraReconciliation['camera_actual'] ?? null;
      $camVariance = $cameraReconciliation['variance'] ?? null;
      $camStatus = $cameraReconciliation['status'] ?? 'no_cameras';
      $camActiveCount = $cameraReconciliation['active_cameras'] ?? 0;
    @endphp
    <div class="dash-kpi">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="dash-kpi-label">Active Vehicles Parked</div>
          <div class="dash-kpi-value mt-1">{{ $activeSessions->count() }} <span class="fs-6 fw-normal text-muted">/ {{ number_format($totalCapacity) }} spaces</span></div>
        </div>
        <span class="dash-kpi-icon text-info" style="background:#ecfeff;"><i class="bi bi-car-front-fill"></i></span>
      </div>
      <div class="mt-2 pt-2 border-top">
        <div class="d-flex justify-content-between align-items-center small mb-1">
          <span class="text-muted">
            <i class="bi bi-camera-video me-1 text-primary"></i>Live on Parking:
            <strong id="dashCamActual" class="text-dark">
              {{ $camActual !== null ? $camActual : '—' }}
            </strong>
          </span>
          <span class="d-inline-flex align-items-center gap-1">
            @if($camStatus === 'matched')
              <span id="dashCamBadge" class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Matched</span>
            @elseif($camStatus === 'unregistered_detected')
              <span id="dashCamBadge" class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle">+{{ $camVariance }} Unregistered</span>
            @elseif($camStatus === 'fewer_detected')
              <span id="dashCamBadge" class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ $camVariance }} vs System</span>
            @elseif($camStatus === 'unchecked')
              <span id="dashCamBadge" class="badge rounded-pill bg-secondary-subtle text-secondary">Not Scanned</span>
            @else
              @if($user->isSuperAdmin() || $user->isBusinessOwner())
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
          <span>Overall Occupancy</span>
          <span class="fw-semibold text-dark">{{ $overallOccupancyPct }}%</span>
        </div>
        <div class="progress" style="height: 5px;">
          <div class="progress-bar {{ $overallOccupancyPct >= 90 ? 'bg-danger' : 'bg-info' }}" style="width: {{ min(100, $overallOccupancyPct) }}%"></div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4">
    <div class="dash-kpi">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="dash-kpi-label">Today's Entries</div>
          <div class="dash-kpi-value mt-1">{{ $todayEntries }}</div>
        </div>
        <span class="dash-kpi-icon text-primary" style="background:#f0f9ff;"><i class="bi bi-box-arrow-in-right"></i></span>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4">
    <div class="dash-kpi">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="dash-kpi-label">Today's Exits</div>
          <div class="dash-kpi-value mt-1">{{ $todayExits }}</div>
        </div>
        <span class="dash-kpi-icon" style="background:#eef2ff;color:#4f46e5;"><i class="bi bi-box-arrow-right"></i></span>
      </div>
    </div>
  </div>

  <div class="col-12 col-md-4">
    <div class="dash-kpi">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="dash-kpi-label">Active Branches</div>
          <div class="dash-kpi-value mt-1">{{ $locations->count() }}</div>
        </div>
        <a href="{{ route('locations.index') }}" class="dash-kpi-icon text-decoration-none text-warning" style="background:#fffbeb;" title="Manage locations">
          <i class="bi bi-geo-alt-fill"></i>
        </a>
      </div>
    </div>
  </div>
</div>

<!-- Live Operations Row -->
<div class="row g-4">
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
            <span class="badge rounded-pill ms-1 {{ $stBadge }}" style="font-size:.68rem;">{{ strtoupper($loc->operating_status) }}</span>
          </div>
          <span class="small fw-semibold text-primary">{{ $locOcc }} / {{ $locCap }}</span>
        </div>
        @if($locCam && ($locCam['active_cameras'] ?? 0) > 0)
          <div class="d-flex justify-content-between align-items-center bg-white border rounded-2 px-2 py-1 mb-2" style="font-size:.76rem;">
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
              @if($user->isSuperAdmin() || $user->isBusinessOwner())
                <a href="{{ route('cameras.index', ['location_id' => $loc->id]) }}" class="text-primary text-decoration-none fw-semibold">Scan &rarr;</a>
              @else
                <span class="badge bg-secondary-subtle text-secondary">Not Scanned</span>
              @endif
            @endif
          </div>
        @endif
        @forelse($loc->occupancy as $occ)
          <div class="mb-2">
            <div class="d-flex justify-content-between" style="font-size:.78rem;">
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
              <i class="bi bi-car-front me-1"></i>Active Sessions <span class="badge bg-light text-dark ms-1">{{ $activeSessions->count() }}</span>
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="pill" data-bs-target="#dash-recent" type="button">
              <i class="bi bi-check2-circle me-1"></i>Recent Checkouts <span class="badge bg-light text-dark ms-1">{{ $recentCompleted->count() }}</span>
            </button>
          </li>
        </ul>
      </div>

      <div class="tab-content">
        <!-- Active Sessions Tab -->
        <div class="tab-pane fade show active" id="dash-active">
          <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Ticket</th>
                  <th>Plate</th>
                  <th>Branch &amp; Category</th>
                  <th>Entry Time</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
              @forelse($activeSessions->take(15) as $s)
                <tr>
                  <td class="small font-monospace text-nowrap">{{ $s->ticket_number }}</td>
                  <td class="text-nowrap">
                    <div class="d-inline-flex align-items-center gap-1">
                      <span class="plate-badge">{{ $s->vehicle?->plate_number_raw }}</span>
                      @if($s->vehicle?->plate_number_raw)
                        <button type="button" class="btn-copy-plate" data-plate="{{ $s->vehicle->plate_number_raw }}" title="Copy plate number" aria-label="Copy plate {{ $s->vehicle->plate_number_raw }}">
                          <i class="bi bi-clipboard"></i>
                        </button>
                      @endif
                    </div>
                  </td>
                  <td class="small">
                    <div class="fw-semibold">{{ $s->location?->name }}</div>
                    <div class="text-muted">{{ $s->category?->name }}</div>
                  </td>
                  <td class="small text-nowrap">{{ $s->entry_time?->format('H:i d/m') }}</td>
                  <td>
                    <span class="badge rounded-pill {{ $s->payment_status === 'paid' ? 'bg-success-subtle text-success' : 'bg-info-subtle text-dark' }}">
                      {{ strtoupper(str_replace('_', ' ', $s->session_status)) }}
                    </span>
                  </td>
                </tr>
              @empty
                <tr>
                  <td colspan="5" class="text-center text-muted py-5">
                    <i class="bi bi-p-circle fs-2 text-primary opacity-50 d-block mb-2"></i>
                    <div class="fw-semibold">No active vehicles parked right now</div>
                    <div class="small mt-1">Vehicles registered through <strong>Scan</strong> will appear here live.</div>
                  </td>
                </tr>
              @endforelse
              </tbody>
            </table>
          </div>
        </div>

        <!-- Recent Completed Exits Tab -->
        <div class="tab-pane fade" id="dash-recent">
          <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Plate</th>
                  <th>Branch</th>
                  <th>Exit Time</th>
                  <th class="text-center">Hours</th>
                  <th class="text-end">Amount (TZS)</th>
                </tr>
              </thead>
              <tbody>
              @forelse($recentCompleted as $c)
                <tr>
                  <td class="text-nowrap">
                    <div class="d-inline-flex align-items-center gap-1">
                      <span class="plate-badge">{{ $c->vehicle?->plate_number_raw }}</span>
                      @if($c->vehicle?->plate_number_raw)
                        <button type="button" class="btn-copy-plate" data-plate="{{ $c->vehicle->plate_number_raw }}" title="Copy plate number" aria-label="Copy plate {{ $c->vehicle->plate_number_raw }}">
                          <i class="bi bi-clipboard"></i>
                        </button>
                      @endif
                    </div>
                  </td>
                  <td class="small">
                    <div class="fw-semibold">{{ $c->location?->name }}</div>
                    <div class="text-muted">{{ $c->category?->name }}</div>
                  </td>
                  <td class="small text-nowrap">{{ $c->exit_time?->format('H:i d/m') }}</td>
                  <td class="text-center fw-semibold">{{ $c->billable_hours ?? 1 }}</td>
                  <td class="text-end fw-bold text-success text-nowrap">{{ number_format((float)$c->total_amount, 0) }}</td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center text-muted py-4 small">No completed checkouts yet.</td></tr>
              @endforelse
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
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
