@extends('layouts.app')
@section('title', 'Business Profile')
@section('content')

<!-- Solid Sky-Blue Header -->
<div class="sp-page-hero">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h5 class="fw-bold mb-0"><i class="bi bi-building-gear me-2"></i>Business Profile &amp; Details</h5>
      <div class="small text-white-50 mt-1">
        Update your business name, contact information, address, timezone, and currency shown across dashboards and parking receipts.
      </div>
    </div>
    @if(auth()->user()->isSuperAdmin() && $businesses->count() > 1)
      <form method="GET" action="{{ route('business.edit') }}" class="d-inline-flex align-items-center gap-2">
        <select name="business_id" class="form-select form-select-sm bg-white border-0" onchange="this.form.submit()">
          @foreach($businesses as $b)
            <option value="{{ $b->id }}" @selected($b->id === $business->id)>{{ $b->name }}</option>
          @endforeach
        </select>
      </form>
    @endif
  </div>
</div>

<div class="row g-4">
  <!-- Left: Edit Form -->
  <div class="col-lg-7">
    <div class="sp-card p-3 p-md-4">
      <h6 class="fw-bold mb-3"><i class="bi bi-pencil-square me-1 text-primary"></i>Update Business Information</h6>

      <form method="POST" action="{{ route('business.update', $business) }}">
        @csrf
        @method('PATCH')

        <div class="mb-3">
          <label class="form-label small fw-semibold">Business Name *</label>
          <input type="text" name="name" id="bizNameInput" class="form-control" value="{{ old('name', $business->name) }}" placeholder="e.g. SmartPark Tanzania Ltd" required>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Business Phone</label>
            <input type="text" name="phone" id="bizPhoneInput" class="form-control" value="{{ old('phone', $business->phone) }}" placeholder="+255 7XX XXX XXX">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Business Email</label>
            <input type="email" name="email" id="bizEmailInput" class="form-control" value="{{ old('email', $business->email) }}" placeholder="info@yourbusiness.co.tz">
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold">Head Office / Business Address</label>
          <input type="text" name="address" id="bizAddressInput" class="form-control" value="{{ old('address', $business->address) }}" placeholder="Street, District, City, Tanzania">
        </div>

        <div class="row g-3 mb-4">
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Operating Timezone *</label>
            <select name="timezone" class="form-select" required>
              @foreach($timezones as $tzKey => $tzLabel)
                <option value="{{ $tzKey }}" @selected(old('timezone', $business->timezone) === $tzKey)>{{ $tzLabel }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Currency *</label>
            <select name="currency" class="form-select" required>
              @foreach($currencies as $cur)
                <option value="{{ $cur }}" @selected(old('currency', $business->currency) === $cur)>{{ $cur }}</option>
              @endforeach
            </select>
          </div>
        </div>

        <div class="d-flex justify-content-end">
          <button type="submit" class="btn btn-sky px-4">
            <i class="bi bi-check2-circle me-1"></i>Save Business Details
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Right: Live Summary & Receipt Preview -->
  <div class="col-lg-5">
    <div class="sp-card p-3 p-md-4 h-100">
      <h6 class="fw-bold mb-3"><i class="bi bi-receipt me-1 text-primary"></i>Business Summary &amp; Receipt Header</h6>

      <div class="border rounded-3 p-3 bg-light mb-3 text-center">
        <div class="fw-bold fs-5 text-dark" id="previewBizName">{{ $business->name }}</div>
        <div class="small text-muted mt-1" id="previewBizAddress">{{ $business->address ?: 'No address set' }}</div>
        <div class="small text-muted mt-1">
          <span id="previewBizPhone">{{ $business->phone ?: 'No phone' }}</span>
          &bull;
          <span id="previewBizEmail">{{ $business->email ?: 'No email' }}</span>
        </div>
      </div>

      <div class="small">
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted">Active Parking Branches</span>
          <span class="fw-bold text-dark">{{ $business->locations_count }}</span>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted">Registered Staff Accounts</span>
          <span class="fw-bold text-dark">{{ $business->users_count }}</span>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted">Timezone</span>
          <span class="fw-semibold text-dark">{{ $business->timezone }}</span>
        </div>
        <div class="d-flex justify-content-between py-2">
          <span class="text-muted">Billing Currency</span>
          <span class="badge bg-primary-subtle text-primary">{{ $business->currency }}</span>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  $('#bizNameInput').on('input', function () {
    $('#previewBizName').text($(this).val().trim() || 'Business Name');
  });
  $('#bizAddressInput').on('input', function () {
    $('#previewBizAddress').text($(this).val().trim() || 'No address set');
  });
  $('#bizPhoneInput').on('input', function () {
    $('#previewBizPhone').text($(this).val().trim() || 'No phone');
  });
  $('#bizEmailInput').on('input', function () {
    $('#previewBizEmail').text($(this).val().trim() || 'No email');
  });
</script>
@endpush
