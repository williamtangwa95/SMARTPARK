@extends('layouts.app')
@section('title', 'Reset Password')
@section('content')
<style>
  .auth-wrapper { min-height: calc(100vh - 5rem); display: flex; align-items: center; justify-content: center; }
  .auth-card {
    max-width: 440px;
    width: 100%;
    border-radius: 16px;
    overflow: hidden;
    border: 1px solid #e2e8f0;
    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.08);
    background: #ffffff;
    padding: 2.25rem 2rem;
  }
</style>

<div class="auth-wrapper">
  <div class="auth-card">
    <div class="text-center mb-4">
      <img src="{{ asset('images/smartpark-logo.png') }}" alt="SmartPark" style="height: 46px; width: auto;" class="mb-3">
      <h5 class="fw-bold mb-1">Set New Password</h5>
      <p class="small text-muted mb-0">{{ $user->name }} ({{ $user->email }})</p>
    </div>

    <form method="POST" action="{{ route('password.reset.submit', $user) }}">
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">

      <div class="mb-3">
        <label class="form-label small fw-semibold">New Password (min. 8 characters)</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-lock text-muted"></i></span>
          <input type="password" id="resetNewPw" name="password" class="form-control" required minlength="8" autocomplete="new-password" autofocus>
          <button type="button" class="btn btn-outline-secondary btn-toggle-password" tabindex="-1"><i class="bi bi-eye"></i></button>
        </div>
        <div id="resetPwHint" class="small mt-1"></div>
      </div>

      <div class="mb-4">
        <label class="form-label small fw-semibold">Confirm New Password</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-lock-fill text-muted"></i></span>
          <input type="password" id="resetConfirmPw" name="password_confirmation" class="form-control" required minlength="8" autocomplete="new-password">
          <button type="button" class="btn btn-outline-secondary btn-toggle-password" tabindex="-1"><i class="bi bi-eye"></i></button>
        </div>
        <div id="resetMatchHint" class="small mt-1"></div>
      </div>

      <button type="submit" id="btnCompleteReset" class="btn btn-sky w-100 py-2 fs-6">
        <i class="bi bi-check-circle me-1"></i>Save New Password
      </button>
    </form>

    <div class="text-center mt-4 pt-3 border-top">
      <a href="{{ route('login') }}" class="small text-decoration-none fw-semibold text-primary">
        <i class="bi bi-arrow-left me-1"></i>Back to Sign In
      </a>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function($){
  function checkResetMatch() {
    const pw = $('#resetNewPw').val() || '';
    const cf = $('#resetConfirmPw').val() || '';
    if (!pw) { $('#resetNewPw').removeClass('is-valid is-invalid'); $('#resetPwHint').empty(); }
    else if (pw.length < 8) { $('#resetNewPw').removeClass('is-valid').addClass('is-invalid'); $('#resetPwHint').html('<span class="text-danger">Minimum 8 characters (' + pw.length + '/8)</span>'); }
    else { $('#resetNewPw').removeClass('is-invalid').addClass('is-valid'); $('#resetPwHint').html('<span class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Length OK</span>'); }

    if (!cf) { $('#resetConfirmPw').removeClass('is-valid is-invalid'); $('#resetMatchHint').empty(); $('#btnCompleteReset').prop('disabled', false); return; }
    if (pw === cf && pw.length >= 8) {
      $('#resetConfirmPw').removeClass('is-invalid').addClass('is-valid');
      $('#resetMatchHint').html('<span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>Passwords match</span>');
      $('#btnCompleteReset').prop('disabled', false);
    } else {
      $('#resetConfirmPw').removeClass('is-valid').addClass('is-invalid');
      $('#resetMatchHint').html('<span class="text-danger fw-semibold"><i class="bi bi-x-circle-fill me-1"></i>Passwords do not match</span>');
      $('#btnCompleteReset').prop('disabled', true);
    }
  }
  $('#resetNewPw, #resetConfirmPw').on('input', checkResetMatch);
})(jQuery);
</script>
@endpush
