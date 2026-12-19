@extends('layouts.app')
@section('title', 'System Settings')
@section('content')

{{-- Load preview fonts on the Settings page so Super Admin can visually compare every font style --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@500;700&family=Inter:wght@500;700&family=Nunito:wght@600;700&family=Plus+Jakarta+Sans:wght@500;700&family=Poppins:wght@500;700&family=Roboto:wght@500;700&display=swap" rel="stylesheet">

<style>
  .opt-card {
    display: block;
    border: 2px solid #e2e8f0;
    border-radius: 14px;
    padding: 1rem 1.1rem;
    background: #ffffff;
    cursor: pointer;
    height: 100%;
    transition: border-color .16s ease, box-shadow .16s ease, background-color .16s ease;
  }
  .opt-card:hover {
    border-color: #7dd3fc;
    background: #f8fafc;
  }
  .opt-radio:checked + .opt-card {
    border-color: #0284c7;
    background: #f0f9ff;
    box-shadow: 0 6px 18px rgba(2, 132, 199, 0.14);
  }
  .layout-wireframe {
    height: 76px;
    border: 1px solid #cbd5e1;
    border-radius: 9px;
    background: #f8fafc;
    overflow: hidden;
    display: flex;
  }
  .wire-top { flex-direction: column; }
  .wire-top-bar { height: 18px; background: #0284c7; width: 100%; }
  .wire-side-bar { width: 34px; background: #0284c7; height: 100%; flex-shrink: 0; }
  .wire-body { flex: 1; padding: 8px; display: flex; flex-direction: column; gap: 6px; }
  .wire-line { height: 8px; border-radius: 4px; background: #cbd5e1; }
  .font-sample {
    font-size: 1.05rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.3;
  }
</style>

<!-- Solid Sky-Blue Header -->
<div class="sp-page-hero">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h5 class="fw-bold mb-0"><i class="bi bi-gear-fill me-2"></i>System Settings</h5>
      <div class="small text-white-50 mt-1">
        Configure system-wide navigation layout and typography applied across all SmartPark users.
      </div>
    </div>
    <span class="badge bg-white bg-opacity-25 text-white fw-semibold">Super Admin Only</span>
  </div>
</div>

<form method="POST" action="{{ route('settings.appearance.update') }}">
  @csrf

  <!-- 1. Navigation Layout Section -->
  <div class="sp-card p-3 p-md-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div>
        <h6 class="fw-bold mb-0"><i class="bi bi-layout-sidebar me-1 text-primary"></i>Navigation Layout</h6>
        <div class="small text-muted">Choose whether the main menu sits across the top bar or along the left sidebar.</div>
      </div>
    </div>

    <div class="row g-3">
      <div class="col-md-6">
        <input type="radio" class="btn-check opt-radio" name="navigation_layout" id="layoutTop" value="top" @checked($currentLayout === 'top')>
        <label class="opt-card" for="layoutTop">
          <div class="layout-wireframe wire-top mb-3">
            <div class="wire-top-bar"></div>
            <div class="wire-body">
              <div class="wire-line" style="width: 55%;"></div>
              <div class="wire-line" style="width: 85%;"></div>
            </div>
          </div>
          <div class="d-flex justify-content-between align-items-center">
            <div class="fw-bold text-dark"><i class="bi bi-layout-navbar text-primary me-1"></i>Top Navigation Bar</div>
            @if($currentLayout === 'top')
              <span class="badge bg-primary-subtle text-primary">Active</span>
            @endif
          </div>
          <div class="small text-muted mt-1">Horizontal sticky header giving maximum full-width space to tables and dashboards.</div>
        </label>
      </div>

      <div class="col-md-6">
        <input type="radio" class="btn-check opt-radio" name="navigation_layout" id="layoutSidebar" value="sidebar" @checked($currentLayout === 'sidebar')>
        <label class="opt-card" for="layoutSidebar">
          <div class="layout-wireframe mb-3">
            <div class="wire-side-bar"></div>
            <div class="wire-body">
              <div class="wire-line" style="width: 55%;"></div>
              <div class="wire-line" style="width: 85%;"></div>
              <div class="wire-line" style="width: 70%;"></div>
            </div>
          </div>
          <div class="d-flex justify-content-between align-items-center">
            <div class="fw-bold text-dark"><i class="bi bi-layout-sidebar text-primary me-1"></i>Left Sidebar</div>
            @if($currentLayout === 'sidebar')
              <span class="badge bg-primary-subtle text-primary">Active</span>
            @endif
          </div>
          <div class="small text-muted mt-1">Fixed vertical navigation drawer on desktop with slide-out mobile menu.</div>
        </label>
      </div>
    </div>
  </div>

  <!-- 2. System Font Style Section -->
  <div class="sp-card p-3 p-md-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div>
        <h6 class="fw-bold mb-0"><i class="bi bi-fonts me-1 text-primary"></i>System Font Style</h6>
        <div class="small text-muted">Select the primary font family used throughout SmartPark pages, forms, and tables.</div>
      </div>
    </div>

    <div class="row g-3">
      @foreach($fontOptions as $key => $opt)
        <div class="col-12 col-sm-6 col-xl-4">
          <input type="radio" class="btn-check opt-radio" name="font_family" id="font_{{ $key }}" value="{{ $key }}" @checked($currentFont === $key)>
          <label class="opt-card" for="font_{{ $key }}" style="font-family: {!! $opt['css'] !!};">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="badge bg-light text-dark border">{{ $opt['label'] }}</span>
              @if($currentFont === $key)
                <span class="badge bg-primary-subtle text-primary">Active</span>
              @endif
            </div>
            <div class="font-sample mb-1">SmartPark Tanzania</div>
            <div class="small text-muted mb-2">Aa Bb Cc &bull; 12,500 TZS &bull; T 103 ABE</div>
            <div class="text-muted" style="font-size:.76rem;">{{ $opt['description'] }}</div>
          </label>
        </div>
      @endforeach
    </div>
  </div>

  <!-- Save Footer -->
  <div class="d-flex justify-content-end">
    <button type="submit" class="btn btn-sky px-4 py-2 fw-semibold">
      <i class="bi bi-check2-circle me-1"></i>Save System Settings
    </button>
  </div>
</form>
@endsection
