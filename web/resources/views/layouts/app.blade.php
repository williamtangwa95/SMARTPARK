<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'SmartPark') — Multi-Location Parking Management</title>
  <link rel="icon" type="image/png" href="{{ asset('images/smartpark-icon.png') }}">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  @php
    $spFontCfg = \App\Http\Controllers\SystemSettingsController::resolveFontConfig();
  @endphp
  @if(!empty($spFontCfg['google_href']))
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ $spFontCfg['google_href'] }}" rel="stylesheet">
  @endif
  <style>
    :root { --sp-sky: #0ea5e9; --sp-sky-dark: #0284c7; --sp-sky-soft: #f0f9ff; }
    body { background-color: #f8fafc; color: #1e293b; font-family: {!! $spFontCfg['css'] !!}; }
    .sp-nav {
      background: rgba(255, 255, 255, 0.96);
      backdrop-filter: blur(10px);
      border-top: 3px solid var(--sp-sky);
      border-bottom: 1px solid #e2e8f0;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
      padding-top: 0.55rem;
      padding-bottom: 0.55rem;
    }
    .sp-nav-divider { width: 1px; height: 26px; background: #e2e8f0; margin: 0 0.75rem; }
    .sp-nav .nav-link {
      color: #475569;
      font-weight: 600;
      font-size: 0.88rem;
      padding: 0.48rem 0.9rem;
      border-radius: 10px;
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      transition: all 0.16s ease;
    }
    .sp-nav .nav-link:hover {
      background-color: var(--sp-sky-soft);
      color: var(--sp-sky-dark);
    }
    .sp-nav .nav-link.active {
      background: linear-gradient(135deg, var(--sp-sky), var(--sp-sky-dark));
      color: #ffffff !important;
      box-shadow: 0 3px 10px rgba(14, 165, 233, 0.28);
    }
    .sp-user-pill {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 999px;
      padding: 0.28rem 0.85rem 0.28rem 0.35rem;
      transition: all 0.16s ease;
    }
    .sp-user-pill:hover, .sp-user-pill[aria-expanded="true"] {
      background: var(--sp-sky-soft);
      border-color: #bae6fd;
    }
    .sp-user-avatar {
      width: 34px;
      height: 34px;
      border-radius: 50%;
      background: linear-gradient(135deg, #0ea5e9, #0369a1);
      color: #fff;
      font-weight: 700;
      font-size: 0.8rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .sp-user-menu {
      min-width: 210px;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 10px 28px rgba(15, 23, 42, 0.1);
      padding: 0.4rem;
    }
    .sp-user-menu .dropdown-item {
      border-radius: 8px;
      font-weight: 500;
    }
    @media (max-width: 991.98px) {
      .sp-nav .navbar-nav { width: 100%; }
      .sp-nav .nav-item { width: 100%; }
      .sp-nav .nav-link {
        display: flex;
        width: 100%;
        padding: 0.62rem 1rem;
      }
      .sp-nav .dropdown { width: 100%; }
      .sp-user-pill {
        display: flex !important;
        width: 100%;
        border-radius: 12px;
        padding: 0.5rem 0.9rem;
      }
      .sp-user-pill::after { margin-left: auto; }
      .sp-user-menu { width: 100%; }
    }
    .btn-sky { background: var(--sp-sky); border-color: var(--sp-sky); color: #fff; font-weight: 600; }
    .btn-sky:hover { background: var(--sp-sky-dark); border-color: var(--sp-sky-dark); color: #fff; }
    .sp-page-hero {
      background-color: #ffffff;
      color: #0f172a;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 0.75rem 1.25rem;
      box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
      margin-bottom: 1rem;
    }
    .sp-page-hero h5 i { color: #0284c7; }
    .sp-page-hero .text-white-50 { display: none !important; }
    .sp-page-hero .badge.bg-white.bg-opacity-25 {
      background-color: #f0f9ff !important;
      color: #0284c7 !important;
      border: 1px solid #bae6fd;
    }
    .sp-page-hero .btn-light {
      background-color: #0284c7;
      border-color: #0284c7;
      color: #ffffff !important;
    }
    .sp-page-hero .btn-light i { color: #ffffff !important; }
    .sp-page-hero .btn-light:hover { background-color: #0369a1; border-color: #0369a1; }
    .sp-page-hero .btn-outline-light {
      border-color: #cbd5e1;
      color: #334155;
      background-color: #ffffff;
    }
    .sp-page-hero .btn-outline-light:hover {
      background-color: #f8fafc;
      border-color: #94a3b8;
      color: #0f172a;
    }
    .sp-page-hero .form-select.border-0 { border: 1px solid #cbd5e1 !important; }
    .sp-card { border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 2px 6px rgba(15,23,42,.04); background: #fff; }
    .plate-badge { display: inline-block; white-space: nowrap; line-height: 1.25; font-family: Consolas, monospace; font-weight: 800; background: #fef9c3; border: 2px solid #0f172a; padding: 3px 10px; border-radius: 6px; letter-spacing: .08em; }
    .btn-copy-plate { border: 1px solid #cbd5e1; background: #ffffff; color: #475569; border-radius: 6px; padding: 3px 7px; font-size: 0.78rem; line-height: 1.2; transition: all 0.15s ease; }
    .btn-copy-plate:hover { background: #f0f9ff; border-color: #38bdf8; color: #0284c7; }
    .btn-copy-plate.copied { background: #dcfce7; border-color: #22c55e; color: #15803d; }
    .cam-box { position: relative; background: #0f172a; border-radius: 10px; overflow: hidden; aspect-ratio: 16/10; }
    .cam-box video { width: 100%; height: 100%; object-fit: cover; }
    .cam-reticle { position: absolute; width: 68%; height: 50%; top: 25%; left: 16%; border: 3px solid #38bdf8; border-radius: 10px; box-shadow: 0 0 0 9999px rgba(15,23,42,.4); pointer-events: none; }
    /* SmartPark DataTables Bootstrap 5 Polish */
    .dt-container .dt-length label,
    .dt-container .dt-search label { font-size: 0.82rem; color: #475569; font-weight: 500; }
    .dt-container .dt-search input { border-radius: 8px; border: 1px solid #cbd5e1; padding: 0.3rem 0.65rem; font-size: 0.84rem; }
    .dt-container .dt-length select { border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.84rem; }
    .dt-container .dt-info { font-size: 0.8rem; color: #64748b; }
    .dt-container .pagination { margin-bottom: 0; }
    .dt-container .page-link { font-size: 0.8rem; padding: 0.3rem 0.6rem; color: #0284c7; }
    .dt-container .page-item.active .page-link { background-color: #0284c7; border-color: #0284c7; color: #fff; }
    /* Left Sidebar Layout Mode */
    .sp-sidebar-shell { display: flex; min-height: 100vh; }
    .sp-sidebar {
      width: 252px;
      flex-shrink: 0;
      background: #ffffff;
      border-top: 3px solid var(--sp-sky);
      border-right: 1px solid #e2e8f0;
      box-shadow: 4px 0 16px rgba(15, 23, 42, 0.04);
      position: fixed;
      top: 0;
      bottom: 0;
      left: 0;
      z-index: 1030;
      display: flex;
      flex-direction: column;
      padding: 1rem 0.85rem;
    }
    .sp-sidebar .nav-link,
    .sp-offcanvas-nav .nav-link {
      color: #475569;
      font-weight: 600;
      font-size: 0.9rem;
      padding: 0.6rem 0.9rem;
      border-radius: 10px;
      display: flex;
      align-items: center;
      gap: 0.6rem;
      transition: all 0.16s ease;
    }
    .sp-sidebar .nav-link:hover,
    .sp-offcanvas-nav .nav-link:hover {
      background-color: var(--sp-sky-soft);
      color: var(--sp-sky-dark);
    }
    .sp-sidebar .nav-link.active,
    .sp-offcanvas-nav .nav-link.active {
      background: #0284c7;
      color: #ffffff !important;
      box-shadow: 0 3px 10px rgba(2, 132, 199, 0.25);
    }
    .sp-sidebar-main {
      flex: 1 1 auto;
      min-width: 0;
      margin-left: 252px;
    }
    .sp-sidebar .sp-user-pill { border-radius: 12px; padding: 0.45rem 0.7rem; }
    .sp-sidebar .sp-user-pill::after { margin-left: auto; }
    @media (max-width: 991.98px) {
      .sp-sidebar-main { margin-left: 0; }
    }
  </style>
</head>
<body>
@php
  $navLayout = \App\Models\SystemSetting::getValue('navigation_layout', 'top');
  $isSidebarLayout = auth()->check() && $navLayout === 'sidebar';
@endphp

@if($isSidebarLayout)
  <!-- Mobile Top Bar for Sidebar Layout -->
  <nav class="navbar sp-nav sticky-top d-lg-none px-3">
    <div class="d-flex align-items-center justify-content-between w-100">
      <a class="navbar-brand d-flex align-items-center py-0" href="{{ route('dashboard') }}">
        <img src="{{ asset('images/smartpark-logo.png') }}" alt="SmartPark" style="height: 32px; width: auto;">
      </a>
      <button class="btn btn-outline-secondary btn-sm border-0" type="button" data-bs-toggle="offcanvas" data-bs-target="#spSidebarOffcanvas" aria-label="Open menu">
        <i class="bi bi-list fs-4"></i>
      </button>
    </div>
  </nav>

  <!-- Mobile Offcanvas Drawer -->
  <div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="spSidebarOffcanvas" style="width: 270px;">
    <div class="offcanvas-header border-bottom">
      <a class="navbar-brand d-flex align-items-center py-0" href="{{ route('dashboard') }}">
        <img src="{{ asset('images/smartpark-logo.png') }}" alt="SmartPark" style="height: 32px; width: auto;">
      </a>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column justify-content-between sp-offcanvas-nav">
      <ul class="nav flex-column gap-1">
        @include('layouts.partials.nav-items')
      </ul>
      <div class="pt-3 border-top">
        @include('layouts.partials.user-menu', ['navLayout' => $navLayout, 'dropup' => true])
      </div>
    </div>
  </div>

  <!-- Desktop Fixed Left Sidebar -->
  <div class="sp-sidebar-shell">
    <aside class="sp-sidebar d-none d-lg-flex">
      <a class="d-flex align-items-center px-2 pb-3 mb-3 border-bottom text-decoration-none" href="{{ route('dashboard') }}">
        <img src="{{ asset('images/smartpark-logo.png') }}" alt="SmartPark" style="height: 36px; width: auto;">
      </a>
      <ul class="nav flex-column gap-1 flex-grow-1 overflow-auto">
        @include('layouts.partials.nav-items')
      </ul>
      <div class="pt-3 mt-2 border-top">
        @include('layouts.partials.user-menu', ['navLayout' => $navLayout, 'dropup' => true])
      </div>
    </aside>

    <div class="sp-sidebar-main">
      <main class="container-fluid px-3 px-lg-4 py-4">
        @if($errors->any())
          <div class="alert alert-danger alert-dismissible fade show">
            <ul class="mb-0">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
          </div>
        @endif
        @yield('content')
      </main>
    </div>
  </div>
@else
  @auth
  <nav class="navbar navbar-expand-lg sp-nav sticky-top">
    <div class="container-fluid px-3 px-lg-4">
      <a class="navbar-brand d-flex align-items-center py-0 me-1" href="{{ route('dashboard') }}">
        <img src="{{ asset('images/smartpark-logo.png') }}" alt="SmartPark" style="height: 36px; width: auto;">
      </a>
      <span class="sp-nav-divider d-none d-lg-inline-block"></span>
      <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#spNavbar">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse mt-2 mt-lg-0" id="spNavbar">
        <ul class="navbar-nav me-auto gap-1">
          @include('layouts.partials.nav-items')
        </ul>
        @include('layouts.partials.user-menu', ['navLayout' => $navLayout, 'dropup' => false])
      </div>
    </div>
  </nav>
  @endauth

  <main class="container-fluid px-3 px-lg-4 py-4">
    @if($errors->any())
      <div class="alert alert-danger alert-dismissible fade show">
        <ul class="mb-0">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    @endif
    @yield('content')
  </main>
@endif

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
  $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

  window.spSwalSuccess = function (message, title = 'Success', html = null) {
    if (typeof Swal === 'undefined') return;
    const opts = {
      icon: 'success',
      title: title,
      confirmButtonColor: '#0284c7',
      timer: 3500,
      timerProgressBar: true,
    };
    if (html) opts.html = html;
    else opts.text = message;
    return Swal.fire(opts);
  };

  window.spSwalError = function (message, title = 'Error') {
    if (typeof Swal === 'undefined') return;
    return Swal.fire({
      icon: 'error',
      title: title,
      text: message,
      confirmButtonColor: '#0284c7',
    });
  };

  window.spEscapeHtml = function (str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  };

  window.spPlateCell = function (plate) {
    const raw = String(plate || '').trim();
    if (!raw || raw === '-') return '<span class="plate-badge">-</span>';
    const esc = window.spEscapeHtml(raw);
    return `<div class="d-inline-flex align-items-center gap-1 text-nowrap">`
      + `<span class="plate-badge">${esc}</span>`
      + `<button type="button" class="btn-copy-plate" data-plate="${esc}" title="Copy plate number" aria-label="Copy plate ${esc}"><i class="bi bi-clipboard"></i></button>`
      + `</div>`;
  };

  window.spSnColumn = function () {
    return {
      data: null,
      orderable: false,
      searchable: false,
      className: 'small text-muted text-nowrap',
      render: (_, __, ___, meta) => meta.settings._iDisplayStart + meta.row + 1
    };
  };

  window.spDataTableDefaults = function (overrides = {}) {
    return Object.assign({
      pageLength: 10,
      lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
      processing: true,
      autoWidth: false,
      language: {
        search: '',
        searchPlaceholder: 'Search records...',
        lengthMenu: 'Show _MENU_ rows',
        processing: '<span class="spinner-border spinner-border-sm text-primary me-1"></span>Loading...',
        emptyTable: 'No records found.',
        zeroRecords: 'No matching records found.',
      },
    }, overrides);
  };

  @if(session('success'))
    window.spSwalSuccess(@json(session('success')));
  @endif
  @if(session('error'))
    window.spSwalError(@json(session('error')));
  @endif
  $(document).on('click', '.btn-toggle-password', function () {
    const $input = $(this).closest('.input-group').find('input');
    const isPassword = $input.attr('type') === 'password';
    $input.attr('type', isPassword ? 'text' : 'password');
    $(this).find('i').toggleClass('bi-eye bi-eye-slash');
  });

  $(document).on('click', '.btn-copy-plate', function () {
    const $btn = $(this);
    const plate = String($btn.data('plate') || '').trim();
    if (!plate) return;

    const markCopied = () => {
      const $icon = $btn.find('i');
      $btn.addClass('copied').attr('title', 'Copied!');
      $icon.removeClass('bi-clipboard').addClass('bi-check2');
      setTimeout(() => {
        $btn.removeClass('copied').attr('title', 'Copy plate number');
        $icon.removeClass('bi-check2').addClass('bi-clipboard');
      }, 1500);
    };

    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(plate).then(markCopied).catch(() => fallbackCopy(plate, markCopied));
    } else {
      fallbackCopy(plate, markCopied);
    }
  });

  function fallbackCopy(text, onDone) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    if (typeof onDone === 'function') onDone();
  }
</script>
@stack('scripts')
</body>
</html>
