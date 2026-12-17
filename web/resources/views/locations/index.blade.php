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
  .branch-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 1.25rem; height: 100%; display: flex; flex-direction: column; justify-content: space-between; transition: transform .15s ease, box-shadow .15s ease; }
  .branch-card:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(14,165,233,.09); border-color: #bae6fd; }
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

<!-- Search & Status Filter Bar -->
<div class="sp-card p-3 mb-4">
  <div class="row g-2 align-items-center">
    <div class="col-md-6">
      <div class="input-group input-group-sm">
        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
        <input type="text" id="locationSearch" class="form-control" placeholder="Search branches by name, code, or address...">
      </div>
    </div>
    <div class="col-md-6 d-flex justify-content-md-end gap-2">
      <select id="locationStatusFilter" class="form-select form-select-sm" style="max-width: 190px;">
        <option value="ALL">All Statuses</option>
        <option value="open">Open</option>
        <option value="closed">Closed</option>
        <option value="maintenance">Maintenance</option>
      </select>
    </div>
  </div>
</div>

<!-- Responsive Branch Cards Grid -->
<div class="row g-4" id="locationsGrid">
  @forelse($locations as $loc)
  @php
    $statusCls = match($loc->operating_status) {
      'open' => 'bg-success-subtle text-success border border-success-subtle',
      'closed' => 'bg-danger-subtle text-danger border border-danger-subtle',
      default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
    };
    $locTotal = $loc->occupancy->sum('total_spaces');
    $locOcc = $loc->occupancy->sum('occupied_spaces');
  @endphp
  <div class="col-md-6 col-xl-4 location-card-col"
       data-search="{{ strtolower($loc->name . ' ' . $loc->code . ' ' . $loc->address) }}"
       data-status="{{ $loc->operating_status }}">
    <div class="branch-card">
      <div>
        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
          <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <h5 class="fw-bold mb-0">{{ $loc->name }}</h5>
              @if($loc->code)<span class="badge bg-light text-dark border">{{ $loc->code }}</span>@endif
            </div>
            @if($isSuperAdmin && $loc->business)
              <div class="small text-primary fw-semibold">{{ $loc->business->name }}</div>
            @endif
          </div>
          <span class="badge rounded-pill px-2 py-1 {{ $statusCls }}">{{ strtoupper($loc->operating_status) }}</span>
        </div>

        <div class="small text-muted mb-3">
          @if($loc->address)<div><i class="bi bi-geo-alt me-1"></i>{{ $loc->address }}</div>@endif
          @if($loc->contact_phone)<div><i class="bi bi-telephone me-1"></i>{{ $loc->contact_phone }}</div>@endif
        </div>

        <div class="border-top pt-2 mb-3">
          <div class="d-flex justify-content-between small fw-semibold mb-2">
            <span class="text-muted">Live Occupancy</span>
            <span>{{ $locOcc }} / {{ $locTotal }} spaces</span>
          </div>
          @forelse($loc->occupancy as $occ)
            <div class="mb-2">
              <div class="d-flex justify-content-between" style="font-size:.78rem;">
                <span>{{ $occ['category_name'] }}</span>
                <span class="fw-semibold {{ $occ['is_full'] ? 'text-danger' : 'text-dark' }}">{{ $occ['occupied_spaces'] }}/{{ $occ['total_spaces'] }} ({{ $occ['occupancy_percent'] }}%)</span>
              </div>
              <div class="progress mt-1" style="height: 6px;">
                <div class="progress-bar {{ $occ['is_full'] ? 'bg-danger' : 'bg-info' }}" style="width: {{ min(100, $occ['occupancy_percent']) }}%"></div>
              </div>
            </div>
          @empty
            <div class="small text-muted fst-italic">No capacity configured yet.</div>
          @endforelse
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center pt-2 border-top flex-wrap gap-2">
        <span class="small text-muted"><i class="bi bi-people me-1"></i>{{ $loc->users->count() }} staff</span>
        <div class="d-flex gap-1">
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
            <button type="button" class="btn btn-outline-danger btn-sm btn-delete-location"
                    data-url="{{ route('locations.destroy', $loc) }}"
                    data-name="{{ $loc->name }}"
                    title="Delete location">
              <i class="bi bi-trash"></i>
            </button>
          @endcan
          <a href="{{ route('locations.show', $loc) }}" class="btn btn-outline-secondary btn-sm">Details <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
      </div>
    </div>
  </div>
  @empty
  <div class="col-12">
    <div class="sp-card p-5 text-center text-muted">
      <i class="bi bi-geo-alt fs-1 text-primary d-block mb-2"></i>
      No parking locations available yet.
    </div>
  </div>
  @endforelse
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
  function filterLocations() {
    const q = ($('#locationSearch').val() || '').trim().toLowerCase();
    const st = $('#locationStatusFilter').val();
    $('.location-card-col').each(function(){
      const matchText = $(this).data('search').includes(q);
      const matchSt = st === 'ALL' || $(this).data('status') === st;
      $(this).toggle(matchText && matchSt);
    });
  }
  $('#locationSearch').on('input', filterLocations);
  $('#locationStatusFilter').on('change', filterLocations);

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
        $btn.closest('.location-card-col').fadeOut(200, function(){ $(this).remove(); });
      },
      error: function(xhr){
        alert((xhr.responseJSON && xhr.responseJSON.message) || 'Could not delete location.');
      }
    });
  });
})(jQuery);
</script>
@endpush
