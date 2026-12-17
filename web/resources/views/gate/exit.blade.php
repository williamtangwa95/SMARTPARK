@extends('layouts.app')
@section('title', 'Exit Gate')
@section('content')
<div class="row g-4">
  <!-- Left Column: Exit Camera ANPR & Plate Match Lookup -->
  <div class="col-lg-5">
    <div class="sp-card p-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="fw-bold mb-0"><i class="bi bi-camera-video me-1 text-primary"></i>Exit Gate Camera &amp; ANPR</h5>
        <div class="d-flex gap-1">
          <button type="button" class="btn btn-sky btn-sm" id="btnStartExitCam">Start Camera</button>
          <button type="button" class="btn btn-outline-danger btn-sm d-none" id="btnStopExitCam">Stop</button>
          <button type="button" class="btn btn-outline-primary btn-sm" id="btnCaptureExitScan">Capture &amp; Scan</button>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">Parking Location</label>
        <select id="exitLocationId" class="form-select form-select-sm">
          @foreach($locations as $loc)<option value="{{ $loc->id }}">{{ $loc->name }}</option>@endforeach
        </select>
      </div>

      <div class="cam-box mb-2">
        <video id="exitVideo" autoplay playsinline muted></video>
        <div class="cam-reticle" id="exitReticle"></div>
        <canvas id="exitCanvas" class="d-none"></canvas>
      </div>

      <div class="d-flex justify-content-between align-items-center small mb-2">
        <div class="form-check form-switch mb-0">
          <input class="form-check-input" type="checkbox" id="chkExitAutoScan">
          <label class="form-check-label" for="chkExitAutoScan">Auto-Scan &amp; Match every 1.8s</label>
        </div>
        <span id="exitScanStatus" class="text-muted">Ready</span>
      </div>

      <div id="exitAnprMeta" class="small mb-2"></div>

      <hr class="my-2">
      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">Or Upload Plate Image for Exit Scan</label>
        <div class="input-group input-group-sm">
          <input type="file" id="exitAnprFile" class="form-control" accept=".jpg,.jpeg,.png,.bmp">
          <button type="button" class="btn btn-outline-primary" id="btnExitScan">ANPR Scan</button>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label small fw-semibold mb-1">Vehicle Plate Number (Verify / Correct to Match)</label>
        <div class="input-group">
          <input type="text" id="exitPlateInput" class="form-control text-uppercase font-monospace fw-bold" placeholder="e.g., T 103 ABE">
          <button type="button" class="btn btn-sky" id="btnLookupExit">Check Match</button>
        </div>
      </div>
      <div id="exitLookupAlert"></div>
    </div>
  </div>

  <!-- Right Column: Exit Match Verification, Billing, Payment & Checkout -->
  <div class="col-lg-7">
    <div class="sp-card p-3">
      <h5 class="fw-bold mb-3"><i class="bi bi-shield-check me-1 text-primary"></i>Exit Match, Billing &amp; Checkout</h5>
      <div id="exitSessionPanel" class="text-muted small">
        Start the camera (or upload/enter a plate number) to scan the exiting vehicle and verify a match against active parking sessions.
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function($){
  let activeSessionId = null;
  let exitScanId = null;
  let lastScannedPlate = null;
  let lastScanSnapshotUrl = null;
  let stream = null;
  let timer = null;
  let inFlight = false;

  function normalizePlate(str) {
    return (str || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  }

  function stopAutoScan() {
    clearTimeout(timer);
    $('#chkExitAutoScan').prop('checked', false);
  }

  function renderSession(s, b) {
    activeSessionId = s.id;
    const isPaid = s.payment_status === 'paid';
    const sessionPlate = s.vehicle.plate_number_raw || '';
    const scannedMatches = lastScannedPlate && normalizePlate(lastScannedPlate) === normalizePlate(sessionPlate);

    const matchBanner = scannedMatches
      ? `<div class="alert alert-success py-2 mb-3 d-flex align-items-center justify-content-between">
           <div><i class="bi bi-check-circle-fill me-2"></i><strong>EXIT PLATE MATCH CONFIRMED:</strong> Scanned <code>${lastScannedPlate}</code> matches active session <strong>${s.ticket_number}</strong>.</div>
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

  function lookup(fromAutoScan) {
    const plate = ($('#exitPlateInput').val() || '').trim();
    if (!plate) return;
    $.getJSON('{{ route("gate.exit.lookup") }}', { location_id: $('#exitLocationId').val(), plate_number: plate })
      .done(res => {
        $('#exitLookupAlert').empty();
        $('#exitReticle').css('border-color', '#22c55e');
        if (fromAutoScan) {
          stopAutoScan();
          $('#exitScanStatus').text('Matched active session! Auto-Scan paused.');
        }
        renderSession(res.session, res.billing);
      })
      .fail(xhr => {
        const msg = (xhr.responseJSON && xhr.responseJSON.error) || 'No active session found for this plate.';
        $('#exitLookupAlert').html(`<div class="alert alert-warning py-2 small mb-0"><i class="bi bi-exclamation-triangle me-1"></i>${msg}</div>`);
        $('#exitReticle').css('border-color', '#f59e0b');
      });
  }

  function sendExitFrame(blob, fromAutoScan) {
    if (inFlight) return;
    inFlight = true;
    $('#exitScanStatus').text('Scanning plate...');
    const fd = new FormData();
    fd.append('image', blob, 'exit.jpg');
    fd.append('location_id', $('#exitLocationId').val());
    fd.append('gate_type', 'exit');

    $.ajax({
      url: '{{ route("gate.anpr") }}',
      type: 'POST',
      data: fd,
      processData: false,
      contentType: false,
      success: function(res) {
        const s = res.scan;
        exitScanId = s.id;
        lastScanSnapshotUrl = s.snapshot_path ? ('/storage/' + s.snapshot_path) : null;

        if (s.raw_ocr_text) {
          lastScannedPlate = s.raw_ocr_text;
          $('#exitPlateInput').val(s.raw_ocr_text);
          const badge = s.verification_status === 'needs_review'
            ? '<span class="badge bg-warning text-dark">Verify OCR</span>'
            : '<span class="badge bg-success">High Confidence</span>';
          $('#exitAnprMeta').html(`Exit Scan: <strong>${s.raw_ocr_text}</strong> (${s.confidence ?? '-'}%) ${badge}`);
          $('#exitScanStatus').text('Scanned: ' + s.raw_ocr_text + ' — checking match...');
          lookup(fromAutoScan);
        } else {
          $('#exitScanStatus').text('No plate detected');
          if (!fromAutoScan) {
            $('#exitAnprMeta').html('<span class="text-warning">No plate detected in frame. Align plate inside the box and try again.</span>');
          }
        }
      },
      error: function(xhr) {
        const err = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || ('HTTP ' + xhr.status);
        $('#exitScanStatus').text('ANPR error: ' + err);
      },
      complete: function() {
        inFlight = false;
        if ($('#chkExitAutoScan').is(':checked')) {
          timer = setTimeout(() => captureExitVideo(true), 1800);
        }
      }
    });
  }

  function captureExitVideo(fromAutoScan) {
    const v = document.getElementById('exitVideo'), c = document.getElementById('exitCanvas');
    if (!v.videoWidth) {
      if (fromAutoScan) $('#exitScanStatus').text('Start camera first to auto-scan');
      return;
    }
    const sw = Math.round(v.videoWidth * 0.68), sh = Math.round(v.videoHeight * 0.50);
    const sx = Math.round((v.videoWidth - sw) / 2), sy = Math.round((v.videoHeight - sh) / 2);
    c.width = Math.min(sw, 960); c.height = Math.round(sh * (c.width / sw));
    c.getContext('2d').drawImage(v, sx, sy, sw, sh, 0, 0, c.width, c.height);
    c.toBlob(b => b && sendExitFrame(b, fromAutoScan), 'image/jpeg', 0.88);
  }

  $('#btnStartExitCam').on('click', function(){
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(s => {
      stream = s;
      document.getElementById('exitVideo').srcObject = s;
      $('#btnStartExitCam').addClass('d-none');
      $('#btnStopExitCam').removeClass('d-none');
      $('#exitReticle').css('border-color', '#38bdf8');
      $('#exitScanStatus').text('Camera active');
      if ($('#chkExitAutoScan').is(':checked')) {
        timer = setTimeout(() => captureExitVideo(true), 1000);
      }
    }).catch(e => alert('Camera error: ' + e.message));
  });

  $('#btnStopExitCam').on('click', function(){
    stopAutoScan();
    if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
    document.getElementById('exitVideo').srcObject = null;
    $('#btnStopExitCam').addClass('d-none');
    $('#btnStartExitCam').removeClass('d-none');
    $('#exitScanStatus').text('Camera stopped');
  });

  $('#btnCaptureExitScan').on('click', () => captureExitVideo(false));
  $('#chkExitAutoScan').on('change', function(){
    clearTimeout(timer);
    if (this.checked) captureExitVideo(true);
    else $('#exitScanStatus').text('Auto-Scan paused');
  });

  $('#btnLookupExit').on('click', () => lookup(false));
  $('#exitPlateInput').on('keypress', function(e){ if (e.which === 13) lookup(false); });

  $('#btnExitScan').on('click', function(){
    const f = document.getElementById('exitAnprFile').files[0];
    if (f) sendExitFrame(f, false);
  });

  $(document).on('click', '#btnPayCash', function(){
    $.post(`/gate/exit/${activeSessionId}/pay-cash`, { amount_tendered: $('#cashTendered').val() })
      .done(() => lookup(false))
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
        const pdfLink = res.receipt ? `<a class="btn btn-sm btn-outline-dark ms-2" href="/receipts/${res.receipt.id}/pdf">Download Receipt PDF</a>` : '';
        $('#exitSessionPanel').html(`<div class="alert alert-success"><i class="bi bi-check-circle-fill me-1"></i>Checkout completed! ${pdfLink}</div>`);
        $('#exitPlateInput').val('');
        $('#exitAnprMeta').empty();
        lastScannedPlate = null;
        exitScanId = null;
      })
      .fail(xhr => $('#exitActionAlert').html(`<div class="alert alert-danger py-2 small">${xhr.responseJSON?.message || 'Checkout blocked'}</div>`));
  });
})(jQuery);
</script>
@endpush
