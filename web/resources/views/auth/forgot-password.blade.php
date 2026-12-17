@extends('layouts.app')
@section('title', 'Forgot Password')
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
      <h5 class="fw-bold mb-1">Forgot Password</h5>
      <p class="small text-muted mb-0">Confirm your registered email and phone number to get a reset link</p>
    </div>

    @if(session('reset_link'))
      <div class="alert alert-success">
        <div class="fw-bold mb-1"><i class="bi bi-check-circle-fill me-1"></i>Identity Verified for {{ session('verified_name') }}</div>
        <div class="small mb-3">Your email and phone number matched. Click below within 15 minutes to set a new password:</div>
        <a href="{{ session('reset_link') }}" class="btn btn-sky w-100 py-2">
          <i class="bi bi-shield-lock me-1"></i>Open Password Reset Link
        </a>
      </div>
    @else
      <form method="POST" action="{{ route('password.verify') }}">
        @csrf
        <div class="mb-3">
          <label class="form-label small fw-semibold">Email Address</label>
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-envelope text-muted"></i></span>
            <input type="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="staff@smartpark.tz" required autofocus>
          </div>
        </div>

        <div class="mb-4">
          <label class="form-label small fw-semibold">Phone Number</label>
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-telephone text-muted"></i></span>
            <input type="text" name="phone" class="form-control" value="{{ old('phone') }}" placeholder="+2557..." required>
          </div>
        </div>

        <button type="submit" class="btn btn-sky w-100 py-2 fs-6">
          <i class="bi bi-patch-check me-1"></i>Verify &amp; Get Reset Link
        </button>
      </form>
    @endif

    <div class="text-center mt-4 pt-3 border-top">
      <a href="{{ route('login') }}" class="small text-decoration-none fw-semibold text-primary">
        <i class="bi bi-arrow-left me-1"></i>Back to Sign In
      </a>
    </div>
  </div>
</div>
@endsection
