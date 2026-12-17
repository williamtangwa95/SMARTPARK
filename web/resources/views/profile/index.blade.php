@extends('layouts.app')
@section('title', 'My Profile')
@section('content')
@php
  $roleName = $user->getRoleNames()->first() ?? 'User';
  $initials = collect(explode(' ', trim($user->name)))->filter()->map(fn($p) => strtoupper(substr($p, 0, 1)))->take(2)->implode('');
@endphp

<style>
  .profile-avatar-lg {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    background: linear-gradient(135deg, #0ea5e9, #0284c7);
    color: #fff;
    font-size: 1.6rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.25);
  }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-0">My Profile &amp; Security</h4>
    <small class="text-muted">View your account details, update contact information, or change your password</small>
  </div>
</div>

<div class="row g-4">
  <!-- Left Column: Profile Summary Card -->
  <div class="col-lg-4">
    <div class="sp-card p-4 text-center h-100">
      <div class="profile-avatar-lg mb-3">{{ $initials ?: 'U' }}</div>
      <h5 class="fw-bold mb-1">{{ $user->name }}</h5>
      <div class="mb-2">
        <span class="badge rounded-pill bg-info-subtle text-dark border border-info-subtle px-3 py-1">{{ $roleName }}</span>
      </div>
      <div class="small text-muted mb-3">{{ $user->email }}</div>

      <div class="text-start border-top pt-3 small">
        <div class="d-flex justify-content-between py-1">
          <span class="text-muted">Status</span>
          <span class="badge rounded-pill {{ $user->is_active ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
            {{ $user->is_active ? 'Active' : 'Inactive' }}
          </span>
        </div>
        <div class="d-flex justify-content-between py-1">
          <span class="text-muted">Phone</span>
          <span class="fw-semibold">{{ $user->phone ?: 'Not set' }}</span>
        </div>
        <div class="d-flex justify-content-between py-1">
          <span class="text-muted">Business</span>
          <span class="fw-semibold">{{ $user->business?->name ?? ($user->isSuperAdmin() ? 'System-Wide' : '—') }}</span>
        </div>
        <div class="pt-2 mt-1 border-top">
          <div class="text-muted mb-1">Assigned Branches</div>
          @if($user->isSuperAdmin())
            <span class="badge bg-light text-primary border">All System Branches</span>
          @elseif($user->isBusinessOwner())
            <span class="badge bg-light text-primary border">All Business Branches</span>
          @elseif($user->assignedLocations->isNotEmpty())
            @foreach($user->assignedLocations as $loc)
              <span class="badge bg-light text-dark border me-1 mb-1"><i class="bi bi-geo-alt text-primary me-1"></i>{{ $loc->name }}</span>
            @endforeach
          @else
            <span class="text-muted fst-italic">None assigned</span>
          @endif
        </div>
      </div>
    </div>
  </div>

  <!-- Right Column: Edit Profile & Change Password -->
  <div class="col-lg-8">
    <!-- Edit Profile Details -->
    <div class="sp-card p-4 mb-4">
      <h6 class="fw-bold mb-3"><i class="bi bi-person-lines-fill me-1 text-primary"></i>Edit Profile Details</h6>
      <form method="POST" action="{{ route('profile.update') }}">
        @csrf
        @method('PATCH')
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Full Name *</label>
            <input type="text" name="name" class="form-control" value="{{ old('name', $user->name) }}" required maxlength="120">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Email Address *</label>
            <input type="email" name="email" class="form-control" value="{{ old('email', $user->email) }}" required maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Phone Number</label>
            <input type="text" name="phone" class="form-control" value="{{ old('phone', $user->phone) }}" placeholder="+2557..." maxlength="32">
          </div>
        </div>
        <div class="mt-3">
          <button type="submit" class="btn btn-sky btn-sm px-4"><i class="bi bi-check-lg me-1"></i>Save Profile Changes</button>
        </div>
      </form>
    </div>

    <!-- Change Password -->
    <div class="sp-card p-4" id="password-section">
      <h6 class="fw-bold mb-3"><i class="bi bi-shield-lock-fill me-1 text-primary"></i>Change Password</h6>
      <form method="POST" action="{{ route('profile.password') }}">
        @csrf
        @method('PATCH')
        <div class="row g-3">
          <div class="col-md-12">
            <label class="form-label small fw-semibold">Current Password *</label>
            <div class="input-group">
              <input type="password" name="current_password" class="form-control" required autocomplete="current-password">
              <button type="button" class="btn btn-outline-secondary btn-toggle-password" tabindex="-1" aria-label="Show or hide current password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">New Password * (min. 8 characters)</label>
            <div class="input-group">
              <input type="password" id="newPasswordInput" name="password" class="form-control" required minlength="8" autocomplete="new-password">
              <button type="button" class="btn btn-outline-secondary btn-toggle-password" tabindex="-1" aria-label="Show or hide new password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
            <div id="newPasswordHint" class="small mt-1"></div>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Confirm New Password *</label>
            <div class="input-group">
              <input type="password" id="confirmPasswordInput" name="password_confirmation" class="form-control" required minlength="8" autocomplete="new-password">
              <button type="button" class="btn btn-outline-secondary btn-toggle-password" tabindex="-1" aria-label="Show or hide password confirmation">
                <i class="bi bi-eye"></i>
              </button>
            </div>
            <div id="passwordMatchHint" class="small mt-1"></div>
          </div>
        </div>
        <div class="mt-3">
          <button type="submit" id="btnUpdatePassword" class="btn btn-outline-primary btn-sm px-4"><i class="bi bi-key-fill me-1"></i>Update Password</button>
        </div>
      </form>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function($){
  function checkPasswordMatch() {
    const pw = $('#newPasswordInput').val() || '';
    const confirmPw = $('#confirmPasswordInput').val() || '';
    const $pwInp = $('#newPasswordInput');
    const $cfInp = $('#confirmPasswordInput');
    const $pwHint = $('#newPasswordHint');
    const $matchHint = $('#passwordMatchHint');
    const $btn = $('#btnUpdatePassword');

    // Length feedback on New Password
    if (!pw) {
      $pwInp.removeClass('is-valid is-invalid');
      $pwHint.empty();
    } else if (pw.length < 8) {
      $pwInp.removeClass('is-valid').addClass('is-invalid');
      $pwHint.html('<span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>Must be at least 8 characters (' + pw.length + '/8)</span>');
    } else {
      $pwInp.removeClass('is-invalid').addClass('is-valid');
      $pwHint.html('<span class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Length OK</span>');
    }

    // Match feedback on Confirm New Password
    if (!confirmPw) {
      $cfInp.removeClass('is-valid is-invalid');
      $matchHint.empty();
      $btn.prop('disabled', false);
      return;
    }

    if (pw === confirmPw && pw.length >= 8) {
      $cfInp.removeClass('is-invalid').addClass('is-valid');
      $matchHint.html('<span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>Passwords match</span>');
      $btn.prop('disabled', false);
    } else if (pw === confirmPw) {
      $cfInp.removeClass('is-valid').addClass('is-invalid');
      $matchHint.html('<span class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i>Passwords match, but minimum 8 characters required</span>');
      $btn.prop('disabled', true);
    } else {
      $cfInp.removeClass('is-valid').addClass('is-invalid');
      $matchHint.html('<span class="text-danger fw-semibold"><i class="bi bi-x-circle-fill me-1"></i>Passwords do not match</span>');
      $btn.prop('disabled', true);
    }
  }

  $('#newPasswordInput, #confirmPasswordInput').on('input', checkPasswordMatch);
})(jQuery);
</script>
@endpush
