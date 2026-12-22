@extends('layouts.app')
@section('title', 'Gate Scanner')
@section('content')
<style>
  .scan-hero {
    background-color: #ffffff;
    color: #0f172a;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 0.75rem 1.25rem;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
  }
  .scan-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    overflow: hidden;
  }
  .scan-card-header {
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    padding: 0.85rem 1.15rem;
  }
  .scan-icon-box {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: #f0f9ff;
    color: #0284c7;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
  }
  .scan-status-strip {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 0.45rem 0.75rem;
    min-height: 36px;
  }
  .scan-viewport {
    position: relative;
    background: #0f172a;
    border-radius: 12px;
    overflow: hidden;
    aspect-ratio: 16 / 9;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .scan-viewport video,
  .scan-viewport img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  .scan-viewport img { object-fit: contain; }
  .scan-idle-overlay {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 1.25rem;
    color: #94a3b8;
  }
  .scan-idle-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: rgba(56, 189, 248, 0.14);
    color: #38bdf8;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    margin-bottom: 0.6rem;
  }
  .scan-toolbar .btn { font-weight: 600; }
  .plate-input-group {
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    overflow: hidden;
    background: #ffffff;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    transition: border-color .16s ease, box-shadow .16s ease;
  }
  .plate-input-group:hover {
    border-color: #94a3b8;
  }
  .plate-input-group:focus-within {
    border-color: #0284c7;
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.13);
  }
  .plate-input-tz {
    background: #f0f9ff;
    color: #0284c7;
    border-right: 1px solid #e2e8f0;
    font-weight: 700;
    font-size: 0.8rem;
    letter-spacing: 0.06em;
    padding: 0 0.85rem;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    user-select: none;
  }
  .plate-input-group input {
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    color: #0f172a;
    letter-spacing: 0.08em;
    font-size: 1.1rem;
    padding: 0.65rem 0.9rem;
  }
  .plate-input-group input::placeholder {
    color: #94a3b8;
    font-weight: 500;
  }
  .plate-clear-btn {
    border: 0 !important;
    background: transparent !important;
    color: #94a3b8;
    padding: 0 0.85rem;
    transition: color .15s ease;
  }
  .plate-clear-btn:hover { color: #ef4444; }
  .plate-input-group .btn-sky {
    border: 0 !important;
    border-radius: 0 !important;
  }
  .cat-chip {
    border: 1.5px solid #e2e8f0;
    background: #ffffff;
    color: #334155;
    border-radius: 10px;
    padding: 0.45rem 0.9rem;
    font-size: 0.84rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    transition: all .15s ease;
  }
  .cat-chip:hover { border-color: #38bdf8; color: #0284c7; background: #f0f9ff; }
  .cat-chip.active { background: #0284c7; border-color: #0284c7; color: #ffffff; box-shadow: 0 3px 8px rgba(2, 132, 199, 0.25); }
  .exit-empty-box {
    border: 1.5px dashed #cbd5e1;
    border-radius: 12px;
    background: #f8fafc;
    padding: 0.9rem 1rem;
  }
  .exit-inside-row {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #ffffff;
    transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
  }
  .exit-inside-row:hover {
    border-color: #7dd3fc;
    background: #f0f9ff;
    box-shadow: 0 2px 6px rgba(2, 132, 199, 0.08);
  }
  .sp-thin-scroll { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }
  .sp-thin-scroll::-webkit-scrollbar { width: 6px; }
  .sp-thin-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 999px; }
  @media (max-width: 575.98px) {
    .scan-hero .btn-group { width: 100%; }
    .scan-hero .btn-group .btn { flex: 1; }
    .scan-toolbar .btn { flex: 1 1 auto; }
    .plate-input-group input { font-size: 1.05rem; }
  }
</style>

<!-- Clean Executive White Header Banner -->
<div class="scan-hero mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex align-items-center flex-wrap gap-2">
      <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-upc-scan me-1 text-primary"></i>Gate Scanner</h5>
      <span id="heroModeBadge" class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle fw-semibold">
        {{ $mode === 'entry' ? 'ENTRY' : 'EXIT' }}
      </span>
      <select id="sharedLocationId" class="form-select form-select-sm bg-light text-dark fw-semibold ms-1" style="width:auto;min-width:190px;">
        @foreach($locations as $loc)
          <option value="{{ $loc->id }}">{{ $loc->name }}</option>
        @endforeach
      </select>
    </div>

    <div class="btn-group btn-group-sm" role="group" aria-label="Gate Mode Selector">
      @if($canEntry)
        <button type="button" class="btn {{ $mode === 'entry' ? 'btn-sky fw-semibold' : 'btn-outline-secondary' }} px-3 btn-gate-mode" data-mode="entry">
          <i class="bi bi-box-arrow-in-right me-1"></i>Entry Gate
        </button>
      @endif
      @if($canExit)
        <button type="button" class="btn {{ $mode === 'exit' ? 'btn-sky fw-semibold' : 'btn-outline-secondary' }} px-3 btn-gate-mode" data-mode="exit">
          <i class="bi bi-box-arrow-right me-1"></i>Exit Gate
        </button>
      @endif
    </div>
  </div>
</div>

<div class="row g-3">
  <!-- Left Column: Clean Camera & ANPR Scanner -->
  <div class="col-lg-5">
    <div class="scan-card h-100">
      <div class="scan-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
          <span class="scan-icon-box"><i class="bi bi-camera-video-fill"></i></span>
          <h6 class="fw-bold mb-0">Scanner</h6>
        </div>
        <div class="btn-group btn-group-sm" role="group" aria-label="Camera Source">
          <button type="button" class="btn btn-sky btn-cam-source" data-source="registered"><i class="bi bi-hdd-network me-1"></i>Registered</button>
          <button type="button" class="btn btn-outline-primary btn-cam-source" data-source="webcam"><i class="bi bi-webcam me-1"></i>Device Cam</button>
        </div>
      </div>

      <div class="p-3">
        <!-- Source Controls (Compact, Single Row) -->
        <div id="registeredCameraControlsBox" class="mb-2">
          <select id="registeredCameraSelect" class="form-select form-select-sm"></select>
        </div>

        <div id="webcamControlsBox" class="mb-2 d-none">
          <div class="input-group input-group-sm">
            <select id="cameraDeviceSelect" class="form-select">
              <option value="">Default Camera (1080p)</option>
            </select>
            <button type="button" class="btn btn-outline-secondary" id="btnRefreshCams" title="Refresh cameras">
              <i class="bi bi-arrow-clockwise"></i>
            </button>
          </div>
        </div>

        <!-- HTTP Phone Camera Fallback -->
        <div id="cameraSecurityNotice" class="alert alert-warning py-2 px-3 small d-none mb-2">
          <div class="fw-semibold mb-1"><i class="bi bi-shield-exclamation me-1"></i>Live camera requires HTTPS (<code id="insecureOriginText"></code>)</div>
          <button type="button" class="btn btn-sky btn-sm w-100" id="btnNativePhoneCamera">
            <i class="bi bi-camera-fill me-1"></i>Open Phone Camera &amp; Scan
          </button>
          <input type="file" id="nativePhoneCameraInput" class="d-none" accept="image/*" capture="environment">
        </div>

        <!-- Clean Camera Viewport (No Broken Image Icon) -->
        <div class="scan-viewport mb-2">
          <video id="gateVideo" class="d-none" autoplay playsinline muted></video>
          <img id="ipSnapshotPreview" class="d-none" alt="Gate Camera Frame">
          <div class="cam-reticle d-none" id="gateReticle"></div>
          <canvas id="gateCanvas" class="d-none"></canvas>

          <div id="camIdlePlaceholder" class="scan-idle-overlay">
            <span class="scan-idle-icon"><i class="bi bi-camera-video"></i></span>
            <div id="camIdleTitle" class="fw-semibold text-white small">Registered Camera Ready</div>
            <div id="camIdleSub" class="small mt-1" style="font-size:.76rem;color:#94a3b8;">Click Scan or enable Auto-Scan</div>
            <button type="button" id="btnFallbackDeviceCam" class="btn btn-sky btn-sm mt-2 px-3 d-none">
              <i class="bi bi-webcam me-1"></i>Switch to Device Cam
            </button>
          </div>
        </div>

        <!-- Compact Action Toolbar -->
        <div class="scan-toolbar d-flex flex-wrap align-items-center gap-1 mb-2">
          <button type="button" class="btn btn-sky btn-sm d-none" id="btnStartCam"><i class="bi bi-play-fill me-1"></i>Start</button>
          <button type="button" class="btn btn-outline-danger btn-sm d-none" id="btnStopCam"><i class="bi bi-stop-fill me-1"></i>Stop</button>
          <button type="button" class="btn btn-sky btn-sm" id="btnCaptureScan"><i class="bi bi-camera me-1"></i>Scan</button>
          <button type="button" class="btn btn-outline-success btn-sm" id="btnToggleAutoScan" aria-pressed="false"><i class="bi bi-broadcast me-1"></i>Auto-Scan: OFF</button>
          <label class="btn btn-outline-secondary btn-sm mb-0 ms-auto" title="Upload plate photo">
            <i class="bi bi-upload me-1"></i>Upload
            <input type="file" id="manualAnprFile" class="d-none" accept=".jpg,.jpeg,.png,.bmp">
          </label>
          <input type="checkbox" id="chkAutoScan" class="d-none">
        </div>

        <!-- Compact Status Strip -->
        <div class="scan-status-strip d-flex flex-wrap justify-content-between align-items-center gap-1 small">
          <span id="scanStatus" class="text-muted fw-semibold">Ready</span>
          <span id="anprMeta"></span>
        </div>
      </div>
    </div>
  </div>

  <!-- Right Column: Fast Entry / Exit Panel -->
  <div class="col-lg-7">
    @if($canEntry)
    <div id="panelEntry" class="scan-card h-100 {{ $mode === 'entry' ? '' : 'd-none' }}">
      <div class="scan-card-header d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
          <span class="scan-icon-box"><i class="bi bi-box-arrow-in-right"></i></span>
          <h6 class="fw-bold mb-0">Entry Gate</h6>
        </div>
        <span class="badge bg-info-subtle text-dark border border-info-subtle">ENTRY</span>
      </div>
      <div class="p-3 p-md-4">
        <div id="entryFeedback"></div>
        <form id="entryForm" enctype="multipart/form-data">
          <input type="hidden" name="location_id" id="entryLocationHidden">
          <input type="hidden" name="entry_anpr_scan_id" id="entryScanId">

          <!-- Plate Number Input (TZ Plate Style) -->
          <div class="mb-3">
            <label class="form-label small fw-bold text-uppercase text-muted mb-1" style="letter-spacing:.04em;">Vehicle Plate Number *</label>
            <div class="input-group plate-input-group">
              <span class="plate-input-tz"><i class="bi bi-upc-scan"></i>TZ</span>
              <input type="text" name="plate_number" id="entryPlateInput" class="form-control text-uppercase font-monospace fw-bold" placeholder="e.g. T 103 ABE" required>
              <button type="button" class="btn plate-clear-btn" id="btnClearEntryPlate" title="Clear plate">
                <i class="bi bi-x-circle-fill"></i>
              </button>
            </div>
          </div>

          <!-- One-Tap Vehicle Category Selector (Driven by Active Hourly Rates for Selected Branch) -->
          <div class="mb-3">
            <label class="form-label small fw-bold text-uppercase text-muted mb-2" style="letter-spacing:.04em;">Vehicle Category *</label>
            <input type="hidden" name="vehicle_category_id" id="entryCategoryInput" value="" required>
            <div class="d-flex flex-wrap gap-2" id="entryCategoryChips"></div>
            <div id="noBranchRatesAlert" class="alert alert-warning py-2 px-3 small mb-0 d-none">
              <i class="bi bi-exclamation-triangle me-1"></i>No hourly rates assigned to this branch yet. Assign rates in <strong>Rates &amp; Capacity</strong> first.
            </div>
          </div>

          <!-- Collapsible Optional Details -->
          <div class="mb-3">
            <button type="button" class="btn btn-light border btn-sm fw-semibold text-primary d-inline-flex align-items-center gap-1 rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#entryMoreDetails" aria-expanded="false">
              <i class="bi bi-sliders2"></i>Optional Details <span class="text-muted fw-normal">(Brand, Customer, Photos)</span>
            </button>
            <div class="collapse mt-2" id="entryMoreDetails">
              <div class="border rounded-3 p-3 bg-light">
                <div class="row g-2">
                  <div class="col-sm-6">
                    <label class="form-label small fw-semibold mb-1">Brand</label>
                    <select name="vehicle_brand_id" class="form-select form-select-sm">
                      <option value="">-- Select --</option>
                      @foreach($brands as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                    </select>
                  </div>
                  <div class="col-sm-6">
                    <label class="form-label small fw-semibold mb-1">Model / Color</label>
                    <input type="text" name="model" class="form-control form-control-sm" placeholder="Prado White">
                  </div>
                  <div class="col-sm-6">
                    <label class="form-label small fw-semibold mb-1">Customer Name</label>
                    <input type="text" name="customer_name" class="form-control form-control-sm">
                  </div>
                  <div class="col-sm-6">
                    <label class="form-label small fw-semibold mb-1">Customer Phone</label>
                    <input type="text" name="customer_phone" class="form-control form-control-sm" placeholder="+2557...">
                  </div>
                  <div class="col-sm-6">
                    <label class="form-label small fw-semibold mb-1">Vehicle Photo</label>
                    <input type="file" name="vehicle_photo" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.bmp">
                  </div>
                  <div class="col-sm-6">
                    <label class="form-label small fw-semibold mb-1">Plate Photo</label>
                    <input type="file" name="plate_photo" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.bmp">
                  </div>
                  @can('override capacity')
                  <div class="col-12 mt-2">
                    <label class="form-label small fw-semibold mb-1 text-warning">Capacity Override Reason</label>
                    <input type="text" name="capacity_override_reason" class="form-control form-control-sm" placeholder="Only if branch capacity is full">
                  </div>
                  @endcan
                </div>
              </div>
            </div>
          </div>

          <button type="submit" id="btnConfirmEntry" class="btn btn-sky w-100 py-2 fs-6 rounded-3 shadow-sm">
            <i class="bi bi-check-circle me-1"></i>Confirm Entry
          </button>
        </form>

        <!-- Recent Entries at This Branch -->
        <div class="border-top pt-3 mt-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="small fw-bold text-dark"><i class="bi bi-clock-history text-primary me-1"></i>Recent Parked Here</span>
            <span id="entryRecentCount" class="badge rounded-pill bg-primary-subtle text-primary">0</span>
          </div>
          <div id="entryRecentList" class="d-flex flex-column gap-2 sp-thin-scroll" style="max-height: 215px; overflow-y: auto;">
            <div class="text-center text-muted py-2 small">Loading...</div>
          </div>
        </div>
      </div>
    </div>
    @endif

    @if($canExit)
    <div id="panelExit" class="scan-card h-100 {{ $mode === 'exit' ? '' : 'd-none' }}">
      <div class="scan-card-header d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
          <span class="scan-icon-box" style="background:#fffbeb;color:#d97706;"><i class="bi bi-box-arrow-right"></i></span>
          <h6 class="fw-bold mb-0">Exit Gate</h6>
        </div>
        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">EXIT</span>
      </div>
      <div class="p-3 p-md-4">
        <label class="form-label small fw-bold text-uppercase text-muted mb-1" style="letter-spacing:.04em;">Find Vehicle to Checkout</label>
        <div class="input-group plate-input-group mb-3">
          <span class="plate-input-tz"><i class="bi bi-upc-scan"></i>TZ</span>
          <input type="text" id="exitPlateInput" class="form-control text-uppercase font-monospace fw-bold" placeholder="e.g. T 103 ABE">
          <button type="button" class="btn btn-sky px-3 px-sm-4 fw-semibold" id="btnLookupExit"><i class="bi bi-search me-1"></i>Match</button>
        </div>
        <div id="exitLookupAlert"></div>
        <div id="exitSessionPanel">
          <div class="exit-empty-box d-flex align-items-center gap-3 small">
            <span class="scan-icon-box flex-shrink-0" style="width:42px;height:42px;font-size:1.2rem;"><i class="bi bi-upc-scan"></i></span>
            <div>
              <div class="fw-bold text-dark">Ready for Checkout</div>
              <div class="text-muted">Scan a plate, enter it above, or tap <strong>Exit</strong> on any parked vehicle below.</div>
            </div>
          </div>
        </div>

        <!-- Vehicles Currently Inside (Quick Manual Exit) -->
        <div class="border-top pt-3 mt-3">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="d-flex align-items-center gap-2">
              <span class="small fw-bold text-dark"><i class="bi bi-car-front-fill text-primary me-1"></i>Vehicles Inside</span>
              <span id="exitInsideCount" class="badge rounded-pill bg-primary-subtle text-primary">0</span>
            </div>
            <div class="d-flex align-items-center gap-1 flex-grow-1 flex-sm-grow-0 justify-content-end">
              <div class="input-group input-group-sm" style="max-width: 195px;">
                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                <input type="text" id="exitInsideFilter" class="form-control" placeholder="Filter plate...">
              </div>
              <button type="button" id="btnRefreshInside" class="btn btn-sm btn-outline-secondary" title="Refresh list">
                <i class="bi bi-arrow-clockwise"></i>
              </button>
            </div>
          </div>
          <div id="exitInsideList" class="d-flex flex-column gap-2 sp-thin-scroll pe-1" style="max-height: 310px; overflow-y: auto;">
            <div class="text-center text-muted py-3 small">Loading parked vehicles...</div>
          </div>
        </div>
      </div>
    </div>
    @endif
  </div>
</div>
@endsection

@push('scripts')
<script>
(function($){
  let currentMode = '{{ $mode }}';
  let cameraSource = 'registered'; // 'registered' (default) | 'webcam'
  const registeredGateCameras = @json($registeredGateCameras ?? []);
  const branchRatesMap = @json($branchRates ?? []);
  let stream = null, timer = null, inFlight = false;
  let activeSessionId = null, exitScanId = null, lastScannedPlate = null, lastScanSnapshotUrl = null;

  function categoryIconHtml(name) {
    const cname = String(name || '').toLowerCase();
    if (cname.includes('tricycle') || cname.includes('bajaj') || cname.includes('tuk')) {
      return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M5 6a2 2 0 0 1 2-2h7.2a3 3 0 0 1 2.83 2.02L18.5 10H20a2 2 0 0 1 2 2v4a1 1 0 0 1-1 1h-1.18a3 3 0 0 1-5.64 0H9.82a3 3 0 0 1-5.64 0H3a1 1 0 0 1-1-1v-4.5A2.5 2.5 0 0 1 4.5 9H5V6zm2 0v4h8.6l-.93-2.66A1 1 0 0 0 13.73 6H7zm0 11a1.25 1.25 0 1 0 0-2.5A1.25 1.25 0 0 0 7 17zm10 0a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5z"/></svg>';
    }
    if (cname.includes('motor') || cname.includes('bike') || cname.includes('boda')) return '<i class="bi bi-scooter"></i>';
    if (cname.includes('bus')) return '<i class="bi bi-bus-front-fill"></i>';
    if (cname.includes('truck') || cname.includes('lorry')) return '<i class="bi bi-truck"></i>';
    return '<i class="bi bi-car-front-fill"></i>';
  }

  function renderBranchCategories() {
    if (!$('#entryCategoryChips').length) return;
    const locId = String($('#sharedLocationId').val() || '');
    const rates = branchRatesMap[locId] || [];
    const currentSelected = String($('#entryCategoryInput').val() || '');
    const $wrap = $('#entryCategoryChips').empty();

    if (!rates.length) {
      $('#entryCategoryInput').val('');
      $('#noBranchRatesAlert').removeClass('d-none');
      $('#btnConfirmEntry').prop('disabled', true);
      return;
    }

    $('#noBranchRatesAlert').addClass('d-none');
    $('#btnConfirmEntry').prop('disabled', false);

    let chosen = rates.find(r => String(r.category_id) === currentSelected)
      || rates.find(r => String(r.category_name).toLowerCase() === 'car')
      || rates[0];

    $('#entryCategoryInput').val(String(chosen.category_id));

    rates.forEach(r => {
      const isActive = String(r.category_id) === String(chosen.category_id);
      const rateFmt = Number(r.hourly_rate || 0).toLocaleString();
      $wrap.append(
        `<button type="button" class="cat-chip ${isActive ? 'active' : ''}" data-cat-id="${r.category_id}">`
        + categoryIconHtml(r.category_name)
        + `<span>${window.spEscapeHtml(r.category_name)}</span>`
        + `<span class="opacity-75" style="font-size:.74rem;">(${rateFmt}/hr)</span>`
        + `</button>`
      );
    });
  }

  function normalizePlate(str) {
    return (str || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  }

  function refreshRegisteredCameras() {
    const locId = Number($('#sharedLocationId').val());
    const wantedRole = currentMode === 'exit' ? 'exit_gate' : 'entry_gate';
    const label = currentMode === 'exit' ? 'Exit Gate' : 'Entry Gate';
    const matching = registeredGateCameras.filter(c => Number(c.location_id) === locId && c.camera_role === wantedRole);

    const $sel = $('#registeredCameraSelect').empty();
    if (matching.length) {
      matching.forEach(c => {
        const zone = c.zone_name ? ` (${c.zone_name})` : '';
        $sel.append(`<option value="${c.id}">${window.spEscapeHtml(c.name + zone)} — ${window.spEscapeHtml(c.stream_type_label)}</option>`);
      });
      $sel.prop('disabled', false).removeClass('d-none');
      if (cameraSource === 'registered') {
        $('#camIdleTitle').text(matching[0].name);
        $('#camIdleSub').text(`${label} camera ready — click Scan or Auto-Scan`);
        $('#btnFallbackDeviceCam').addClass('d-none');
        if (!$('#ipSnapshotPreview').attr('src')) $('#camIdlePlaceholder').removeClass('d-none');
        $('#scanStatus').text('Ready');
      }
    } else {
      $sel.addClass('d-none').prop('disabled', true);
      if (cameraSource === 'registered') {
        $('#ipSnapshotPreview').addClass('d-none').removeAttr('src');
        $('#camIdlePlaceholder').removeClass('d-none');
        $('#camIdleTitle').text(`No ${label} Camera Registered`);
        $('#camIdleSub').text('Switch to Device Cam or upload a plate photo.');
        $('#btnFallbackDeviceCam').removeClass('d-none');
        $('#scanStatus').text('No registered camera');
      }
    }
  }

  function setCameraSource(src) {
    stopAutoScan();
    cameraSource = src;
    $('.btn-cam-source').removeClass('btn-sky').addClass('btn-outline-primary');
    $(`.btn-cam-source[data-source="${src}"]`).removeClass('btn-outline-primary').addClass('btn-sky');

    const isReg = src === 'registered';
    $('#registeredCameraControlsBox').toggleClass('d-none', !isReg);
    $('#webcamControlsBox').toggleClass('d-none', isReg);
    $('#btnStartCam').toggleClass('d-none', isReg || !!stream);
    $('#btnStopCam').toggleClass('d-none', isReg || !stream);
    $('#cameraSecurityNotice').toggleClass('d-none', isReg || window.isSecureContext);

    if (isReg) {
      $('#gateVideo, #gateReticle').addClass('d-none');
      if ($('#ipSnapshotPreview').attr('src')) {
        $('#ipSnapshotPreview').removeClass('d-none');
        $('#camIdlePlaceholder').addClass('d-none');
      } else {
        $('#ipSnapshotPreview').addClass('d-none');
        $('#camIdlePlaceholder').removeClass('d-none');
      }
      refreshRegisteredCameras();
    } else {
      $('#ipSnapshotPreview').addClass('d-none');
      if (stream) {
        $('#gateVideo, #gateReticle').removeClass('d-none');
        $('#camIdlePlaceholder').addClass('d-none');
      } else {
        $('#gateVideo, #gateReticle').addClass('d-none');
        $('#camIdlePlaceholder').removeClass('d-none');
        $('#camIdleTitle').text('Device Camera');
        $('#camIdleSub').text('Click Start or Scan to activate webcam');
        $('#btnFallbackDeviceCam').addClass('d-none');
      }
      $('#scanStatus').text('Device camera ready');
    }
  }

  function loadActiveInsideVehicles() {
    if (!$('#exitInsideList').length && !$('#entryRecentList').length) return;
    const locId = $('#sharedLocationId').val();
    if (!locId) return;

    $.getJSON('{{ route("gate.exit.active") }}', { location_id: locId })
      .done(res => {
        const list = res.sessions || [];
        $('#exitInsideCount').text(list.length);
        $('#entryRecentCount').text(list.length);

        if ($('#entryRecentList').length) {
          if (!list.length) {
            $('#entryRecentList').html('<div class="text-center text-muted py-2 small">No active vehicles parked at this branch yet.</div>');
          } else {
            const recentHtml = list.slice(0, 3).map(item => `
              <div class="exit-inside-row d-flex justify-content-between align-items-center gap-2 py-2 px-3">
                <div class="d-flex align-items-center gap-2">
                  <span class="plate-badge" style="font-size:.8rem;">${window.spEscapeHtml(item.plate_number)}</span>
                  <div class="small lh-sm">
                    <div class="fw-semibold text-dark">${window.spEscapeHtml(item.category_name)}</div>
                    <div class="text-muted" style="font-size:.73rem;">${window.spEscapeHtml(item.entry_time_short)} &bull; ${window.spEscapeHtml(item.ticket_number)}</div>
                  </div>
                </div>
                <span class="badge rounded-pill bg-info-subtle text-dark">ACTIVE</span>
              </div>
            `).join('');
            $('#entryRecentList').html(recentHtml);
          }
        }

        if ($('#exitInsideList').length) {
          if (!list.length) {
            $('#exitInsideList').html('<div class="text-center text-muted py-3 small">No vehicles currently inside this branch.</div>');
            return;
          }
          const rows = list.map(item => `
            <div class="exit-inside-row d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3"
                 data-search="${window.spEscapeHtml((item.plate_number + ' ' + item.ticket_number + ' ' + item.category_name).toLowerCase())}">
              <div class="d-flex align-items-center gap-2">
                <span class="plate-badge" style="font-size:.82rem;">${window.spEscapeHtml(item.plate_number)}</span>
                <div class="small lh-sm">
                  <div class="fw-semibold text-dark">${window.spEscapeHtml(item.category_name)}</div>
                  <div class="text-muted" style="font-size:.74rem;">${window.spEscapeHtml(item.entry_time_short)} &bull; ${window.spEscapeHtml(item.ticket_number)}</div>
                </div>
              </div>
              <div class="d-inline-flex align-items-center gap-1 ms-auto">
                <button type="button" class="btn-copy-plate" data-plate="${window.spEscapeHtml(item.plate_number)}" title="Copy plate number">
                  <i class="bi bi-clipboard"></i>
                </button>
                <button type="button" class="btn btn-sm btn-sky py-1 px-3 btn-quick-exit" data-plate="${window.spEscapeHtml(item.plate_number)}" title="Load plate for exit">
                  <i class="bi bi-box-arrow-right me-1"></i>Exit
                </button>
              </div>
            </div>
          `).join('');
          $('#exitInsideList').html(rows);
          applyInsideFilter();
        }
      })
      .fail(() => {
        $('#exitInsideList').html('<div class="text-center text-muted py-3 small">Could not load vehicles inside.</div>');
        $('#entryRecentList').html('');
      });
  }

  function applyInsideFilter() {
    const q = ($('#exitInsideFilter').val() || '').trim().toLowerCase();
    $('#exitInsideList .exit-inside-row').each(function () {
      const hay = String($(this).data('search') || '');
      $(this).toggleClass('d-none', !!q && !hay.includes(q));
    });
  }

  function syncLocation() {
    $('#entryLocationHidden').val($('#sharedLocationId').val());
    renderBranchCategories();
    refreshRegisteredCameras();
    loadActiveInsideVehicles();
  }
  syncLocation();
  $('#sharedLocationId').on('change', syncLocation);
  $('#btnFallbackDeviceCam').on('click', () => setCameraSource('webcam'));

  function refreshCameraDevices() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    navigator.mediaDevices.enumerateDevices().then(devices => {
      const cams = devices.filter(d => d.kind === 'videoinput');
      const $sel = $('#cameraDeviceSelect');
      const prev = $sel.val();
      $sel.empty();
      if (!cams.length) {
        $sel.append('<option value="">No USB/built-in camera found</option>');
        return;
      }
      cams.forEach((cam, idx) => {
        const label = cam.label || ('Camera ' + (idx + 1));
        $sel.append(`<option value="${cam.deviceId}">${label}</option>`);
      });
      if (prev && cams.some(c => c.deviceId === prev)) $sel.val(prev);
    }).catch(() => {});
  }
  refreshCameraDevices();
  $('#btnRefreshCams').on('click', refreshCameraDevices);

  // Switch between Registered Gate Camera (default) and Device Built-in / USB Camera
  $('.btn-cam-source').on('click', function(){
    const src = $(this).data('source');
    if (src === cameraSource) return;
    setCameraSource(src);
  });

  function syncAutoScanUi(isOn) {
    $('#chkAutoScan').prop('checked', isOn);
    const $btn = $('#btnToggleAutoScan');
    $btn.attr('aria-pressed', isOn ? 'true' : 'false');
    if (isOn) {
      $btn.removeClass('btn-outline-success').addClass('btn-success')
        .html('<i class="bi bi-broadcast-pin me-1"></i>Auto-Scan: ON');
    } else {
      $btn.removeClass('btn-success').addClass('btn-outline-success')
        .html('<i class="bi bi-broadcast me-1"></i>Auto-Scan: OFF');
    }
  }

  function stopAutoScan() {
    clearTimeout(timer);
    syncAutoScanUi(false);
  }

  // Switch cleanly between Entry Gate and Exit Gate while keeping camera live
  $('.btn-gate-mode').on('click', function(){
    const mode = $(this).data('mode');
    if (mode === currentMode) return;
    currentMode = mode;

    $('.btn-gate-mode').removeClass('btn-sky fw-semibold').addClass('btn-outline-secondary');
    $(this).removeClass('btn-outline-secondary').addClass('btn-sky fw-semibold');
    $('#heroModeBadge').text(mode === 'entry' ? 'ENTRY' : 'EXIT');

    $('#panelEntry').toggleClass('d-none', mode !== 'entry');
    $('#panelExit').toggleClass('d-none', mode !== 'exit');
    refreshRegisteredCameras();
    if (mode === 'exit') loadActiveInsideVehicles();
    $('#gateReticle').css('border-color', '#38bdf8');
    if (cameraSource !== 'registered') {
      $('#scanStatus').text('Switched to ' + (mode === 'entry' ? 'Entry Gate' : 'Exit Gate'));
    }
  });

  // Render matched exit session
  function renderExitSession(s, b) {
    activeSessionId = s.id;
    const isPaid = s.payment_status === 'paid';
    const sessionPlate = s.vehicle.plate_number_raw || '';
    const scannedMatches = lastScannedPlate && normalizePlate(lastScannedPlate) === normalizePlate(sessionPlate);

    const matchBanner = scannedMatches
      ? `<div class="alert alert-success py-2 mb-3 d-flex align-items-center justify-content-between">
           <div><i class="bi bi-check-circle-fill me-2"></i><strong>EXIT PLATE MATCH CONFIRMED:</strong> Scanned <code>${lastScannedPlate}</code> matches <strong>${s.ticket_number}</strong>.</div>
           <span class="badge bg-success">EXACT MATCH</span>
         </div>`
      : `<div class="alert alert-info py-2 mb-3">
           <i class="bi bi-info-circle-fill me-2"></i>Active session <strong>${s.ticket_number}</strong> loaded for <strong>${sessionPlate}</strong>. Verify vehicle identity before checkout.
         </div>`;

    const entryImgPath = (s.photos && s.photos.length && s.photos[0].file_path)
      ? ('/storage/' + s.photos[0].file_path)
      : (s.entry_scan && s.entry_scan.snapshot_path ? ('/storage/' + s.entry_scan.snapshot_path) : null);

    let photosHtml = '';
    if (entryImgPath || lastScanSnapshotUrl) {
      photosHtml = `
        <div class="row g-2 mb-3">
          ${entryImgPath ? `<div class="col-6"><div class="small text-muted fw-semibold mb-1">Entry Photo / Snapshot</div><img src="${entryImgPath}" class="img-fluid rounded border" style="max-height:130px;object-fit:cover;width:100%;"></div>` : ''}
          ${lastScanSnapshotUrl ? `<div class="col-6"><div class="small text-muted fw-semibold mb-1">Exit ANPR Scan</div><img src="${lastScanSnapshotUrl}" class="img-fluid rounded border" style="max-height:130px;object-fit:cover;width:100%;"></div>` : ''}
        </div>`;
    }

    $('#exitSessionPanel').html(`
      ${matchBanner}
      ${photosHtml}
      <div class="border rounded-3 p-3 mb-3 bg-white shadow-sm">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-2 border-bottom">
          <span class="plate-badge">${window.spEscapeHtml(sessionPlate)}</span>
          <span class="badge rounded-pill px-3 py-2 ${isPaid ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'}">
            <i class="bi ${isPaid ? 'bi-check-circle-fill' : 'bi-clock-fill'} me-1"></i>${s.payment_status.toUpperCase()}
          </span>
        </div>
        <div class="row small g-2 mb-3">
          <div class="col-6">
            <div class="text-muted" style="font-size:.73rem;">TICKET</div>
            <div class="fw-bold font-monospace text-dark">${window.spEscapeHtml(s.ticket_number)}</div>
          </div>
          <div class="col-6">
            <div class="text-muted" style="font-size:.73rem;">CATEGORY</div>
            <div class="fw-bold text-dark">${window.spEscapeHtml(s.category.name)}</div>
          </div>
          <div class="col-6">
            <div class="text-muted" style="font-size:.73rem;">ENTRY TIME</div>
            <div class="fw-semibold text-dark">${s.entry_time ? new Date(s.entry_time).toLocaleString() : '-'}</div>
          </div>
          <div class="col-6">
            <div class="text-muted" style="font-size:.73rem;">LOCKED RATE</div>
            <div class="fw-semibold text-dark">${Number(b.entry_hourly_rate).toLocaleString()} TZS/hr</div>
          </div>
          <div class="col-12">
            <div class="text-muted" style="font-size:.73rem;">PARKING DURATION</div>
            <div class="fw-semibold text-dark">${window.spEscapeHtml(b.duration_formatted || (b.duration_minutes + ' min'))} &rarr; <span class="text-primary">${b.billable_hours} billable hour${b.billable_hours > 1 ? 's' : ''}</span></div>
          </div>
        </div>
        <div class="d-flex justify-content-between align-items-center rounded-3 px-3 py-2" style="background:#f0f9ff;border:1px solid #bae6fd;">
          <span class="small fw-bold text-uppercase text-muted">Amount Due</span>
          <span class="fs-4 fw-extrabold text-primary mb-0">${Number(b.total_amount).toLocaleString()} <span class="fs-6 fw-semibold">TZS</span></span>
        </div>
      </div>
      <div id="exitActionAlert"></div>
      <div class="row g-2 mb-3 ${isPaid ? 'd-none' : ''}">
        <div class="col-12 col-sm-6">
          <label class="form-label small fw-semibold text-muted mb-1"><i class="bi bi-cash-coin text-success me-1"></i>Cash Payment (TZS)</label>
          <div class="input-group input-group-sm">
            <input type="number" id="cashTendered" class="form-control fw-semibold" value="${b.total_amount}" placeholder="Cash collected">
            <button type="button" class="btn btn-success fw-semibold px-3" id="btnPayCash">Record Cash</button>
          </div>
        </div>
        <div class="col-12 col-sm-6">
          <label class="form-label small fw-semibold text-muted mb-1"><i class="bi bi-phone text-primary me-1"></i>Mobile Money (Snippe)</label>
          <div class="input-group input-group-sm">
            <input type="text" id="momoPhone" class="form-control" placeholder="+2557...">
            <button type="button" class="btn btn-outline-primary fw-semibold px-3" id="btnPaySnippe">Send</button>
          </div>
        </div>
      </div>
      <button type="button" class="btn btn-sky w-100 py-2 fw-semibold rounded-3" id="btnCompleteCheckout" ${isPaid ? '' : 'disabled'}>
        <i class="bi bi-check2-all me-1"></i>Complete Checkout &amp; Issue Receipt
      </button>
    `);
  }

  function lookupExit(fromAutoScan) {
    const plate = ($('#exitPlateInput').val() || '').trim();
    if (!plate) return;
    $.getJSON('{{ route("gate.exit.lookup") }}', { location_id: $('#sharedLocationId').val(), plate_number: plate })
      .done(res => {
        $('#exitLookupAlert').empty();
        $('#gateReticle').css('border-color', '#22c55e');
        if (fromAutoScan) {
          stopAutoScan();
          $('#scanStatus').text('Matched active session! Auto-Scan paused.');
        }
        renderExitSession(res.session, res.billing);
      })
      .fail(xhr => {
        const msg = (xhr.responseJSON && xhr.responseJSON.error) || 'No active session found for this plate.';
        $('#exitLookupAlert').html(`<div class="alert alert-warning py-2 small mb-2"><i class="bi bi-exclamation-triangle me-1"></i>${msg}</div>`);
        $('#gateReticle').css('border-color', '#f59e0b');
      });
  }

  function handleScanSuccess(s, fromAutoScan) {
    const badge = s.verification_status === 'needs_review'
      ? '<span class="badge bg-warning text-dark">Verify OCR</span>'
      : '<span class="badge bg-success">High Confidence</span>';
    $('#anprMeta').html(`OCR (${currentMode.toUpperCase()}): <strong>${s.raw_ocr_text || 'Not Detected'}</strong> (${s.confidence ?? '-'}%) ${badge}`);

    if (cameraSource === 'registered' && s.snapshot_path) {
      $('#ipSnapshotPreview').attr('src', '/storage/' + s.snapshot_path).removeClass('d-none');
      $('#camIdlePlaceholder').addClass('d-none');
    }

    if (currentMode === 'entry') {
      $('#entryScanId').val(s.id);
      if (s.raw_ocr_text) {
        $('#entryPlateInput').val(s.raw_ocr_text);
        $('#gateReticle').css('border-color', '#22c55e');
        $('#scanStatus').text('Detected: ' + s.raw_ocr_text);
      } else {
        $('#scanStatus').text('No plate detected');
      }
    } else {
      exitScanId = s.id;
      lastScanSnapshotUrl = s.snapshot_path ? ('/storage/' + s.snapshot_path) : null;
      if (s.raw_ocr_text) {
        lastScannedPlate = s.raw_ocr_text;
        $('#exitPlateInput').val(s.raw_ocr_text);
        $('#scanStatus').text('Scanned: ' + s.raw_ocr_text + ' — checking match...');
        lookupExit(fromAutoScan);
      } else {
        $('#scanStatus').text('No plate detected');
      }
    }
  }

  // Scan from Registered Entry / Exit Gate Camera (server resolves RTSP/HTTP URL securely)
  function scanFromRegisteredCamera(fromAutoScan) {
    if (inFlight) return;
    const cameraId = ($('#registeredCameraSelect').val() || '').trim();
    if (!cameraId) {
      if (fromAutoScan) stopAutoScan();
      $('#scanStatus').text('No registered camera selected — switch to Device Cam');
      return;
    }
    inFlight = true;
    $('#scanStatus').text('Capturing registered gate camera (' + currentMode.toUpperCase() + ')...');
    $.ajax({
      url: '{{ route("gate.anpr.stream") }}',
      type: 'POST',
      data: {
        camera_id: cameraId,
        location_id: $('#sharedLocationId').val(),
        gate_type: currentMode
      },
      success: res => handleScanSuccess(res.scan, fromAutoScan),
      error: xhr => {
        const err = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || ('HTTP ' + xhr.status);
        $('#scanStatus').text('Camera error: ' + err);
      },
      complete: () => {
        inFlight = false;
        if ($('#chkAutoScan').is(':checked') && cameraSource === 'registered') {
          timer = setTimeout(() => scanFromRegisteredCamera(true), 2200);
        }
      }
    });
  }

  // Shared ANPR scan sender (webcam / uploaded image)
  function sendFrame(blob, fromAutoScan) {
    if (inFlight) return;
    inFlight = true;
    $('#scanStatus').text('Scanning (' + currentMode.toUpperCase() + ')...');
    const fd = new FormData();
    fd.append('image', blob, currentMode + '.jpg');
    fd.append('location_id', $('#sharedLocationId').val());
    fd.append('gate_type', currentMode);

    $.ajax({
      url: '{{ route("gate.anpr") }}',
      type: 'POST',
      data: fd,
      processData: false,
      contentType: false,
      success: res => handleScanSuccess(res.scan, fromAutoScan),
      error: function(xhr) {
        const err = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || ('HTTP ' + xhr.status);
        $('#scanStatus').text('ANPR error: ' + err);
      },
      complete: function() {
        inFlight = false;
        if ($('#chkAutoScan').is(':checked') && cameraSource === 'webcam') {
          timer = setTimeout(() => captureFromVideo(true), 1800);
        }
      }
    });
  }

  function captureFromVideo(fromAutoScan) {
    const v = document.getElementById('gateVideo'), c = document.getElementById('gateCanvas');
    if (!v.videoWidth) {
      if (fromAutoScan) $('#scanStatus').text('Start camera first to auto-scan');
      return;
    }
    const sw = Math.round(v.videoWidth * 0.68), sh = Math.round(v.videoHeight * 0.50);
    const sx = Math.round((v.videoWidth - sw) / 2), sy = Math.round((v.videoHeight - sh) / 2);
    c.width = Math.min(sw, 960); c.height = Math.round(sh * (c.width / sw));
    c.getContext('2d').drawImage(v, sx, sy, sw, sh, 0, 0, c.width, c.height);
    c.toBlob(b => b && sendFrame(b, fromAutoScan), 'image/jpeg', 0.88);
  }

  function showInsecureHttpFallback() {
    $('#insecureOriginText').text(window.location.origin);
    $('#cameraSecurityNotice').removeClass('d-none');
    $('#scanStatus').text('Live stream blocked on HTTP — use Phone Camera button or HTTPS');
  }

  // Detect non-secure LAN HTTP context on load (e.g., http://192.168.x.x:8000)
  if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
    showInsecureHttpFallback();
  }

  $('#btnNativePhoneCamera').on('click', function(){
    $('#nativePhoneCameraInput').val('').trigger('click');
  });
  $('#nativePhoneCameraInput').on('change', function(){
    const f = this.files && this.files[0];
    if (f) sendFrame(f, false);
  });

  function startCamera(onReady, forceRestart) {
    if (stream && !forceRestart) {
      if (typeof onReady === 'function') onReady();
      return;
    }
    if (stream && forceRestart) {
      stream.getTracks().forEach(t => t.stop());
      stream = null;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      syncAutoScanUi(false);
      showInsecureHttpFallback();
      return;
    }
    const selectedDeviceId = $('#cameraDeviceSelect').val();
    const videoConstraints = selectedDeviceId
      ? { deviceId: { exact: selectedDeviceId }, width: { ideal: 1920 }, height: { ideal: 1080 } }
      : { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } };

    $('#scanStatus').text('Requesting camera permission...');
    navigator.mediaDevices.getUserMedia({ video: videoConstraints, audio: false }).then(s => {
      stream = s;
      $('#cameraSecurityNotice').addClass('d-none');
      const v = document.getElementById('gateVideo');
      v.srcObject = s;
      $('#camIdlePlaceholder').addClass('d-none');
      $('#gateVideo, #gateReticle').removeClass('d-none');
      $('#btnStartCam').addClass('d-none');
      $('#btnStopCam').removeClass('d-none');
      $('#gateReticle').css('border-color', '#38bdf8');
      $('#scanStatus').text('Camera active');
      refreshCameraDevices();
      const fireReady = () => {
        if (typeof onReady === 'function') onReady();
        else if ($('#chkAutoScan').is(':checked')) timer = setTimeout(() => captureFromVideo(true), 800);
      };
      if (v.readyState >= 2) {
        fireReady();
      } else {
        v.onloadeddata = () => { v.onloadeddata = null; fireReady(); };
      }
    }).catch(e => {
      syncAutoScanUi(false);
      if (e.name === 'NotAllowedError' || e.name === 'PermissionDeniedError') {
        $('#scanStatus').text('Camera permission blocked — allow Camera in browser site settings');
        alert('Camera permission is blocked for this site. Click the site settings/lock icon in your browser address bar, set Camera to Allow, and try again.');
      } else {
        $('#scanStatus').text('Camera error: ' + e.message);
        alert('Camera error: ' + e.message);
      }
    });
  }

  $('#cameraDeviceSelect').on('change', function(){
    if (stream && cameraSource === 'webcam') startCamera(null, true);
  });

  $('#btnStartCam').on('click', () => startCamera());

  $('#btnStopCam').on('click', function(){
    stopAutoScan();
    if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
    document.getElementById('gateVideo').srcObject = null;
    $('#btnStopCam').addClass('d-none');
    $('#btnStartCam').removeClass('d-none');
    $('#gateVideo, #gateReticle').addClass('d-none');
    $('#camIdlePlaceholder').removeClass('d-none');
    $('#scanStatus').text('Camera stopped');
  });

  $('#btnCaptureScan').on('click', function(){
    if (cameraSource === 'registered') {
      scanFromRegisteredCamera(false);
      return;
    }
    if (!stream) startCamera(() => setTimeout(() => captureFromVideo(false), 400));
    else captureFromVideo(false);
  });

  function setAutoScan(enabled) {
    clearTimeout(timer);
    syncAutoScanUi(enabled);
    if (enabled) {
      if (cameraSource === 'registered') {
        scanFromRegisteredCamera(true);
      } else if (!stream) {
        startCamera(() => setTimeout(() => captureFromVideo(true), 600));
      } else {
        captureFromVideo(true);
      }
    } else {
      $('#scanStatus').text(stream || cameraSource === 'registered' ? 'Auto-Scan paused' : 'Ready');
    }
  }

  $('#btnToggleAutoScan').on('click', function(){
    setAutoScan(!$('#chkAutoScan').is(':checked'));
  });

  $('#chkAutoScan').on('change', function(){
    setAutoScan(this.checked);
  });
  $('#manualAnprFile').on('change', function(){
    const f = this.files && this.files[0];
    if (f) {
      sendFrame(f, false);
      this.value = '';
    }
  });

  // Entry Category Chips & Clear Plate Button
  $(document).on('click', '.cat-chip', function () {
    const id = $(this).data('cat-id');
    $('#entryCategoryInput').val(String(id));
    $('.cat-chip').removeClass('active');
    $(this).addClass('active');
  });
  $('#btnClearEntryPlate').on('click', function () {
    $('#entryPlateInput').val('').trigger('focus');
  });

  // Entry Submit
  $('#entryForm').on('submit', function(e){
    e.preventDefault();
    syncLocation();
    const fd = new FormData(this);
    $.ajax({
      url: '{{ route("gate.entry.store") }}', type: 'POST', data: fd, processData: false, contentType: false,
      success: function(res) {
        $('#entryFeedback').empty();
        window.spSwalSuccess(
          '',
          'Vehicle Checked In',
          `Session <strong>${res.session.ticket_number}</strong> started for <strong>${res.session.vehicle.plate_number_raw}</strong>.<br>Locked rate: <strong>${Number(res.session.entry_hourly_rate).toLocaleString()} TZS/hr</strong>`
        );
        const keptCat = $('#entryCategoryInput').val();
        $('#entryForm')[0].reset();
        $('#entryCategoryInput').val(keptCat);
        syncLocation(); $('#entryScanId').val(''); $('#anprMeta').empty();
      },
      error: function(xhr) {
        const msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) || 'Entry failed.';
        $('#entryFeedback').html(`<div class="alert alert-danger py-2">${msg}</div>`);
      }
    });
  });

  // Exit Actions
  $('#btnLookupExit').on('click', () => lookupExit(false));
  $('#exitPlateInput').on('keypress', function(e){ if (e.which === 13) lookupExit(false); });
  $('#exitInsideFilter').on('input', applyInsideFilter);
  $('#btnRefreshInside').on('click', loadActiveInsideVehicles);
  $(document).on('click', '.btn-quick-exit', function () {
    const plate = String($(this).data('plate') || '').trim();
    if (!plate) return;
    lastScannedPlate = null;
    exitScanId = null;
    lastScanSnapshotUrl = null;
    $('#exitPlateInput').val(plate).focus();
    lookupExit(false);
  });

  $(document).on('click', '#btnPayCash', function(){
    $.post(`/gate/exit/${activeSessionId}/pay-cash`, { amount_tendered: $('#cashTendered').val() })
      .done(() => {
        window.spSwalSuccess('Cash payment recorded successfully.', 'Payment Recorded');
        lookupExit(false);
      })
      .fail(xhr => $('#exitActionAlert').html(`<div class="alert alert-danger py-2 small">${xhr.responseJSON?.message || 'Cash error'}</div>`));
  });

  $(document).on('click', '#btnPaySnippe', function(){
    $.post(`/gate/exit/${activeSessionId}/pay-snippe`, { phone_number: $('#momoPhone').val() })
      .done(res => $('#exitActionAlert').html(`<div class="alert alert-info py-2 small">Snippe payment initiated (Ref: <strong>${res.transaction.external_reference}</strong>). Awaiting webhook verification.</div>`))
      .fail(xhr => $('#exitActionAlert').html(`<div class="alert alert-danger py-2 small">${xhr.responseJSON?.message || 'Snippe error'}</div>`));
  });

  $(document).on('click', '#btnCompleteCheckout', function(){
    $.post(`/gate/exit/${activeSessionId}/checkout`, { exit_anpr_scan_id: exitScanId })
      .done(res => {
        const pdfLink = res.receipt ? `<div class="mt-2"><a class="btn btn-sm btn-outline-primary" href="/receipts/${res.receipt.id}/pdf"><i class="bi bi-file-earmark-pdf me-1"></i>Download Receipt PDF</a></div>` : '';
        $('#exitSessionPanel').html(`
          <div class="exit-empty-box d-flex flex-wrap align-items-center justify-content-between gap-2 small">
            <div class="d-flex align-items-center gap-3">
              <span class="scan-icon-box flex-shrink-0" style="width:42px;height:42px;font-size:1.2rem;"><i class="bi bi-check2-circle"></i></span>
              <div>
                <div class="fw-bold text-dark">Checkout Completed</div>
                <div class="text-muted">Ready for the next vehicle.</div>
              </div>
            </div>
            ${pdfLink}
          </div>
        `);
        window.spSwalSuccess('', 'Checkout Completed', `Vehicle checked out successfully!${pdfLink}`);
        $('#exitPlateInput').val(''); $('#anprMeta').empty(); lastScannedPlate = null; exitScanId = null;
        loadActiveInsideVehicles();
      })
      .fail(xhr => $('#exitActionAlert').html(`<div class="alert alert-danger py-2 small">${xhr.responseJSON?.message || 'Checkout blocked'}</div>`));
  });
})(jQuery);
</script>
@endpush
