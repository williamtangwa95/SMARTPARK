@extends('layouts.app')
@section('title', 'Rates, Capacity & Catalog')
@section('content')
<style>
  .cat-tabs .nav-link {
    color: #475569;
    font-weight: 600;
    border-radius: 10px;
    padding: 0.6rem 1.1rem;
    border: 1px solid transparent;
    transition: all 0.15s ease;
  }
  .cat-tabs .nav-link:hover {
    background-color: #f0f9ff;
    color: #0284c7;
  }
  .cat-tabs .nav-link.active {
    background-color: #0ea5e9;
    color: #ffffff;
    box-shadow: 0 3px 10px rgba(14, 165, 233, 0.25);
  }
  .stat-pill {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 0.85rem 1.1rem;
    display: flex;
    align-items: center;
    gap: 0.85rem;
  }
  .stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: #f0f9ff;
    color: #0284c7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    flex-shrink: 0;
  }
  .brand-chip {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 0.5rem 0.75rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    transition: border-color 0.15s ease, background-color 0.15s ease;
  }
  .brand-chip:hover {
    border-color: #bae6fd;
    background: #f0f9ff;
  }
</style>

<!-- Compact Solid Sky-Blue Header Banner -->
<div class="sp-page-hero">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <div class="d-flex align-items-center flex-wrap gap-2">
        <h5 class="fw-bold mb-0"><i class="bi bi-sliders me-1"></i>Rates, Capacity &amp; Vehicle Catalog</h5>
        <span class="badge bg-white bg-opacity-25 text-white fw-semibold">{{ $isSuperAdmin ? 'All Businesses' : 'Branch Catalog' }}</span>
      </div>
      <div class="small text-white-50 mt-1">
        @if($isSuperAdmin)
          Manage hourly parking rates, branch capacities, vehicle categories, and brands across all branches
        @else
          Manage hourly parking rates, capacities, vehicle categories, and brands for your branches
        @endif
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-light text-primary btn-sm fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#addRateModal">
        <i class="bi bi-plus-circle me-1"></i>Assign Rate
      </button>
      <button type="button" class="btn btn-outline-light btn-sm fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#addCapacityModal">
        <i class="bi bi-grid-3x3-gap me-1"></i>Assign Capacity
      </button>
    </div>
  </div>
</div>

