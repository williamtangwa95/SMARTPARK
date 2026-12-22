@extends('layouts.app')
@section('title', 'Parking Locations')
@section('content')
@php
  $totalBranches = $locations->count();
  $openBranches = $locations->where('operating_status', 'open')->count();
  $totalSpaces = $locations->sum(fn($l) => $l->occupancy->sum('total_spaces'));
  $totalOccupied = $locations->sum(fn($l) => $l->occupancy->sum('occupied_spaces'));
@endphp

<style>
  .stat-pill { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 0.85rem 1.1rem; display: flex; align-items: center; gap: 0.85rem; }
  .stat-icon { width: 42px; height: 42px; border-radius: 10px; background: #f0f9ff; color: #0284c7; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0; }
</style>

<!-- Compact Solid Sky-Blue Header Banner -->
<div class="sp-page-hero">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <div class="d-flex align-items-center flex-wrap gap-2">
        <h5 class="fw-bold mb-0"><i class="bi bi-geo-alt-fill me-1"></i>Parking Locations &amp; Branches</h5>
        <span class="badge bg-white bg-opacity-25 text-white fw-semibold">{{ $totalBranches }} {{ $totalBranches === 1 ? 'Branch' : 'Branches' }}</span>
      </div>
      <div class="small text-white-50 mt-1">Monitor branch operating status, live occupancy, and assigned parking facilities</div>
    </div>
    @can('manage locations')
    <button type="button" class="btn btn-light text-primary btn-sm fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#addLocationModal">
      <i class="bi bi-plus-circle me-1"></i>Add Parking Location
    </button>
    @endcan
  </div>
</div>

<!-- Summary Strip -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-building-fill"></i></div>
      <div><div class="small text-muted">Total Branches</div><div class="fs-5 fw-bold lh-1">{{ $totalBranches }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon text-success" style="background:#f0fdf4;"><i class="bi bi-check-circle-fill"></i></div>
      <div><div class="small text-muted">Open Now</div><div class="fs-5 fw-bold lh-1 text-success">{{ $openBranches }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-grid-3x3-gap-fill"></i></div>
      <div><div class="small text-muted">Total Capacity</div><div class="fs-5 fw-bold lh-1">{{ number_format($totalSpaces) }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon text-warning" style="background:#fffbeb;"><i class="bi bi-car-front-fill"></i></div>
      <div><div class="small text-muted">Occupied Spaces</div><div class="fs-5 fw-bold lh-1">{{ number_format($totalOccupied) }}</div></div>
    </div>
  </div>
</div>

<!-- Locations DataTable Card -->
<div class="sp-card p-3 p-md-4">
  <div class="d-flex justify-content-end mb-2">
    <select id="locationStatusFilter" class="form-select form-select-sm" style="max-width: 190px;">
      <option value="">All Statuses</option>
      <option value="OPEN">Open</option>
      <option value="CLOSED">Closed</option>
      <option value="MAINTENANCE">Maintenance</option>
    </select>
  </div>

  <div class="table-responsive">
    <table id="dtLocations" class="table table-hover align-middle mb-0 w-100">
      <thead class="table-light">
        <tr>
          <th style="width: 42px;">#</th>
          <th>Branch</th>
          <th>Address &amp; Contact</th>
          <th style="min-width: 220px;">Live Occupancy</th>
          <th class="text-center">Staff</th>
          <th>Status</th>
          <th class="text-end" style="width: 175px;">Actions</th>
        </tr>
      </thead>
      <tbody>
        @foreach($locations as $loc)
        @php
          $statusCls = match($loc->operating_status) {
            'open' => 'bg-success-subtle text-success border border-success-subtle',
            'closed' => 'bg-danger-subtle text-danger border border-danger-subtle',
            default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
          };
          $locTotal = $loc->occupancy->sum('total_spaces');
          $locOcc = $loc->occupancy->sum('occupied_spaces');
          $locPct = $locTotal > 0 ? round(($locOcc / $locTotal) * 100) : 0;
        @endphp
        <tr>
          <td class="small text-muted">{{ $loop->iteration }}</td>
          <td>
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <a href="{{ route('locations.show', $loc) }}" class="fw-bold text-dark text-decoration-none">{{ $loc->name }}</a>
              @if($loc->code)<span class="badge bg-light text-dark border font-monospace">{{ $loc->code }}</span>@endif
            </div>
            @if($isSuperAdmin && $loc->business)
              <div class="small text-primary fw-semibold">{{ $loc->business->name }}</div>
            @endif
          </td>
          <td class="small text-muted">
            @if($loc->address)<div><i class="bi bi-geo-alt me-1 text-primary"></i>{{ $loc->address }}</div>@endif
            @if($loc->contact_phone)<div><i class="bi bi-telephone me-1"></i>{{ $loc->contact_phone }}</div>@endif
            @if(!$loc->address && !$loc->contact_phone)<span>—</span>@endif
          </td>
          <td>
            <div class="d-flex justify-content-between small fw-semibold mb-1">
              <span>{{ $locOcc }} / {{ $locTotal }} spaces</span>
              <span class="{{ $locPct >= 90 ? 'text-danger' : 'text-primary' }}">{{ $locPct }}%</span>
            </div>
            <div class="progress mb-1" style="height: 6px;">
              <div class="progress-bar {{ $locPct >= 90 ? 'bg-danger' : 'bg-info' }}" style="width: {{ min(100, $locPct) }}%"></div>
            </div>
            @if($loc->occupancy->isNotEmpty())
              <div class="d-flex flex-wrap gap-1 mt-1">
                @foreach($loc->occupancy as $occ)
                  <span class="badge bg-light text-dark border fw-normal" style="font-size:.7rem;">
                    {{ $occ['category_name'] }}: <strong>{{ $occ['occupied_spaces'] }}/{{ $occ['total_spaces'] }}</strong>
                  </span>
                @endforeach
              </div>
            @else
              <div class="text-muted fst-italic" style="font-size:.74rem;">No capacity configured</div>
            @endif
          </td>
          <td class="text-center text-nowrap small fw-semibold">
            <i class="bi bi-people text-muted me-1"></i>{{ $loc->users_count ?? $loc->users->count() }}
          </td>
          <td>
            <span class="badge rounded-pill px-2 py-1 {{ $statusCls }}">{{ strtoupper($loc->operating_status) }}</span>
          </td>
          <td class="text-end text-nowrap">
            @can('manage locations')
              <button type="button" class="btn btn-outline-primary btn-sm btn-edit-location"
                      data-url="{{ route('locations.update', $loc) }}"
                      data-name="{{ $loc->name }}"
                      data-code="{{ $loc->code }}"
                      data-address="{{ $loc->address }}"
                      data-phone="{{ $loc->contact_phone }}"
                      data-status="{{ $loc->operating_status }}"
                      data-description="{{ $loc->description }}"
                      title="Edit location">
                <i class="bi bi-pencil-square"></i>
              </button>
              <button type="button" class="btn btn-outline-danger btn-sm btn-delete-location ms-1"
                      data-url="{{ route('locations.destroy', $loc) }}"
                      data-name="{{ $loc->name }}"
                      title="Delete location">
                <i class="bi bi-trash"></i>
              </button>
            @endcan
            <a href="{{ route('locations.show', $loc) }}" class="btn btn-outline-secondary btn-sm ms-1">Details <i class="bi bi-arrow-right"></i></a>
          </td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>

@can('manage locations')
<!-- Add Parking Location Modal -->
<div class="modal fade" id="addLocationModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('locations.store') }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-geo-alt-fill me-1 text-primary"></i>Add Parking Location</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        @if($isSuperAdmin && $businesses->count() > 1)
        <div class="mb-3">
          <label class="form-label small fw-semibold">Business *</label>
          <select name="business_id" class="form-select" required>
            @foreach($businesses as $biz)<option value="{{ $biz->id }}">{{ $biz->name }}</option>@endforeach
          </select>
        </div>
        @endif
        <div class="row g-2 mb-3">
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Location / Branch Name *</label>
            <input name="name" class="form-control" placeholder="e.g., Mlimani City Parking" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Branch Code</label>
            <input name="code" class="form-control" placeholder="e.g., DSM-03">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Address</label>
          <input name="address" class="form-control" placeholder="Street, District, City">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Contact Phone</label>
            <input name="contact_phone" class="form-control" placeholder="+2557...">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Operating Status</label>
            <select name="operating_status" class="form-select">
              <option value="open">Open</option>
              <option value="closed">Closed</option>
              <option value="maintenance">Maintenance</option>
            </select>
          </div>
        </div>
        <div>
          <label class="form-label small fw-semibold">Description</label>
          <textarea name="description" class="form-control" rows="2" placeholder="Optional notes about entry gates or hours"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm">Create Location</button>
      </div>
    </form>
  </div>
</div>
<!-- Edit Parking Location Modal -->
<div class="modal fade" id="editLocationModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="editLocationForm" class="modal-content">
      @csrf
      @method('PATCH')
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1 text-primary"></i>Edit Parking Location</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Location / Branch Name *</label>
            <input name="name" id="editLocName" class="form-control" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Branch Code</label>
            <input name="code" id="editLocCode" class="form-control">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Address</label>
          <input name="address" id="editLocAddress" class="form-control">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Contact Phone</label>
            <input name="contact_phone" id="editLocPhone" class="form-control">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Operating Status</label>
            <select name="operating_status" id="editLocStatus" class="form-select">
              <option value="open">Open</option>
              <option value="closed">Closed</option>
              <option value="maintenance">Maintenance</option>
            </select>
          </div>
        </div>
        <div>
          <label class="form-label small fw-semibold">Description</label>
          <textarea name="description" id="editLocDescription" class="form-control" rows="2"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm">Update Location</button>
      </div>
    </form>
  </div>
</div>
@endcan
@endsection

@push('scripts')
<script>
(function($){
  const dtLocations = $('#dtLocations').DataTable(window.spDataTableDefaults({
    pageLength: 10,
    order: [[1, 'asc']],
    columnDefs: [
      { orderable: false, targets: [0, 3, 6] }
    ]
  }));

  dtLocations.on('order.dt search.dt draw.dt', function () {
    const start = dtLocations.page.info().start;
    dtLocations.column(0, { search: 'applied', order: 'applied', page: 'current' }).nodes().each(function (cell, i) {
      cell.innerHTML = start + i + 1;
    });
  }).draw();

  $('#locationStatusFilter').on('change', function () {
    const val = $(this).val();
    dtLocations.column(5).search(val ? '^' + val + '$' : '', true, false).draw();
  });

  const editLocEl = document.getElementById('editLocationModal');
  const editLocModal = editLocEl ? new bootstrap.Modal(editLocEl) : null;

  $(document).on('click', '.btn-edit-location', function(){
    $('#editLocationForm').attr('action', $(this).data('url'));
    $('#editLocName').val($(this).data('name') || '');
    $('#editLocCode').val($(this).data('code') || '');
    $('#editLocAddress').val($(this).data('address') || '');
    $('#editLocPhone').val($(this).data('phone') || '');
    $('#editLocStatus').val($(this).data('status') || 'open');
    $('#editLocDescription').val($(this).data('description') || '');
    if (editLocModal) editLocModal.show();
  });

  $(document).on('click', '.btn-delete-location', function(){
    const $btn = $(this);
    const name = $btn.data('name') || 'this location';
    if (!confirm('Are you sure you want to delete "' + name + '"?')) return;
    $.ajax({
      url: $btn.data('url'),
      type: 'DELETE',
      headers: { 'Accept': 'application/json' },
      success: function(){
        dtLocations.row($btn.closest('tr')).remove().draw(false);
        window.spSwalSuccess(`Parking location "${name}" deleted.`);
      },
      error: function(xhr){
        window.spSwalError((xhr.responseJSON && xhr.responseJSON.message) || 'Could not delete location.');
      }
    });
  });
})(jQuery);
</script>
@endpush
