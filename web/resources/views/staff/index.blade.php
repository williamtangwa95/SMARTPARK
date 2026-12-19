@extends('layouts.app')
@section('title', 'Staff Management')
@section('content')
@php
  $totalStaff = $staff->count();
  $ownersCount = $staff->filter(fn($u) => $u->hasRole('Business Owner'))->count();
  $managersCount = $staff->filter(fn($u) => $u->hasRole('Location Manager'))->count();
  $attendantsCount = $staff->filter(fn($u) => $u->hasRole('Parking Attendant'))->count();
@endphp

<style>
  .stat-pill { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 0.85rem 1.1rem; display: flex; align-items: center; gap: 0.85rem; }
  .stat-icon { width: 42px; height: 42px; border-radius: 10px; background: #f0f9ff; color: #0284c7; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0; }
  .staff-avatar { width: 38px; height: 38px; border-radius: 50%; background: linear-gradient(135deg, #0ea5e9, #0284c7); color: #fff; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; font-size: .9rem; flex-shrink: 0; }
</style>

<!-- Compact Solid Sky-Blue Header Banner -->
<div class="sp-page-hero">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <div class="d-flex align-items-center flex-wrap gap-2">
        <h5 class="fw-bold mb-0"><i class="bi bi-people-fill me-1"></i>Staff &amp; Branch Assignments</h5>
        <span class="badge bg-white bg-opacity-25 text-white fw-semibold">{{ $totalStaff }} Staff</span>
      </div>
      <div class="small text-white-50 mt-1">Manage Location Managers and Parking Attendants, branch access, and password resets</div>
    </div>
    <button type="button" class="btn btn-light text-primary btn-sm fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#addStaffModal">
      <i class="bi bi-person-plus-fill me-1"></i>Add &amp; Assign Staff
    </button>
  </div>
</div>

<!-- Summary Strip -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
      <div><div class="small text-muted">Total Staff</div><div class="fs-5 fw-bold lh-1">{{ $totalStaff }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon" style="background:#eef2ff;color:#4f46e5;"><i class="bi bi-briefcase-fill"></i></div>
      <div><div class="small text-muted">Owners</div><div class="fs-5 fw-bold lh-1">{{ $ownersCount }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-person-badge-fill"></i></div>
      <div><div class="small text-muted">Location Managers</div><div class="fs-5 fw-bold lh-1">{{ $managersCount }}</div></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-pill">
      <div class="stat-icon text-success" style="background:#f0fdf4;"><i class="bi bi-person-check-fill"></i></div>
      <div><div class="small text-muted">Gate Attendants</div><div class="fs-5 fw-bold lh-1">{{ $attendantsCount }}</div></div>
    </div>
  </div>
</div>

<!-- Staff Directory Card (Server-Side DataTable) -->
<div class="sp-card p-3 p-md-4">
  <div class="d-flex justify-content-end mb-2">
    <select id="staffRoleFilter" class="form-select form-select-sm" style="max-width: 210px;">
      <option value="">All Roles</option>
      <option value="Business Owner">Business Owner</option>
      <option value="Location Manager">Location Manager</option>
      <option value="Parking Attendant">Parking Attendant</option>
    </select>
  </div>

  <div class="table-responsive">
    <table id="dtStaff" class="table table-hover align-middle mb-0 w-100">
      <thead class="table-light">
        <tr>
          <th style="width:42px;">#</th>
          <th>Staff Member</th>
          <th>Contact</th>
          <th>Role</th>
          <th>Assigned Branches</th>
          <th>Status</th>
          <th class="text-end" style="width: 195px;">Actions</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<!-- Add & Assign Staff Modal -->
<div class="modal fade" id="addStaffModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('staff.store') }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-person-plus-fill me-1 text-primary"></i>Create &amp; Assign Staff Member</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Full Name *</label>
          <input name="name" class="form-control" placeholder="e.g., Asha Juma" required>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Email *</label>
            <input type="email" name="email" class="form-control" placeholder="staff@smartpark.tz" required>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Phone</label>
            <input name="phone" class="form-control" placeholder="+2557...">
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Password *</label>
            <div class="input-group">
              <input type="password" name="password" class="form-control" required minlength="8">
              <button type="button" class="btn btn-outline-secondary btn-toggle-password" tabindex="-1" aria-label="Show or hide password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Role *</label>
            <select name="role" class="form-select">
              @can('manage managers')<option value="Location Manager">Location Manager</option>@endcan
              <option value="Parking Attendant">Parking Attendant</option>
            </select>
          </div>
        </div>
        <div id="editStaffLocationsWrap">
          <label class="form-label small fw-semibold">Assigned Branches *</label>
          <div class="border rounded p-2 bg-light" style="max-height:150px;overflow-y:auto;">
            @foreach($locations as $loc)
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="location_ids[]" value="{{ $loc->id }}" id="modal-loc-{{ $loc->id }}">
                <label class="form-check-label small" for="modal-loc-{{ $loc->id }}">
                  {{ $isSuperAdmin && $loc->business ? ($loc->business->name . ' — ' . $loc->name) : $loc->name }}
                </label>
              </div>
            @endforeach
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm">Create &amp; Assign</button>
      </div>
    </form>
  </div>
</div>
<!-- Edit Staff Modal -->
<div class="modal fade" id="editStaffModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="editStaffForm" class="modal-content">
      @csrf
      @method('PATCH')
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1 text-primary"></i>Edit &amp; Update Staff Member</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Full Name *</label>
          <input name="name" id="editStaffName" class="form-control" required>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Email *</label>
            <input type="email" name="email" id="editStaffEmail" class="form-control" required>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Phone</label>
            <input name="phone" id="editStaffPhone" class="form-control">
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Role *</label>
            <select name="role" id="editStaffRole" class="form-select">
              @if($isSuperAdmin)<option value="Business Owner">Business Owner</option>@endif
              @can('manage managers')<option value="Location Manager">Location Manager</option>@endcan
              <option value="Parking Attendant">Parking Attendant</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Account Status</label>
            <select name="is_active" id="editStaffActive" class="form-select">
              <option value="1">Active</option>
              <option value="0">Inactive (Blocked)</option>
            </select>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Reset Password (Optional, leave blank to keep current)</label>
          <div class="input-group">
            <input type="password" name="password" id="editStaffPassword" class="form-control" minlength="8" placeholder="Min. 8 characters">
            <button type="button" class="btn btn-outline-secondary btn-toggle-password" tabindex="-1" aria-label="Show or hide password">
              <i class="bi bi-eye"></i>
            </button>
          </div>
        </div>
        <div id="editStaffLocationsWrap">
          <label class="form-label small fw-semibold">Assigned Branches *</label>
          <div class="border rounded p-2 bg-light" style="max-height:150px;overflow-y:auto;">
            @foreach($locations as $loc)
              <div class="form-check">
                <input class="form-check-input edit-staff-loc-chk" type="checkbox" name="location_ids[]" value="{{ $loc->id }}" id="edit-loc-{{ $loc->id }}">
                <label class="form-check-label small" for="edit-loc-{{ $loc->id }}">
                  {{ $isSuperAdmin && $loc->business ? ($loc->business->name . ' — ' . $loc->name) : $loc->name }}
                </label>
              </div>
            @endforeach
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm">Update Staff</button>
      </div>
    </form>
  </div>
</div>
<!-- View Staff Details Modal -->
<div class="modal fade" id="viewStaffModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-person-vcard me-1 text-primary"></i>Staff Member Details</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom">
          <span class="staff-avatar" id="viewStaffAvatar" style="width:52px;height:52px;font-size:1.15rem;">U</span>
          <div>
            <h6 class="fw-bold mb-1" id="viewStaffName"></h6>
            <span class="badge rounded-pill bg-info-subtle text-dark border border-info-subtle" id="viewStaffRole"></span>
            <span class="badge rounded-pill ms-1" id="viewStaffStatus"></span>
          </div>
        </div>
        <div class="small">
          <div class="d-flex justify-content-between py-2 border-bottom">
            <span class="text-muted">Email</span>
            <span class="fw-semibold" id="viewStaffEmail"></span>
          </div>
          <div class="d-flex justify-content-between py-2 border-bottom">
            <span class="text-muted">Phone</span>
            <span class="fw-semibold" id="viewStaffPhone"></span>
          </div>
          <div class="d-flex justify-content-between py-2 border-bottom">
            <span class="text-muted">Business</span>
            <span class="fw-semibold" id="viewStaffBusiness"></span>
          </div>
          <div class="d-flex justify-content-between py-2 border-bottom">
            <span class="text-muted">Created</span>
            <span class="fw-semibold" id="viewStaffJoined"></span>
          </div>
          <div class="pt-2">
            <div class="text-muted mb-1">Assigned Branches</div>
            <div id="viewStaffBranches"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Reset Staff Password Modal (Owner / Super Admin) -->
<div class="modal fade" id="resetStaffPwModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="resetStaffPwForm" class="modal-content">
      @csrf
      <div class="modal-header">
        <h6 class="modal-title fw-bold"><i class="bi bi-key-fill me-1 text-warning"></i>Reset Staff Password</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small mb-3">
          To reset password for <strong id="resetStaffTargetName"></strong> to default
          (<code>SmartPark@2026</code>), enter their registered <strong>Email</strong> or <strong>Phone Number</strong> to confirm:
        </p>
        <label class="form-label small fw-semibold">User Email or Phone Number *</label>
        <input type="text" name="identifier" id="resetStaffIdentifier" class="form-control" placeholder="e.g., user@smartpark.tz or +2557..." required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-warning btn-sm fw-semibold"><i class="bi bi-key-fill me-1"></i>Verify &amp; Reset to Default</button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function($){
  const isSuperAdmin = @json($isSuperAdmin);
  const dtStaff = $('#dtStaff').DataTable(window.spDataTableDefaults({
    serverSide: true,
    ajax: {
      url: "{{ route('dt.staff') }}",
      data: function (d) {
        d.role = $('#staffRoleFilter').val() || '';
      }
    },
    order: [[1, 'asc']],
    columns: [
      window.spSnColumn(),
      {
        data: 'name',
        render: (_, __, row) => {
          const initials = (row.name || 'U').trim().split(/\s+/).slice(0, 2).map(p => p[0]?.toUpperCase() || '').join('') || 'U';
          const biz = isSuperAdmin && row.business_name ? `<div class="small text-muted">${window.spEscapeHtml(row.business_name)}</div>` : '';
          return `<div class="d-flex align-items-center gap-2"><span class="staff-avatar">${window.spEscapeHtml(initials)}</span><div><div class="fw-semibold">${window.spEscapeHtml(row.name)}</div>${biz}</div></div>`;
        }
      },
      {
        data: 'email',
        orderable: false,
        className: 'small',
        render: (_, __, row) => {
          const phone = row.phone ? `<div class="text-muted"><i class="bi bi-telephone me-1"></i>${window.spEscapeHtml(row.phone)}</div>` : '';
          return `<div><i class="bi bi-envelope me-1 text-muted"></i>${window.spEscapeHtml(row.email)}</div>${phone}`;
        }
      },
      {
        data: 'role',
        orderable: false,
        render: (role) => {
          const map = {
            'Business Owner': 'bg-primary-subtle text-primary border border-primary-subtle',
            'Location Manager': 'bg-info-subtle text-dark border border-info-subtle',
            'Parking Attendant': 'bg-success-subtle text-success border border-success-subtle',
          };
          const cls = map[role] || 'bg-secondary-subtle text-dark';
          return `<span class="badge rounded-pill px-2 py-1 ${cls}">${window.spEscapeHtml(role)}</span>`;
        }
      },
      {
        data: 'location_names',
        orderable: false,
        className: 'small',
        render: (names, _, row) => {
          if (names && names.length) {
            return names.map(n => `<span class="badge bg-light text-dark border me-1 mb-1"><i class="bi bi-geo-alt text-primary me-1"></i>${window.spEscapeHtml(n)}</span>`).join('');
          }
          if (row.role === 'Business Owner') {
            return '<span class="badge bg-light text-primary border">All Business Locations</span>';
          }
          return '<span class="text-muted fst-italic">Unassigned</span>';
        }
      },
      {
        data: 'is_active',
        render: (act) => `<span class="badge rounded-pill ${act ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}">${act ? 'Active' : 'Inactive'}</span>`
      },
      {
        data: null,
        orderable: false,
        className: 'text-end text-nowrap',
        render: (_, __, row) => {
          const initials = (row.name || 'U').trim().split(/\s+/).slice(0, 2).map(p => p[0]?.toUpperCase() || '').join('') || 'U';
          const esc = window.spEscapeHtml;
          const branchesJson = esc(JSON.stringify(row.location_names || []));
          const locIdsJson = esc(JSON.stringify(row.location_ids || []));
          let html = `<button type="button" class="btn btn-outline-info btn-sm btn-view-staff"
            data-name="${esc(row.name)}" data-initials="${esc(initials)}" data-email="${esc(row.email)}"
            data-phone="${esc(row.phone || 'Not set')}" data-role="${esc(row.role)}"
            data-business="${esc(row.business_name || '—')}" data-active="${row.is_active ? 'Active' : 'Inactive'}"
            data-joined="${esc(row.created_at || '—')}" data-branches='${branchesJson}' title="View staff details">
            <i class="bi bi-eye"></i></button>`;
          if (row.can_reset_pw) {
            html += `<button type="button" class="btn btn-outline-warning btn-sm btn-reset-staff-pw ms-1"
              data-url="${esc(row.reset_url)}" data-name="${esc(row.name)}" title="Reset password to default">
              <i class="bi bi-key-fill"></i></button>`;
          }
          if (row.can_edit) {
            html += `<button type="button" class="btn btn-outline-primary btn-sm btn-edit-staff ms-1"
              data-url="${esc(row.update_url)}" data-name="${esc(row.name)}" data-email="${esc(row.email)}"
              data-phone="${esc(row.phone || '')}" data-role="${esc(row.role)}" data-active="${row.is_active ? '1' : '0'}"
              data-locations='${locIdsJson}' title="Edit staff">
              <i class="bi bi-pencil-square"></i></button>`;
          }
          if (row.can_delete) {
            html += `<button type="button" class="btn btn-outline-danger btn-sm btn-delete-staff ms-1"
              data-url="${esc(row.delete_url)}" data-name="${esc(row.name)}" title="Delete staff">
              <i class="bi bi-trash"></i></button>`;
          }
          return html;
        }
      }
    ],
  }));
  $('#staffRoleFilter').on('change', () => dtStaff.ajax.reload());

  const viewStaffModal = new bootstrap.Modal(document.getElementById('viewStaffModal'));
  const editStaffModal = new bootstrap.Modal(document.getElementById('editStaffModal'));
  const resetPwModal = new bootstrap.Modal(document.getElementById('resetStaffPwModal'));

  $(document).on('click', '.btn-view-staff', function(){
    const $btn = $(this);
    const active = $btn.data('active') === 'Active';
    const role = $btn.data('role') || 'Staff';
    const branches = $btn.data('branches') || [];

    $('#viewStaffAvatar').text($btn.data('initials') || 'U');
    $('#viewStaffName').text($btn.data('name') || '');
    $('#viewStaffRole').text(role);
    $('#viewStaffStatus')
      .removeClass('bg-success-subtle text-success bg-danger-subtle text-danger')
      .addClass(active ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger')
      .text(active ? 'Active' : 'Inactive');
    $('#viewStaffEmail').text($btn.data('email') || '—');
    $('#viewStaffPhone').text($btn.data('phone') || 'Not set');
    $('#viewStaffBusiness').text($btn.data('business') || '—');
    $('#viewStaffJoined').text($btn.data('joined') || '—');

    const $br = $('#viewStaffBranches').empty();
    if (branches.length) {
      branches.forEach(name => {
        $br.append($('<span class="badge bg-light text-dark border me-1 mb-1"></span>').text(name));
      });
    } else if (role === 'Business Owner') {
      $br.html('<span class="badge bg-light text-primary border">All Business Locations</span>');
    } else {
      $br.html('<span class="text-muted fst-italic">Unassigned</span>');
    }
    viewStaffModal.show();
  });

  $(document).on('click', '.btn-reset-staff-pw', function(){
    $('#resetStaffPwForm').attr('action', $(this).data('url'));
    $('#resetStaffTargetName').text($(this).data('name') || 'this staff member');
    $('#resetStaffIdentifier').val('');
    resetPwModal.show();
    setTimeout(() => $('#resetStaffIdentifier').trigger('focus'), 300);
  });

  function toggleEditBranchesByRole() {
    const isOwner = $('#editStaffRole').val() === 'Business Owner';
    $('#editStaffLocationsWrap').toggleClass('d-none', isOwner);
  }
  $('#editStaffRole').on('change', toggleEditBranchesByRole);

  $(document).on('click', '.btn-edit-staff', function(){
    const $btn = $(this);
    $('#editStaffForm').attr('action', $btn.data('url'));
    $('#editStaffName').val($btn.data('name') || '');
    $('#editStaffEmail').val($btn.data('email') || '');
    $('#editStaffPhone').val($btn.data('phone') || '');
    $('#editStaffRole').val($btn.data('role') || 'Parking Attendant');
    $('#editStaffActive').val(String($btn.data('active') ?? '1'));
    $('#editStaffPassword').val('');
    toggleEditBranchesByRole();

    const assigned = ($btn.data('locations') || []).map(Number);
    $('.edit-staff-loc-chk').each(function(){
      $(this).prop('checked', assigned.includes(Number($(this).val())));
    });
    editStaffModal.show();
  });

  $(document).on('click', '.btn-delete-staff', function(){
    const $btn = $(this);
    const name = $btn.data('name') || 'this staff member';
    if (!confirm('Are you sure you want to delete "' + name + '"?')) return;
    $.ajax({
      url: $btn.data('url'),
      type: 'DELETE',
      headers: { 'Accept': 'application/json' },
      success: function(){
        dtStaff.ajax.reload(null, false);
        window.spSwalSuccess(`Staff member "${name}" deleted.`);
      },
      error: function(xhr){
        alert((xhr.responseJSON && xhr.responseJSON.message) || 'Could not delete staff member.');
      }
    });
  });
})(jQuery);
</script>
@endpush