<!-- Compact Summary Row -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-geo-alt-fill"></i></div>
      <div><div class="small text-muted">Branches</div><div class="fs-5 fw-bold lh-1">{{ $locations->count() }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-cash-stack"></i></div>
      <div><div class="small text-muted">Active Rates</div><div class="fs-5 fw-bold lh-1">{{ $rates->count() }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-tags-fill"></i></div>
      <div><div class="small text-muted">Categories</div><div class="fs-5 fw-bold lh-1">{{ $categories->count() }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-car-front-fill"></i></div>
      <div><div class="small text-muted">Brands</div><div class="fs-5 fw-bold lh-1">{{ $brands->count() }}</div></div>
    </div>
  </div>
</div>

<!-- Clean Tabbed Workspace -->
<div class="sp-card p-3 p-md-4">
  <ul class="nav nav-pills cat-tabs flex-wrap gap-2 pb-3 mb-4 border-bottom" id="catalogTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-rates" type="button" data-tab-key="rates">
        <i class="bi bi-cash-stack me-1"></i>Hourly Rates
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-capacity" type="button" data-tab-key="capacity">
        <i class="bi bi-grid-3x3-gap me-1"></i>Branch Capacity
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-categories" type="button" data-tab-key="categories">
        <i class="bi bi-tags me-1"></i>Vehicle Categories
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-brands" type="button" data-tab-key="brands">
        <i class="bi bi-car-front me-1"></i>Vehicle Brands
      </button>
    </li>
  </ul>

  <div class="tab-content">
    <!-- ==================== TAB 1: HOURLY RATES ==================== -->
    <div class="tab-pane fade show active" id="tab-rates" role="tabpanel">
      <form method="POST" action="{{ route('catalog.rates.bulk') }}">
        @csrf
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div class="d-flex align-items-center gap-2">
            <select class="form-select form-select-sm branch-filter" data-target="#ratesTableBody" style="min-width: 220px;">
              <option value="ALL">All Branches</option>
              @foreach($locations as $l)
                <option value="{{ $l->id }}">{{ $l->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addRateModal">
              <i class="bi bi-plus-circle me-1"></i>Assign New Rate
            </button>
            <button type="submit" class="btn btn-sky btn-sm">
              <i class="bi bi-check2-all me-1"></i>Save All Rates
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width: 48px;">#</th>
                @if($isSuperAdmin)<th>Business</th>@endif
                <th>Branch</th>
                <th>Vehicle Category</th>
                <th style="width: 260px;">Hourly Rate (TZS)</th>
              </tr>
            </thead>
            <tbody id="ratesTableBody">
              @forelse($rates as $idx => $r)
              <tr data-branch-id="{{ $r->location_id }}">
                <td class="small text-muted">{{ $idx + 1 }}</td>
                @if($isSuperAdmin)<td class="small text-muted">{{ $r->business?->name }}</td>@endif
                <td class="fw-semibold">{{ $r->location?->name }}</td>
                <td><span class="badge bg-info-subtle text-dark fw-semibold px-2 py-1">{{ $r->category?->name }}</span></td>
                <td>
                  <input type="hidden" name="rates[{{ $idx }}][location_id]" value="{{ $r->location_id }}">
                  <input type="hidden" name="rates[{{ $idx }}][vehicle_category_id]" value="{{ $r->vehicle_category_id }}">
                  <div class="input-group input-group-sm">
                    <input type="number" step="0.01" min="0"
                           name="rates[{{ $idx }}][hourly_rate]"
                           class="form-control fw-semibold rate-input"
                           data-location="{{ $r->location_id }}"
                           data-category="{{ $r->vehicle_category_id }}"
                           value="{{ (float) $r->hourly_rate }}" required>
                    <button type="button" class="btn btn-outline-primary btn-save-single-rate">Save</button>
                    <button type="button" class="btn btn-outline-danger btn-delete-catalog"
                            data-url="{{ route('catalog.rates.destroy', $r) }}"
                            data-label="rate for {{ $r->location?->name }} ({{ $r->category?->name }})" title="Delete rate">
                      <i class="bi bi-trash"></i>
                    </button>
                  </div>
                </td>
              </tr>
              @empty
              <tr><td colspan="{{ $isSuperAdmin ? 4 : 3 }}" class="text-center text-muted py-4">No hourly rates configured yet. Click <strong>Assign New Rate</strong> to add one.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </form>
    </div>

    <!-- ==================== TAB 2: BRANCH CAPACITY ==================== -->
    <div class="tab-pane fade" id="tab-capacity" role="tabpanel">
      <form method="POST" action="{{ route('catalog.capacity.bulk') }}">
        @csrf
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div class="d-flex align-items-center gap-2">
            <select class="form-select form-select-sm branch-filter" data-target="#capacityTableBody" style="min-width: 220px;">
              <option value="ALL">All Branches</option>
              @foreach($locations as $l)
                <option value="{{ $l->id }}">{{ $l->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCapacityModal">
              <i class="bi bi-plus-circle me-1"></i>Assign New Capacity
            </button>
            <button type="submit" class="btn btn-sky btn-sm">
              <i class="bi bi-check2-all me-1"></i>Save All Capacities
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width: 48px;">#</th>
                @if($isSuperAdmin)<th>Business</th>@endif
                <th>Branch</th>
                <th>Vehicle Category</th>
                <th style="width: 240px;">Total Parking Spaces</th>
              </tr>
            </thead>
            <tbody id="capacityTableBody">
              @forelse($capacities as $idx => $cap)
              <tr data-branch-id="{{ $cap->location_id }}">
                <td class="small text-muted">{{ $idx + 1 }}</td>
                @if($isSuperAdmin)<td class="small text-muted">{{ $cap->business?->name }}</td>@endif
                <td class="fw-semibold">{{ $cap->location?->name }}</td>
                <td><span class="badge bg-info-subtle text-dark fw-semibold px-2 py-1">{{ $cap->category?->name }}</span></td>
                <td>
                  <input type="hidden" name="capacities[{{ $idx }}][location_id]" value="{{ $cap->location_id }}">
                  <input type="hidden" name="capacities[{{ $idx }}][vehicle_category_id]" value="{{ $cap->vehicle_category_id }}">
                  <div class="input-group input-group-sm">
                    <input type="number" min="0"
                           name="capacities[{{ $idx }}][total_spaces]"
                           class="form-control fw-semibold capacity-input"
                           data-location="{{ $cap->location_id }}"
                           data-category="{{ $cap->vehicle_category_id }}"
                           value="{{ (int) $cap->total_spaces }}" required>
                    <button type="button" class="btn btn-outline-primary btn-save-single-capacity">Save</button>
                    <button type="button" class="btn btn-outline-danger btn-delete-catalog"
                            data-url="{{ route('catalog.capacity.destroy', $cap) }}"
                            data-label="capacity for {{ $cap->location?->name }} ({{ $cap->category?->name }})" title="Delete capacity">
                      <i class="bi bi-trash"></i>
                    </button>
                  </div>
                </td>
              </tr>
              @empty
              <tr><td colspan="{{ $isSuperAdmin ? 4 : 3 }}" class="text-center text-muted py-4">No capacities configured yet. Click <strong>Assign New Capacity</strong> to add one.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </form>
    </div>

    <!-- ==================== TAB 3: VEHICLE CATEGORIES ==================== -->
    <div class="tab-pane fade" id="tab-categories" role="tabpanel">
      <form method="POST" action="{{ route('catalog.categories.store') }}" class="row g-2 align-items-end mb-4 p-3 rounded bg-light border">
        @csrf
        @if($isSuperAdmin && $businesses->count() > 1)
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Business</label>
            <select name="business_id" class="form-select form-select-sm">
              @foreach($businesses as $biz)<option value="{{ $biz->id }}">{{ $biz->name }}</option>@endforeach
            </select>
          </div>
        @endif
        <div class="col-md-4">
          <label class="form-label small fw-semibold mb-1">Category Name *</label>
          <input name="name" class="form-control form-control-sm" placeholder="e.g., Car, Motorcycle, Minibus" required>
        </div>
        <div class="col-md-5">
          <label class="form-label small fw-semibold mb-1">Description (Optional)</label>
          <input name="description" class="form-control form-control-sm" placeholder="Short description of vehicle type">
        </div>
        <div class="col-md-3 col-lg-2">
          <button class="btn btn-sky btn-sm w-100"><i class="bi bi-plus-circle me-1"></i>Add Category</button>
        </div>
      </form>

      <div class="table-responsive">
        <table id="dtCatalogCategories" class="table table-hover align-middle mb-0 w-100">
          <thead class="table-light">
            <tr>
              <th style="width: 48px;">#</th>
              <th>Category Name</th>
              <th>Description</th>
              @if($isSuperAdmin)<th>Business</th>@endif
              <th class="text-end" style="width: 140px;">Actions</th>
            </tr>
          </thead>
          <tbody>
            @forelse($categories as $c)
            <tr>
              <td class="small text-muted">{{ $loop->iteration }}</td>
              <td class="fw-semibold">{{ $c->name }}</td>
              <td class="small text-muted">{{ $c->description ?: '—' }}</td>
              @if($isSuperAdmin)<td class="small text-muted">{{ $c->business?->name }}</td>@endif
              <td class="text-end text-nowrap">
                <button type="button" class="btn btn-outline-primary btn-sm btn-edit-category"
                        data-url="{{ route('catalog.categories.update', $c) }}"
                        data-name="{{ $c->name }}"
                        data-description="{{ $c->description }}">
                  <i class="bi bi-pencil-square me-1"></i>Edit
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm btn-delete-catalog ms-1"
                        data-url="{{ route('catalog.categories.destroy', $c) }}"
                        data-label="category '{{ $c->name }}'" title="Delete category">
                  <i class="bi bi-trash"></i>
                </button>
              </td>
            </tr>
            @empty
            <tr><td colspan="{{ $isSuperAdmin ? 4 : 3 }}" class="text-center text-muted py-4">No vehicle categories added yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <!-- ==================== TAB 4: VEHICLE BRANDS ==================== -->
    <div class="tab-pane fade" id="tab-brands" role="tabpanel">
      <form method="POST" action="{{ route('catalog.brands.store') }}" class="row g-2 align-items-end mb-4 p-3 rounded bg-light border">
        @csrf
        @if($isSuperAdmin && $businesses->count() > 1)
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Business</label>
            <select name="business_id" class="form-select form-select-sm">
              @foreach($businesses as $biz)<option value="{{ $biz->id }}">{{ $biz->name }}</option>@endforeach
            </select>
          </div>
        @endif
        <div class="col-md-5">
          <label class="form-label small fw-semibold mb-1">Add New Vehicle Brand</label>
          <input name="name" class="form-control form-control-sm" placeholder="e.g., Toyota, Nissan, Boxer" required>
        </div>
        <div class="col-md-3">
          <button class="btn btn-sky btn-sm w-100"><i class="bi bi-plus-circle me-1"></i>Add Brand</button>
        </div>
      </form>

      <div class="table-responsive">
        <table id="dtCatalogBrands" class="table table-hover align-middle mb-0 w-100">
          <thead class="table-light">
            <tr>
              <th style="width: 60px;">#</th>
              <th>Brand Name</th>
              @if($isSuperAdmin)<th>Business</th>@endif
              <th>Status</th>
              <th class="text-end" style="width: 150px;">Actions</th>
            </tr>
          </thead>
          <tbody>
            @forelse($brands as $idx => $b)
            <tr>
              <td class="small text-muted">{{ $idx + 1 }}</td>
              <td class="fw-semibold">{{ $b->name }}</td>
              @if($isSuperAdmin)<td class="small text-muted">{{ $b->business?->name }}</td>@endif
              <td>
                <span class="badge rounded-pill {{ $b->is_active ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary' }}">
                  {{ $b->is_active ? 'Active' : 'Inactive' }}
                </span>
              </td>
              <td class="text-end text-nowrap">
                <button type="button" class="btn btn-outline-primary btn-sm btn-edit-brand"
                        data-url="{{ route('catalog.brands.update', $b) }}"
                        data-name="{{ $b->name }}">
                  <i class="bi bi-pencil-square me-1"></i>Edit
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm btn-delete-catalog ms-1"
                        data-url="{{ route('catalog.brands.destroy', $b) }}"
                        data-label="brand '{{ $b->name }}'" title="Delete brand">
                  <i class="bi bi-trash"></i>
                </button>
              </td>
            </tr>
            @empty
            <tr><td colspan="{{ $isSuperAdmin ? 5 : 4 }}" class="text-center text-muted py-4">No vehicle brands added yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Assign New Rate Modal -->
<div class="modal fade" id="addRateModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('catalog.rates.upsert') }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-cash-stack me-1 text-primary"></i>Assign Branch Hourly Rate</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Branch / Location *</label>
          <select name="location_id" class="form-select" required>
            @foreach($locations as $l)
              <option value="{{ $l->id }}">{{ $isSuperAdmin ? ($l->business?->name . ' — ' . $l->name) : $l->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Vehicle Category *</label>
          <select name="vehicle_category_id" class="form-select" required>
            @foreach($categories as $c)
              <option value="{{ $c->id }}">{{ $isSuperAdmin ? ($c->business?->name . ' — ' . $c->name) : $c->name }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="form-label small fw-semibold">Hourly Rate (TZS) *</label>
          <input type="number" step="0.01" min="0" name="hourly_rate" class="form-control" placeholder="e.g., 500" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm">Save Rate</button>
      </div>
    </form>
  </div>
</div>

<!-- Assign New Capacity Modal -->
<div class="modal fade" id="addCapacityModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('catalog.capacity.upsert') }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-grid-3x3-gap me-1 text-primary"></i>Assign Branch Capacity</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Branch / Location *</label>
          <select name="location_id" class="form-select" required>
            @foreach($locations as $l)
              <option value="{{ $l->id }}">{{ $isSuperAdmin ? ($l->business?->name . ' — ' . $l->name) : $l->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Vehicle Category *</label>
          <select name="vehicle_category_id" class="form-select" required>
            @foreach($categories as $c)
              <option value="{{ $c->id }}">{{ $isSuperAdmin ? ($c->business?->name . ' — ' . $c->name) : $c->name }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="form-label small fw-semibold">Total Parking Spaces *</label>
          <input type="number" min="0" name="total_spaces" class="form-control" placeholder="e.g., 50" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm">Save Capacity</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Category Modal -->
<div class="modal fade" id="editCategoryModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="editCategoryForm" class="modal-content">
      @csrf
      @method('PATCH')
      <div class="modal-header">
        <h6 class="modal-title fw-bold">Edit Vehicle Category</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Category Name *</label>
          <input type="text" name="name" id="editCategoryName" class="form-control" required maxlength="80">
        </div>
        <div>
          <label class="form-label small fw-semibold">Description (Optional)</label>
          <input type="text" name="description" id="editCategoryDesc" class="form-control" maxlength="255">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm">Update Category</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Brand Modal -->
<div class="modal fade" id="editBrandModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="editBrandForm" class="modal-content">
      @csrf
      @method('PATCH')
      <div class="modal-header">
        <h6 class="modal-title fw-bold">Edit Vehicle Brand</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <label class="form-label small fw-semibold">Brand Name *</label>
        <input type="text" name="name" id="editBrandName" class="form-control" required maxlength="80">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm">Update Brand</button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function($){
  // Remember active tab across form submissions
  const savedTab = localStorage.getItem('smartpark_catalog_tab');
  if (savedTab) {
    const btn = document.querySelector(`#catalogTabs button[data-tab-key="${savedTab}"]`);
    if (btn) new bootstrap.Tab(btn).show();
  }
  $('#catalogTabs button[data-bs-toggle="pill"]').on('shown.bs.tab', function(e){
    localStorage.setItem('smartpark_catalog_tab', $(e.target).data('tab-key'));
  });

  // Branch filter for Rates & Capacity tables
  $('.branch-filter').on('change', function(){
    const val = $(this).val();
    const target = $(this).data('target');
    $(target + ' tr[data-branch-id]').each(function(){
      const match = val === 'ALL' || String($(this).data('branch-id')) === String(val);
      $(this).toggle(match);
    });
  });

  // Live brand search
  $('#brandSearchInput').on('input', function(){
    const q = ($(this).val() || '').trim().toLowerCase();
    $('#brandGrid .brand-item').each(function(){
      $(this).toggle($(this).data('brand-name').includes(q));
    });
  });

  // Highlight unsaved edits
  $(document).on('input', '.rate-input, .capacity-input', function(){
    $(this).addClass('border-warning bg-warning-subtle');
  });

  // Single-row AJAX saves
  $(document).on('click', '.btn-save-single-rate', function(){
    const $btn = $(this), $inp = $btn.closest('.input-group').find('.rate-input');
    $btn.prop('disabled', true).text('...');
    $.post('{{ route("catalog.rates.upsert") }}', {
      location_id: $inp.data('location'),
      vehicle_category_id: $inp.data('category'),
      hourly_rate: $inp.val()
    }).done(function(){
      $inp.removeClass('border-warning bg-warning-subtle').addClass('border-success');
      $btn.removeClass('btn-outline-primary').addClass('btn-success').text('Saved');
      setTimeout(() => $btn.removeClass('btn-success').addClass('btn-outline-primary').text('Save'), 1500);
    }).fail(function(xhr){
      alert((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save rate.');
      $btn.text('Save');
    }).always(() => $btn.prop('disabled', false));
  });

  $(document).on('click', '.btn-save-single-capacity', function(){
    const $btn = $(this), $inp = $btn.closest('.input-group').find('.capacity-input');
    $btn.prop('disabled', true).text('...');
    $.post('{{ route("catalog.capacity.upsert") }}', {
      location_id: $inp.data('location'),
      vehicle_category_id: $inp.data('category'),
      total_spaces: $inp.val()
    }).done(function(){
      $inp.removeClass('border-warning bg-warning-subtle').addClass('border-success');
      $btn.removeClass('btn-outline-primary').addClass('btn-success').text('Saved');
      setTimeout(() => $btn.removeClass('btn-success').addClass('btn-outline-primary').text('Save'), 1500);
    }).fail(function(xhr){
      alert((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save capacity.');
      $btn.text('Save');
    }).always(() => $btn.prop('disabled', false));
  });

  // Delete handler
  $(document).on('click', '.btn-delete-catalog', function(){
    const $btn = $(this), label = $btn.data('label') || 'this item';
    if (!confirm('Are you sure you want to delete ' + label + '?')) return;
    $.ajax({
      url: $btn.data('url'),
      type: 'DELETE',
      headers: { 'Accept': 'application/json' },
      success: function(){
        $btn.closest('tr, .brand-item').fadeOut(200, function(){ $(this).remove(); });
      },
      error: function(xhr){
        alert((xhr.responseJSON && xhr.responseJSON.message) || 'Could not delete item.');
      }
    });
  });

  // Edit modals
  const catModal = new bootstrap.Modal(document.getElementById('editCategoryModal'));
  const brandModal = new bootstrap.Modal(document.getElementById('editBrandModal'));

  $(document).on('click', '.btn-edit-category', function(){
    $('#editCategoryForm').attr('action', $(this).data('url'));
    $('#editCategoryName').val($(this).data('name') || '');
    $('#editCategoryDesc').val($(this).data('description') || '');
    catModal.show();
  });

  $(document).on('click', '.btn-edit-brand', function(){
    $('#editBrandForm').attr('action', $(this).data('url'));
    $('#editBrandName').val($(this).data('name') || '');
    brandModal.show();
  });

  // Enable DataTables (search, pagination, page length) on Catalog tables
  $('table.table').each(function () {
    const $tbl = $(this);
    if ($.fn.DataTable.isDataTable(this)) return;
    if ($tbl.find('tbody td[colspan]').length) return;
    $tbl.DataTable(window.spDataTableDefaults({
      pageLength: 10,
      ordering: true,
    }));
  });
})(jQuery);
</script>
@endpush
