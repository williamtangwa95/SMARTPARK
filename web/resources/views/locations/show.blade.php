@extends('layouts.app')
@section('title', $location->name)
@section('content')
@php
  $totalSpaces = $occupancy->sum('total_spaces');
  $occupiedSpaces = $occupancy->sum('occupied_spaces');
  $availableSpaces = $occupancy->sum('available_spaces');
  $overallPct = $totalSpaces > 0 ? round(($occupiedSpaces / $totalSpaces) * 100, 1) : 0;
  $statusCls = match($location->operating_status) {
    'open' => 'bg-success-subtle text-success border border-success-subtle',
    'closed' => 'bg-danger-subtle text-danger border border-danger-subtle',
    default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
  };
@endphp

<style>
  .stat-pill { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 0.9rem 1.1rem; display: flex; align-items: center; gap: 0.85rem; height: 100%; }
  .stat-icon { width: 42px; height: 42px; border-radius: 10px; background: #f0f9ff; color: #0284c7; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0; }
  .staff-avatar { width: 34px; height: 34px; border-radius: 50%; background: linear-gradient(135deg, #0ea5e9, #0284c7); color: #fff; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; font-size: .8rem; flex-shrink: 0; }
</style>

<!-- Breadcrumb & Header -->
<div class="mb-2">
  <a href="{{ route('locations.index') }}" class="text-decoration-none small fw-semibold text-primary">
    <i class="bi bi-arrow-left me-1"></i>Back to All Locations
  </a>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
  <div>
    <div class="d-flex align-items-center flex-wrap gap-2">
      <h4 class="fw-bold mb-0">{{ $location->name }}</h4>
      @if($location->code)<span class="badge bg-light text-dark border">{{ $location->code }}</span>@endif
      <span class="badge rounded-pill px-2 py-1 {{ $statusCls }}">{{ strtoupper($location->operating_status) }}</span>
    </div>
    <div class="small text-muted mt-1">
      @if($location->business)<span class="fw-semibold text-primary">{{ $location->business->name }}</span> &bull; @endif
      @if($location->address)<i class="bi bi-geo-alt me-1"></i>{{ $location->address }}@endif
      @if($location->contact_phone) &bull; <i class="bi bi-telephone me-1"></i>{{ $location->contact_phone }}@endif
    </div>
    @if($location->description)
      <div class="small text-muted mt-1">{{ $location->description }}</div>
    @endif
  </div>
  <div class="d-flex flex-wrap gap-2">
    @if(auth()->user()->can('register vehicle entry') || auth()->user()->can('process vehicle exit'))
      <a href="{{ route('gate.scan') }}" class="btn btn-sky btn-sm"><i class="bi bi-upc-scan me-1"></i>Gate Scanner</a>
    @endif
    @can('manage rates')
      <a href="{{ route('catalog.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-sliders me-1"></i>Rates &amp; Capacity</a>
    @endcan
    @if(auth()->user()->can('view location reports') || auth()->user()->can('view consolidated reports'))
      <a href="{{ route('reports.index', ['location_id' => $location->id]) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-bar-graph me-1"></i>Branch Report</a>
    @endif
  </div>
</div>

<!-- KPI Summary Strip -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-grid-3x3-gap-fill"></i></div>
      <div><div class="small text-muted">Total Capacity</div><div class="fs-5 fw-bold lh-1">{{ number_format($totalSpaces) }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon text-warning" style="background:#fffbeb;"><i class="bi bi-car-front-fill"></i></div>
      <div><div class="small text-muted">Occupied</div><div class="fs-5 fw-bold lh-1">{{ number_format($occupiedSpaces) }} <span class="small fw-normal text-muted">({{ $overallPct }}%)</span></div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon text-success" style="background:#f0fdf4;"><i class="bi bi-check-circle-fill"></i></div>
      <div><div class="small text-muted">Available</div><div class="fs-5 fw-bold lh-1 text-success">{{ number_format($availableSpaces) }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon" style="background:#eef2ff;color:#4f46e5;"><i class="bi bi-people-fill"></i></div>
      <div><div class="small text-muted">Assigned Staff</div><div class="fs-5 fw-bold lh-1">{{ $location->users->count() }}</div></div>
    </div>
  </div>
</div>

<div class="row g-4">
  <!-- Category Occupancy & Rates -->
  <div class="col-lg-7">
    <div class="sp-card p-3 p-md-4 mb-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart-fill me-1 text-primary"></i>Category Occupancy &amp; Hourly Rates</h6>
      </div>
      <div class="table-responsive">
        <table id="dtLocRates" class="table table-hover align-middle mb-0 w-100">
          <thead class="table-light">
            <tr>
              <th style="width:42px;">#</th>
              <th>Category</th>
              <th class="text-end">Rate / Hr</th>
              <th class="text-center">Occupied</th>
              <th class="text-center">Capacity</th>
              <th class="text-center">Available</th>
              <th style="min-width:140px;">Occupancy</th>
            </tr>
          </thead>
          <tbody>
            @forelse($occupancy as $o)
            @php $rate = $ratesByCategory->get($o['vehicle_category_id']); @endphp
            <tr>
              <td class="small text-muted">{{ $loop->iteration }}</td>
              <td class="fw-semibold">{{ $o['category_name'] }}</td>
              <td class="text-end small text-nowrap">{{ $rate ? number_format((float)$rate->hourly_rate, 0).' TZS' : '—' }}</td>
              <td class="text-center fw-semibold">{{ $o['occupied_spaces'] }}</td>
              <td class="text-center">{{ $o['total_spaces'] }}</td>
              <td class="text-center text-success fw-semibold">{{ $o['available_spaces'] }}</td>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <div class="progress flex-grow-1" style="height: 7px;">
                    <div class="progress-bar {{ $o['is_full'] ? 'bg-danger' : 'bg-info' }}" style="width: {{ min(100, $o['occupancy_percent']) }}%"></div>
                  </div>
                  <span class="small fw-semibold text-nowrap">{{ $o['occupancy_percent'] }}%</span>
                </div>
              </td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center text-muted py-4">No capacities configured for this branch yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <!-- Active Vehicles Currently Parked Here (Server-Side DataTable) -->
    <div class="sp-card p-3 p-md-4">
      <h6 class="fw-bold mb-3"><i class="bi bi-car-front me-1 text-primary"></i>Currently Parked Vehicles ({{ $activeSessionsCount }})</h6>
      <div class="table-responsive">
        <table id="dtLocActive" class="table table-hover table-sm align-middle mb-0 w-100">
          <thead class="table-light">
            <tr>
              <th style="width:42px;">#</th>
              <th>Ticket</th>
              <th>Plate</th>
              <th>Category</th>
              <th>Entry Time</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Assigned Staff Panel -->
  <div class="col-lg-5">
    <div class="sp-card p-3 p-md-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-people me-1 text-primary"></i>Assigned Branch Staff</h6>
        @if(auth()->user()->can('manage attendants') || auth()->user()->can('manage managers'))
          <a href="{{ route('staff.index') }}" class="btn btn-outline-primary btn-sm">Manage Staff</a>
        @endif
      </div>
      @forelse($location->users as $member)
      @php
        $role = $member->getRoleNames()->first() ?? 'Staff';
        $initials = collect(explode(' ', trim($member->name)))->filter()->map(fn($p) => strtoupper(substr($p, 0, 1)))->take(2)->implode('');
      @endphp
      <div class="d-flex align-items-center justify-content-between border rounded-3 p-2 mb-2 bg-light">
        <div class="d-flex align-items-center gap-2">
          <span class="staff-avatar">{{ $initials ?: 'S' }}</span>
          <div>
            <div class="fw-semibold small">{{ $member->name }}</div>
            <div class="text-muted" style="font-size:.75rem;">{{ $member->email }}</div>
          </div>
        </div>
        <span class="badge bg-white text-dark border">{{ $role }}</span>
      </div>
      @empty
      <div class="text-center text-muted small py-4">No staff members assigned to this branch yet.</div>
      @endforelse
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  $(function () {
    if ($('#dtLocRates tbody tr').length && !$('#dtLocRates tbody td[colspan]').length) {
      $('#dtLocRates').DataTable(window.spDataTableDefaults({ pageLength: 10 }));
    }
    $('#dtLocActive').DataTable(window.spDataTableDefaults({
      serverSide: true,
      ajax: "{{ route('dt.locations.active', $location) }}",
      order: [[4, 'desc']],
      columns: [
        window.spSnColumn(),
        { data: 'ticket_number', className: 'small font-monospace text-nowrap' },
        { data: 'plate', orderable: false, render: (d) => window.spPlateCell(d) },
        { data: 'category_name', orderable: false, className: 'small' },
        { data: 'entry_time', className: 'small text-nowrap' },
        {
          data: 'session_status',
          render: (d) => `<span class="badge bg-info-subtle text-dark">${window.spEscapeHtml(String(d || '').replace('_', ' ').toUpperCase())}</span>`
        }
      ],
    }));
  });
</script>
@endpush
