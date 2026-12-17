@extends('layouts.app')
@section('title', 'Gate Scanner')
@section('content')
<style>
  .scan-hero {
    background-color: #0284c7;
    color: #ffffff;
    border-radius: 12px;
    padding: 0.9rem 1.3rem;
    box-shadow: 0 4px 12px rgba(2, 132, 199, 0.14);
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
    padding: 0.5rem 0.8rem;
  }
</style>

<!-- Compact Solid Sky-Blue Header Banner -->
<div class="scan-hero mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex align-items-center flex-wrap gap-2">
      <h5 class="fw-bold mb-0"><i class="bi bi-upc-scan me-1"></i>Gate Scanner</h5>
      <span id="heroModeBadge" class="badge bg-white bg-opacity-25 text-white fw-semibold">
        {{ $mode === 'entry' ? 'ENTRY' : 'EXIT' }}
      </span>
      <select id="sharedLocationId" class="form-select form-select-sm bg-white text-dark fw-semibold border-0 ms-1" style="width:auto;min-width:190px;">
        @foreach($locations as $loc)
          <option value="{{ $loc->id }}">{{ $loc->name }}</option>
        @endforeach
      </select>
    </div>

    <div class="btn-group btn-group-sm" role="group" aria-label="Gate Mode Selector">
      @if($canEntry)
        <button type="button" class="btn {{ $mode === 'entry' ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }} px-3 btn-gate-mode" data-mode="entry">
          <i class="bi bi-box-arrow-in-right me-1"></i>Entry Gate
        </button>
      @endif
      @if($canExit)
        <button type="button" class="btn {{ $mode === 'exit' ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }} px-3 btn-gate-mode" data-mode="exit">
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
        <div class="btn-group btn-group-sm" role="group">
          <button type="button" class="btn btn-sky btn-cam-source" data-source="webcam">USB / Cam</button>
          <button type="button" class="btn btn-outline-primary btn-cam-source" data-source="ip">IP / CCTV</button>
        </div>
      </div>

      <div class="p-3">
        <!-- Action Toolbar -->
        <div class="d-flex flex-wrap gap-1 mb-2">
          <button type="button" class="btn btn-sky btn-sm" id="btnStartCam"><i class="bi bi-camera-video me-1"></i>Start</button>
          <button type="button" class="btn btn-outline-danger btn-sm d-none" id="btnStopCam"><i class="bi bi-stop-circle me-1"></i>Stop</button>
          <button type="button" class="btn btn-outline-success btn-sm" id="btnToggleAutoScan" aria-pressed="false"><i class="bi bi-broadcast me-1"></i>Auto-Scan: OFF</button>
          <button type="button" class="btn btn-outline-primary btn-sm" id="btnCaptureScan"><i class="bi bi-camera me-1"></i>Scan</button>
          <input type="checkbox" id="chkAutoScan" class="d-none">
        </div>

        <!-- USB / Webcam Selector -->
        <div id="webcamControlsBox" class="mb-2">
          <div class="input-group input-group-sm">
            <select id="cameraDeviceSelect" class="form-select">
              <option value="">Default Camera (1080p)</option>
            </select>
            <button type="button" class="btn btn-outline-secondary" id="btnRefreshCams" title="Refresh cameras">
              <i class="bi bi-arrow-clockwise"></i>
            </button>
          </div>
        </div>

        <!-- External IP / CCTV URL -->
        <div id="ipCameraControlsBox" class="mb-2 d-none">
          <input type="text" id="ipCameraUrlInput" class="form-control form-control-sm font-monospace"
                 placeholder="rtsp://user:pass@ip:554/stream1 or http://ip/shot.jpg">
        </div>

        <!-- HTTP Phone Camera Fallback -->
        <div id="cameraSecurityNotice" class="alert alert-warning py-2 px-3 small d-none mb-2">
          <div class="fw-semibold mb-1"><i class="bi bi-shield-exclamation me-1"></i>Live camera requires HTTPS (<code id="insecureOriginText"></code>)</div>
          <button type="button" class="btn btn-sky btn-sm w-100" id="btnNativePhoneCamera">
            <i class="bi bi-camera-fill me-1"></i>Open Phone Camera &amp; Scan
          </button>
          <input type="file" id="nativePhoneCameraInput" class="d-none" accept="image/*" capture="environment">
        </div>

        <!-- Camera Viewport -->
        <div class="cam-box mb-2">
          <video id="gateVideo" autoplay playsinline muted></video>
          <img id="ipSnapshotPreview" class="d-none w-100 h-100" style="object-fit:contain;background:#0f172a;" alt="CCTV Snapshot">
          <div class="cam-reticle" id="gateReticle"></div>
          <canvas id="gateCanvas" class="d-none"></canvas>
        </div>

        <!-- Compact Status & Upload Row -->
        <div class="scan-status-strip d-flex justify-content-between align-items-center small mb-2">
          <span id="scanStatus" class="text-muted fw-semibold">Ready</span>
          <span id="anprMeta"></span>
        </div>

        <div class="input-group input-group-sm">
          <input type="file" id="manualAnprFile" class="form-control" accept=".jpg,.jpeg,.png,.bmp">
          <button type="button" class="btn btn-outline-primary" id="btnUploadAnpr"><i class="bi bi-upload me-1"></i>Scan File</button>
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

          <!-- Essential 2 Fields -->
          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Plate Number *</label>
              <input type="text" name="plate_number" id="entryPlateInput" class="form-control form-control-lg text-uppercase font-monospace fw-bold" style="background:#fefce8;border-color:#cbd5e1;" placeholder="T 103 ABE" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Vehicle Category *</label>
              <select name="vehicle_category_id" class="form-select form-select-lg" required>
                @foreach($categories as $cat)
                  <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
              </select>
            </div>
          </div>

          <!-- Collapsible Optional Details -->
          <div class="mb-3">
            <a class="small fw-semibold text-decoration-none text-primary d-inline-flex align-items-center gap-1" data-bs-toggle="collapse" href="#entryMoreDetails" role="button" aria-expanded="false">
              <i class="bi bi-sliders2"></i>More Details (Brand, Customer, Photos)
            </a>
            <div class="collapse mt-2" id="entryMoreDetails">
              <div class="border rounded-3 p-3 bg-light">
                <div class="row g-2">
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Brand</label>
                    <select name="vehicle_brand_id" class="form-select form-select-sm">
                      <option value="">-- Select --</option>
                      @foreach($brands as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                    </select>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Model / Color</label>
                    <input type="text" name="model" class="form-control form-control-sm" placeholder="Prado White">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Customer Name</label>
                    <input type="text" name="customer_name" class="form-control form-control-sm">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Customer Phone</label>
                    <input type="text" name="customer_phone" class="form-control form-control-sm" placeholder="+2557...">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Vehicle Photo</label>
                    <input type="file" name="vehicle_photo" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.bmp">
                  </div>
                  <div class="col-md-6">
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

          <button type="submit" class="btn btn-sky w-100 py-2 fs-6">
            <i class="bi bi-check-circle me-1"></i>Confirm Entry
          </button>
        </form>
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
        <div class="input-group input-group-lg mb-3">
          <input type="text" id="exitPlateInput" class="form-control text-uppercase font-monospace fw-bold" style="background:#fefce8;" placeholder="T 103 ABE">
          <button type="button" class="btn btn-sky px-4" id="btnLookupExit"><i class="bi bi-search me-1"></i>Match</button>
        </div>
        <div id="exitLookupAlert"></div>
        <div id="exitSessionPanel" class="text-center text-muted py-4 small">
          <i class="bi bi-upc-scan fs-2 text-primary opacity-50 d-block mb-2"></i>
          Scan or enter a plate to check match &amp; checkout.
        </div>

        <!-- Vehicles Currently Inside (Quick Manual Exit) -->
        <div class="border-top pt-3 mt-3">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="d-flex align-items-center gap-2">
              <span class="small fw-bold text-dark"><i class="bi bi-car-front-fill text-primary me-1"></i>Vehicles Inside</span>
              <span id="exitInsideCount" class="badge rounded-pill bg-primary-subtle text-primary">0</span>
            </div>
            <div class="d-flex align-items-center gap-1">
              <input type="text" id="exitInsideFilter" class="form-control form-control-sm" style="width: 150px;" placeholder="Filter plate...">
              <button type="button" id="btnRefreshInside" class="btn btn-sm btn-outline-secondary" title="Refresh list">
                <i class="bi bi-arrow-clockwise"></i>
              </button>
            </div>
          </div>
          <div id="exitInsideList" style="max-height: 260px; overflow-y: auto;">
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
  let cameraSource = 'webcam'; // 'webcam' | 'ip'
  let stream = null, timer = null, inFlight = false;
  let activeSessionId = null, exitScanId = null, lastScannedPlate = null, lastScanSnapshotUrl = null;

  function normalizePlate(str) {
    return (str || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  }

  function loadSavedIpUrl() {
    const locId = $('#sharedLocationId').val();
    const saved = localStorage.getItem('smartpark_ip_cam_' + locId) || '';
    $('#ipCameraUrlInput').val(saved);
  }

  function loadActiveInsideVehicles() {
    if (!$('#exitInsideList').length) return;
    const locId = $('#sharedLocationId').val();
    if (!locId) return;

    $.getJSON('{{ route("gate.exit.active") }}', { location_id: locId })
      .done(res => {
        const list = res.sessions || [];
        $('#exitInsideCount').text(list.length);
        if (!list.length) {
          $('#exitInsideList').html('<div class="text-center text-muted py-3 small">No vehicles currently inside this branch.</div>');
          return;
        }
        const rows = list.map(item => `
          <div class="exit-inside-row d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-2 border-bottom"
               data-search="${(item.plate_number + ' ' + item.ticket_number + ' ' + item.category_name).toLowerCase()}">
            <div class="d-flex align-items-center gap-2">
              <span class="plate-badge" style="font-size:.82rem;">${item.plate_number}</span>
              <div class="small lh-sm">
                <div class="fw-semibold text-dark">${item.category_name}</div>
                <div class="text-muted" style="font-size:.74rem;">${item.entry_time_short} &bull; ${item.ticket_number}</div>
              </div>
            </div>
            <div class="d-inline-flex align-items-center gap-1">
              <button type="button" class="btn-copy-plate" data-plate="${item.plate_number}" title="Copy plate number">
                <i class="bi bi-clipboard"></i>
              </button>
              <button type="button" class="btn btn-sm btn-sky py-1 px-2 btn-quick-exit" data-plate="${item.plate_number}" title="Load plate for exit">
                <i class="bi bi-box-arrow-right me-1"></i>Exit
              </button>
            </div>
          </div>
        `).join('');
        $('#exitInsideList').html(rows);
        applyInsideFilter();
      })
      .fail(() => {
        $('#exitInsideList').html('<div class="text-center text-muted py-3 small">Could not load vehicles inside.</div>');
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
    loadSavedIpUrl();
    loadActiveInsideVehicles();
  }
  syncLocation();
  $('#sharedLocationId').on('change', syncLocation);
  $('#ipCameraUrlInput').on('input', function(){
    const locId = $('#sharedLocationId').val();
    localStorage.setItem('smartpark_ip_cam_' + locId, ($(this).val() || '').trim());
  });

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

  // Switch between USB/Webcam (1080p) and External IP/CCTV Camera
  $('.btn-cam-source').on('click', function(){
    const src = $(this).data('source');
    if (src === cameraSource) return;
    stopAutoScan();
    cameraSource = src;
    $('.btn-cam-source').removeClass('btn-sky').addClass('btn-outline-primary');
    $(this).removeClass('btn-outline-primary').addClass('btn-sky');

    const isIp = src === 'ip';
    $('#webcamControlsBox').toggleClass('d-none', isIp);
    $('#ipCameraControlsBox').toggleClass('d-none', !isIp);
    $('#gateVideo, #gateReticle').toggleClass('d-none', isIp);
    $('#ipSnapshotPreview').toggleClass('d-none', !isIp);
    $('#btnStartCam').toggleClass('d-none', isIp || !!stream);
    $('#btnStopCam').toggleClass('d-none', isIp || !stream);
    $('#scanStatus').text(isIp ? 'IP / CCTV mode ready' : 'USB / Webcam mode ready');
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

    $('.btn-gate-mode').removeClass('btn-light text-primary fw-semibold').addClass('btn-outline-light');
    $(this).removeClass('btn-outline-light').addClass('btn-light text-primary fw-semibold');
    $('#heroModeBadge').text(mode === 'entry' ? 'ENTRY' : 'EXIT');

    $('#panelEntry').toggleClass('d-none', mode !== 'entry');
    $('#panelExit').toggleClass('d-none', mode !== 'exit');
    if (mode === 'exit') loadActiveInsideVehicles();
    $('#gateReticle').css('border-color', '#38bdf8');
    $('#scanStatus').text('Switched to ' + (mode === 'entry' ? 'Entry Gate' : 'Exit Gate'));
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
      <div class="border rounded p-3 mb-3 bg-light">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <span class="plate-badge">${sessionPlate}</span>
          <span class="badge ${isPaid ? 'bg-success' : 'bg-warning text-dark'}">Payment: ${s.payment_status.toUpperCase()}</span>
        </div>
        <div class="row small g-1">
          <div class="col-6">Ticket: <strong>${s.ticket_number}</strong></div>
          <div class="col-6">Category: <strong>${s.category.name}</strong></div>
          <div class="col-6">Entry Time: <strong>${s.entry_time ? new Date(s.entry_time).toLocaleString() : '-'}</strong></div>
          <div class="col-6">Entry Rate (Locked): <strong>${Number(b.entry_hourly_rate).toLocaleString()} TZS/hr</strong></div>
          <div class="col-12">Duration: <strong>${b.duration_formatted || (b.duration_minutes + ' min')} &rarr; ${b.billable_hours} billable hour${b.billable_hours > 1 ? 's' : ''}</strong></div>
        </div>
        <div class="fs-4 fw-bold text-primary mt-2">Amount Due: ${Number(b.total_amount).toLocaleString()} TZS</div>
      </div>
      <div id="exitActionAlert"></div>
      <div class="row g-2 mb-3 ${isPaid ? 'd-none' : ''}">
        <div class="col-md-6">
          <div class="input-group input-group-sm">
            <input type="number" id="cashTendered" class="form-control" value="${b.total_amount}" placeholder="Cash collected">
            <button type="button" class="btn btn-success" id="btnPayCash">Record Cash</button>
          </div>
        </div>
        <div class="col-md-6">
          <div class="input-group input-group-sm">
            <input type="text" id="momoPhone" class="form-control" placeholder="+2557... (Snippe)">
            <button type="button" class="btn btn-outline-primary" id="btnPaySnippe">Send Snippe</button>
          </div>
        </div>
      </div>
      <button type="button" class="btn btn-sky w-100 py-2" id="btnCompleteCheckout" ${isPaid ? '' : 'disabled'}>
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

    if (cameraSource === 'ip' && s.snapshot_path) {
      $('#ipSnapshotPreview').attr('src', '/storage/' + s.snapshot_path).removeClass('d-none');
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

  // Scan from external IP / CCTV (RTSP / HTTP) camera
  function scanFromIpStream(fromAutoScan) {
    if (inFlight) return;
    const url = ($('#ipCameraUrlInput').val() || '').trim();
    if (!url) {
      if (fromAutoScan) stopAutoScan();
      $('#scanStatus').text('Enter an RTSP or HTTP camera URL first');
      return;
    }
    inFlight = true;
    $('#scanStatus').text('Capturing CCTV frame (' + currentMode.toUpperCase() + ')...');
    $.ajax({
      url: '{{ route("gate.anpr.stream") }}',
      type: 'POST',
      data: {
        stream_url: url,
        location_id: $('#sharedLocationId').val(),
        gate_type: currentMode
      },
      success: res => handleScanSuccess(res.scan, fromAutoScan),
      error: xhr => {
        const err = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || ('HTTP ' + xhr.status);
        $('#scanStatus').text('CCTV error: ' + err);
      },
      complete: () => {
        inFlight = false;
        if ($('#chkAutoScan').is(':checked') && cameraSource === 'ip') {
          timer = setTimeout(() => scanFromIpStream(true), 2200);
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
    $('#scanStatus').text('Camera stopped');
  });

  $('#btnCaptureScan').on('click', function(){
    if (cameraSource === 'ip') {
      scanFromIpStream(false);
      return;
    }
    if (!stream) startCamera(() => setTimeout(() => captureFromVideo(false), 400));
    else captureFromVideo(false);
  });

  function setAutoScan(enabled) {
    clearTimeout(timer);
    syncAutoScanUi(enabled);
    if (enabled) {
      if (cameraSource === 'ip') {
        scanFromIpStream(true);
      } else if (!stream) {
        startCamera(() => setTimeout(() => captureFromVideo(true), 600));
      } else {
        captureFromVideo(true);
      }
    } else {
      $('#scanStatus').text(stream || cameraSource === 'ip' ? 'Auto-Scan paused' : 'Ready');
    }
  }

  $('#btnToggleAutoScan').on('click', function(){
    setAutoScan(!$('#chkAutoScan').is(':checked'));
  });

  $('#chkAutoScan').on('change', function(){
    setAutoScan(this.checked);
  });
  $('#btnUploadAnpr').on('click', function(){
    const f = document.getElementById('manualAnprFile').files[0];
    if (f) sendFrame(f, false);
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
        $('#entryForm')[0].reset(); syncLocation(); $('#entryScanId').val(''); $('#anprMeta').empty();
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
        $('#exitSessionPanel').html(`<div class="text-center text-muted py-4 small"><i class="bi bi-upc-scan fs-2 text-primary opacity-50 d-block mb-2"></i>Scan or enter a plate to check match &amp; checkout.${pdfLink}</div>`);
        window.spSwalSuccess('', 'Checkout Completed', `Vehicle checked out successfully!${pdfLink}`);
        $('#exitPlateInput').val(''); $('#anprMeta').empty(); lastScannedPlate = null; exitScanId = null;
        loadActiveInsideVehicles();
      })
      .fail(xhr => $('#exitActionAlert').html(`<div class="alert alert-danger py-2 small">${xhr.responseJSON?.message || 'Checkout blocked'}</div>`));
  });
})(jQuery);
</script>
@endpush
