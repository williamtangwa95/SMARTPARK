@extends('layouts.app')
@section('title', 'Sign In')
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
      <h5 class="fw-bold mb-1">Sign in to your account</h5>
      <p class="small text-muted mb-0">Multi-Location Parking Management System</p>
    </div>

    <form method="POST" action="{{ route('login.attempt') }}">
      @csrf
      <div class="mb-3">
        <label class="form-label small fw-semibold">Email Address</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-envelope text-muted"></i></span>
          <input type="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="name@smartpark.tz" required autofocus>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label small fw-semibold">Password</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-lock text-muted"></i></span>
          <input type="password" name="password" class="form-control" placeholder="Enter your password" required>
          <button type="button" class="btn btn-outline-secondary btn-toggle-password" tabindex="-1" aria-label="Show or hide password">
            <i class="bi bi-eye"></i>
          </button>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center mb-4 small">
        <div class="form-check mb-0">
          <input class="form-check-input" type="checkbox" name="remember" id="remember">
          <label class="form-check-label text-muted" for="remember">Remember me</label>
        </div>
        <a href="{{ route('password.request') }}" class="text-decoration-none fw-semibold text-primary">Forgot password?</a>
      </div>

      <button type="submit" class="btn btn-sky w-100 py-2 fs-6">
        <i class="bi bi-box-arrow-in-right me-1"></i>Sign In
      </button>
    </form>

    <div class="text-center small text-muted mt-4 pt-3 border-top">
      &copy; {{ date('Y') }} SmartPark
    </div>
  </div>
</div>
@endsection
