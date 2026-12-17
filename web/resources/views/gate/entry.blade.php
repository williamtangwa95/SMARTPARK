@extends('layouts.app')
@section('title', 'Entry Gate')
@section('content')
<div class="row g-4">
  <div class="col-lg-6">
    <div class="sp-card p-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="fw-bold mb-0"><i class="bi bi-camera-video me-1 text-primary"></i>Entry Gate Camera &amp; ANPR</h5>
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-sky btn-sm" id="btnStartCam">Start Camera</button>
          <button type="button" class="btn btn-outline-primary btn-sm" id="btnCaptureScan">Capture &amp; Scan</button>
        </div>
      </div>
      <div class="cam-box mb-2">
        <video id="gateVideo" autoplay playsinline muted></video>
        <div class="cam-reticle"></div>
        <canvas id="gateCanvas" class="d-none"></canvas>
      </div>
      <div class="d-flex justify-content-between align-items-center small">
        <div class="form-check form-switch mb-0">
          <input class="form-check-input" type="checkbox" id="chkAutoScan">
          <label class="form-check-label" for="chkAutoScan">Auto-Scan every 2s</label>
        </div>
        <span id="scanStatus" class="text-muted">Ready</span>
      </div>
      <hr>
      <label class="form-label small fw-semibold">Or Upload Plate Image Directly for ANPR</label>
      <div class="input-group input-group-sm">
        <input type="file" id="manualAnprFile" class="form-control" accept=".jpg,.jpeg,.png,.bmp">
        <button type="button" class="btn btn-outline-primary" id="btnUploadAnpr">Scan Image</button>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="sp-card p-3">
      <h5 class="fw-bold mb-3"><i class="bi bi-box-arrow-in-right me-1 text-primary"></i>Register Vehicle Entry</h5>
      <div id="entryFeedback"></div>
      <form id="entryForm" enctype="multipart/form-data">
        <input type="hidden" name="entry_anpr_scan_id" id="entryScanId">
        <div class="row g-2 mb-2">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Parking Location *</label>
            <select name="location_id" id="entryLocationId" class="form-select" required>
              @foreach($locations as $loc)
                <option value="{{ $loc->id }}">{{ $loc->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Vehicle Category *</label>
            <select name="vehicle_category_id" class="form-select" required>
              @foreach($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Plate Number (Verify / Correct OCR) *</label>
          <input type="text" name="plate_number" id="entryPlateInput" class="form-control form-control-lg text-uppercase font-monospace fw-bold" placeholder="e.g., T 103 ABE" required>
          <div id="anprMeta" class="small text-muted mt-1"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Brand (Optional)</label>
            <select name="vehicle_brand_id" class="form-select form-select-sm">
              <option value="">-- Select Brand --</option>
              @foreach($brands as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Model / Color</label>
            <input type="text" name="model" class="form-control form-control-sm" placeholder="e.g., Prado White">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Customer Name (Optional)</label>
            <input type="text" name="customer_name" class="form-control form-control-sm">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Customer Phone (Optional)</label>
            <input type="text" name="customer_phone" class="form-control form-control-sm" placeholder="+2557...">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Vehicle Photo</label>
            <input type="file" name="vehicle_photo" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.bmp">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Plate Photo</label>
            <input type="file" name="plate_photo" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.bmp">
          </div>
        </div>
        @can('override capacity')
        <div class="mb-3">
          <label class="form-label small fw-semibold text-warning">Capacity Override Reason (Only if full)</label>
          <input type="text" name="capacity_override_reason" class="form-control form-control-sm" placeholder="Authorized reason for full-lot override">
        </div>
        @endcan
        <button type="submit" class="btn btn-sky w-100 py-2"><i class="bi bi-check-circle me-1"></i>Confirm Entry &amp; Start Session</button>
      </form>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function($){
  let stream = null, timer = null, inFlight = false;
  function sendFrame(blob) {
    if (inFlight) return;
    inFlight = true;
    $('#scanStatus').text('Scanning...');
    const fd = new FormData();
    fd.append('image', blob, 'entry.jpg');
    fd.append('location_id', $('#entryLocationId').val());
    fd.append('gate_type', 'entry');
    $.ajax({
      url: '{{ route("gate.anpr") }}', type: 'POST', data: fd, processData: false, contentType: false,
      success: function(res) {
        const s = res.scan;
        $('#entryScanId').val(s.id);
        if (s.raw_ocr_text) $('#entryPlateInput').val(s.raw_ocr_text);
        const badge = s.verification_status === 'needs_review'
          ? '<span class="badge bg-warning text-dark">Manual Verification Required</span>'
          : '<span class="badge bg-success">High Confidence</span>';
        $('#anprMeta').html(`OCR: <strong>${s.raw_ocr_text || 'Not Detected'}</strong> (${s.confidence ?? '-'}%) ${badge}`);
        $('#scanStatus').text(s.raw_ocr_text ? ('Detected: ' + s.raw_ocr_text) : 'No plate detected');
      },
      error: function(xhr) {
        const err = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || ('HTTP ' + xhr.status);
        $('#scanStatus').text('ANPR error: ' + err);
      },
      complete: function() {
        inFlight = false;
        if ($('#chkAutoScan').is(':checked')) {
          timer = setTimeout(captureFromVideo, 1800);
        }
      }
    });
  }
  function captureFromVideo() {
    const v = document.getElementById('gateVideo'), c = document.getElementById('gateCanvas');
    if (!v.videoWidth) {
      if ($('#chkAutoScan').is(':checked')) {
        $('#scanStatus').text('Start camera first to auto-scan');
      }
      return;
    }
    const sw = Math.round(v.videoWidth * 0.68), sh = Math.round(v.videoHeight * 0.50);
    const sx = Math.round((v.videoWidth - sw) / 2), sy = Math.round((v.videoHeight - sh) / 2);
    c.width = Math.min(sw, 960); c.height = Math.round(sh * (c.width / sw));
    c.getContext('2d').drawImage(v, sx, sy, sw, sh, 0, 0, c.width, c.height);
    c.toBlob(b => b && sendFrame(b), 'image/jpeg', 0.88);
  }
  $('#btnStartCam').on('click', function(){
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(s => {
      stream = s; document.getElementById('gateVideo').srcObject = s;
      $('#scanStatus').text('Camera active');
      if ($('#chkAutoScan').is(':checked')) {
        timer = setTimeout(captureFromVideo, 1000);
      }
    }).catch(e => alert('Camera error: ' + e.message));
  });
  $('#btnCaptureScan').on('click', captureFromVideo);
  $('#chkAutoScan').on('change', function(){
    clearTimeout(timer);
    if (this.checked) { captureFromVideo(); } else { $('#scanStatus').text('Auto-Scan paused'); }
  });
  $('#btnUploadAnpr').on('click', function(){
    const f = document.getElementById('manualAnprFile').files[0];
    if (f) sendFrame(f);
  });
  $('#entryForm').on('submit', function(e){
    e.preventDefault();
    const fd = new FormData(this);
    $.ajax({
      url: '{{ route("gate.entry.store") }}', type: 'POST', data: fd, processData: false, contentType: false,
      success: function(res) {
        $('#entryFeedback').html(`<div class="alert alert-success py-2">Session <strong>${res.session.ticket_number}</strong> started for <strong>${res.session.vehicle.plate_number_raw}</strong>! Rate snapshotted: ${res.session.entry_hourly_rate} TZS/hr.</div>`);
        $('#entryForm')[0].reset(); $('#entryScanId').val(''); $('#anprMeta').empty();
      },
      error: function(xhr) {
        const msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) || 'Entry failed.';
        $('#entryFeedback').html(`<div class="alert alert-danger py-2">${msg}</div>`);
      }
    });
  });
})(jQuery);
</script>
@endpush
