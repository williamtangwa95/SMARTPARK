@extends('layouts.app')
@section('title', 'Parking Monitoring Cameras')
@section('content')

<style>
  .cam-kpi {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 1rem 1.2rem;
    height: 100%;
    transition: border-color .15s ease, box-shadow .15s ease;
  }
  .cam-kpi:hover {
    border-color: #bae6fd;
    box-shadow: 0 6px 18px rgba(14, 165, 233, 0.08);
  }
  .cam-kpi-label {
    font-size: 0.74rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    font-weight: 700;
    color: #64748b;
  }
  .cam-kpi-val {
    font-size: 1.6rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.15;
  }
  .cam-preview-wrap {
    background: #0f172a;
    border-radius: 10px;
    overflow: hidden;
    aspect-ratio: 16 / 9;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
  }
  .cam-preview-wrap img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  .cam-count-pill {
    position: absolute;
    top: 10px;
    right: 10px;
    background: rgba(15, 23, 42, 0.86);
    color: #38bdf8;
    border: 1px solid rgba(56, 189, 248, 0.45);
    border-radius: 999px;
    padding: 0.25rem 0.7rem;
    font-weight: 700;
    font-size: 0.8rem;
  }
</style>

<!-- Solid Sky-Blue Page Header -->
<div class="sp-page-hero">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h5 class="fw-bold mb-0"><i class="bi bi-camera-video me-2"></i>SmartPark Cameras</h5>
      <div class="small text-white-50 mt-1">
        Register Entry Gate, Exit Gate, and Parking Monitoring cameras per branch.
      </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <form method="GET" action="{{ route('cameras.index') }}" class="d-inline-flex">
        <select name="location_id" class="form-select form-select-sm bg-white border-0" onchange="this.form.submit()">
          <option value="">All Branches</option>
          @foreach($locations as $loc)
            <option value="{{ $loc->id }}" @selected($selectedLocationId === $loc->id)>{{ $loc->name }}</option>
          @endforeach
        </select>
      </form>
      <button type="button" id="btnScanAllCameras" class="btn btn-outline-light btn-sm fw-semibold px-3">
        <i class="bi bi-arrow-repeat me-1"></i>Scan All Streams
      </button>
      @if($canManage)
        <button type="button" class="btn btn-light btn-sm fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#addCameraModal">
          <i class="bi bi-plus-circle me-1 text-primary"></i>Register Camera
        </button>
      @endif
    </div>
  </div>
</div>

<!-- Live Reconciliation KPI Strip -->
@php
  $camActual = $reconciliation['camera_actual'];
  $sysActive = $reconciliation['system_active'];
  $variance = $reconciliation['variance'];
  $status = $reconciliation['status'];
@endphp
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="cam-kpi">
      <div class="cam-kpi-label">Live on Parking (Cameras)</div>
      <div class="cam-kpi-val text-primary mt-1">{{ $camActual !== null ? $camActual : '—' }}</div>
      <div class="small text-muted mt-2">
        Sum across <strong>{{ $reconciliation['active_cameras'] }}</strong> active camera(s)
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="cam-kpi">
      <div class="cam-kpi-label">Active Vehicles Parked (System)</div>
      <div class="cam-kpi-val mt-1">{{ $sysActive }}</div>
      <div class="small text-muted mt-2">Registered active sessions</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="cam-kpi">
      <div class="cam-kpi-label">Variance (Actual &minus; System)</div>
      <div class="cam-kpi-val mt-1 {{ $status === 'unregistered_detected' ? 'text-danger' : ($status === 'matched' ? 'text-success' : 'text-dark') }}">
        @if($variance === null)
          —
        @elseif($variance > 0)
          +{{ $variance }}
        @else
          {{ $variance }}
        @endif
      </div>
      <div class="small mt-2">
        @if($status === 'matched')
          <span class="badge bg-success-subtle text-success">Matched Perfectly</span>
        @elseif($status === 'unregistered_detected')
          <span class="badge bg-danger-subtle text-danger">{{ $variance }} Possible Unregistered Vehicle(s)</span>
        @elseif($status === 'fewer_detected')
          <span class="badge bg-warning-subtle text-warning-emphasis">{{ abs($variance) }} Fewer on Camera</span>
        @elseif($status === 'unchecked')
          <span class="badge bg-secondary-subtle text-secondary">Run a Scan to Compare</span>
        @else
          <span class="badge bg-light text-muted border">No Cameras Registered</span>
        @endif
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="cam-kpi">
      <div class="cam-kpi-label">Registered Monitoring Cameras</div>
      <div class="cam-kpi-val mt-1">{{ $reconciliation['total_cameras'] }}</div>
      <div class="small text-muted mt-2">
        <span class="text-success fw-semibold">{{ $reconciliation['online_cameras'] }} online</span> &bull;
        {{ $reconciliation['last_checked_at'] ? 'Last scan '.$reconciliation['last_checked_at']->diffForHumans() : 'Not scanned yet' }}
      </div>
    </div>
  </div>
</div>

<!-- Live Scan Status Banner -->
<div id="cameraActionAlert" class="alert d-none mb-3"></div>

<!-- Registered Cameras Grid -->
<div class="d-flex justify-content-between align-items-center mb-3">
  <h6 class="fw-bold mb-0"><i class="bi bi-grid-1x2 me-1 text-primary"></i>Registered Cameras ({{ $cameras->count() }})</h6>
  <span class="small text-muted">Entry/Exit cameras appear automatically as the default on Gate Scanner; Monitoring cameras count live vehicles.</span>
</div>

@if($cameras->isEmpty())
  <div class="sp-card p-5 text-center mb-4">
    <i class="bi bi-camera-video-off fs-1 text-primary opacity-50 d-block mb-2"></i>
    <h6 class="fw-bold mb-1">No Monitoring Cameras Registered Yet</h6>
    <p class="small text-muted mb-3">Register one or more overhead parking cameras per branch to count live vehicles on the lot and compare them with Active Vehicles Parked.</p>
    @if($canManage)
      <button type="button" class="btn btn-sky btn-sm px-4" data-bs-toggle="modal" data-bs-target="#addCameraModal">
        <i class="bi bi-plus-circle me-1"></i>Register First Monitoring Camera
      </button>
    @endif
  </div>
@else
  <div class="row g-3 mb-4">
    @foreach($cameras as $cam)
      @php
        $statusClass = match($cam->last_status) {
          'online' => 'bg-success-subtle text-success border border-success-subtle',
          'offline' => 'bg-danger-subtle text-danger border border-danger-subtle',
          default => 'bg-secondary-subtle text-secondary',
        };
        $roleBadgeClass = match($cam->camera_role) {
          'entry_gate' => 'bg-info-subtle text-dark border border-info-subtle',
          'exit_gate' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
          default => 'bg-primary-subtle text-primary border border-primary-subtle',
        };
        $isMonitoring = $cam->camera_role === 'monitoring';
        $bd = $cam->last_breakdown_json ?? [];
      @endphp
      <div class="col-12 col-md-6 col-xl-4">
        <div class="sp-card p-3 h-100 d-flex flex-column justify-content-between">
          <div>
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
              <div>
                <div class="fw-bold text-dark d-flex align-items-center flex-wrap gap-1">
                  <span>{{ $cam->name }}</span>
                  <span class="badge rounded-pill {{ $roleBadgeClass }}" style="font-size:.66rem;">{{ strtoupper($cam->roleLabel()) }}</span>
                </div>
                <div class="small text-muted">
                  <i class="bi bi-geo-alt text-primary"></i> {{ $cam->location?->name }}
                  @if($cam->zone_name)
                    &bull; <span class="text-dark fw-semibold">{{ $cam->zone_name }}</span>
                  @endif
                </div>
              </div>
              <div class="d-flex align-items-center gap-1">
                @if(!$cam->is_active)
                  <span class="badge bg-light text-muted border">DISABLED</span>
                @elseif($isMonitoring)
                  <span class="badge rounded-pill {{ $statusClass }}">{{ strtoupper(str_replace('_', ' ', $cam->last_status)) }}</span>
                @else
                  <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">READY</span>
                @endif
              </div>
            </div>

            @if($isMonitoring)
              <!-- Annotated Snapshot Preview -->
              <div class="cam-preview-wrap mb-2">
                @if($cam->last_snapshot_path)
                  <img id="camImg-{{ $cam->id }}" src="{{ Storage::disk(config('smartpark.uploads.disk', 'public'))->url($cam->last_snapshot_path) }}" alt="{{ $cam->name }}">
                @else
                  <img id="camImg-{{ $cam->id }}" src="" alt="{{ $cam->name }}" class="d-none">
                  <div id="camPlaceholder-{{ $cam->id }}" class="text-center text-white-50 p-3">
                    <i class="bi bi-camera-video fs-2 d-block mb-1"></i>
                    <div class="small">No snapshot captured yet</div>
                  </div>
                @endif
                <span id="camCountBadge-{{ $cam->id }}" class="cam-count-pill">
                  <i class="bi bi-car-front me-1"></i>{{ $cam->last_vehicle_count !== null ? $cam->last_vehicle_count : '—' }} live
                </span>
              </div>

              <!-- Vehicle Type Breakdown -->
              <div class="d-flex flex-wrap gap-1 mb-2" id="camBreakdown-{{ $cam->id }}">
                <span class="badge bg-light text-dark border">Cars: <strong>{{ $bd['car'] ?? 0 }}</strong></span>
                <span class="badge bg-light text-dark border">Motorcycles: <strong>{{ $bd['motorcycle'] ?? 0 }}</strong></span>
                <span class="badge bg-light text-dark border">Buses: <strong>{{ $bd['bus'] ?? 0 }}</strong></span>
                <span class="badge bg-light text-dark border">Trucks: <strong>{{ $bd['truck'] ?? 0 }}</strong></span>
              </div>
            @else
              <div class="border rounded-3 bg-light p-3 mb-2 small text-muted">
                <i class="bi bi-upc-scan text-primary me-1"></i>
                Active default ANPR camera for <strong>{{ $cam->camera_role === 'entry_gate' ? 'Entry Gate' : 'Exit Gate' }}</strong> on <a href="{{ route('gate.scan') }}" class="text-decoration-none fw-semibold">Gate Scanner</a>.
              </div>
            @endif

            <!-- Meta Info -->
            <div class="small text-muted mb-2">
              <div><i class="bi bi-broadcast me-1"></i>{{ $cam->streamTypeLabel() }}
                @if($isMonitoring && $cam->last_checked_at)
                  &bull; Checked {{ $cam->last_checked_at->diffForHumans() }}
                @endif
              </div>
              @if($cam->last_error)
                <div class="text-danger mt-1"><i class="bi bi-exclamation-circle me-1"></i>{{ $cam->last_error }}</div>
              @endif
            </div>
          </div>

          <!-- Action Buttons -->
          <div class="pt-2 border-top d-flex flex-wrap gap-1 justify-content-between align-items-center">
            <div class="d-flex flex-wrap gap-1">
              @if($isMonitoring)
                @if($cam->stream_url)
                  <button type="button" class="btn btn-sm btn-sky btn-scan-camera" data-camera-id="{{ $cam->id }}" data-scan-url="{{ route('cameras.scan', $cam) }}">
                    <i class="bi bi-play-fill"></i> Scan Stream
                  </button>
                @endif
                <label class="btn btn-sm btn-outline-primary mb-0" title="Upload a parking lot photo to test real YOLOv8 vehicle counting on this camera">
                  <i class="bi bi-upload"></i> Test Photo
                  <input type="file" accept=".jpg,.jpeg,.png,.bmp" class="d-none input-test-photo" data-camera-id="{{ $cam->id }}" data-scan-url="{{ route('cameras.scan', $cam) }}">
                </label>
              @else
                <a href="{{ route('gate.scan', ['mode' => $cam->camera_role === 'exit_gate' ? 'exit' : 'entry']) }}" class="btn btn-sm btn-outline-primary">
                  <i class="bi bi-upc-scan me-1"></i>Open Gate Scanner
                </a>
              @endif
            </div>
            @if($canManage)
              <div class="d-flex gap-1">
                <button type="button"
                  class="btn btn-sm btn-outline-secondary btn-edit-camera"
                  data-bs-toggle="modal"
                  data-bs-target="#editCameraModal"
                  data-update-url="{{ route('cameras.update', $cam) }}"
                  data-location-id="{{ $cam->location_id }}"
                  data-name="{{ $cam->name }}"
                  data-zone-name="{{ $cam->zone_name }}"
                  data-camera-role="{{ $cam->camera_role }}"
                  data-stream-type="{{ $cam->stream_type }}"
                  data-stream-url="{{ $cam->stream_url }}"
                  data-confidence="{{ $cam->confidence_threshold }}"
                  data-active="{{ $cam->is_active ? '1' : '0' }}"
                  title="Edit camera">
                  <i class="bi bi-pencil"></i>
                </button>
                <form method="POST" action="{{ route('cameras.destroy', $cam) }}" onsubmit="return confirm('Remove monitoring camera {{ addslashes($cam->name) }}?');">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete camera">
                    <i class="bi bi-trash"></i>
                  </button>
                </form>
              </div>
            @endif
          </div>
        </div>
      </div>
    @endforeach
  </div>
@endif

<!-- Branch-by-Branch Actual vs System Reconciliation Table -->
<div class="row g-4">
  <div class="col-lg-6">
    <div class="sp-card p-3 p-md-4 h-100">
      <h6 class="fw-bold mb-3"><i class="bi bi-building-check me-1 text-primary"></i>Branch Comparison: Live Camera vs. System</h6>
      <div class="table-responsive">
        <table id="dtCameraBranches" class="table table-hover table-sm align-middle mb-0 w-100">
          <thead class="table-light">
            <tr>
              <th style="width:42px;">#</th>
              <th>Branch</th>
              <th class="text-center">Cameras</th>
              <th class="text-center">Live Camera</th>
              <th class="text-center">System Active</th>
              <th class="text-end">Status</th>
            </tr>
          </thead>
          <tbody>
          @foreach($locations as $loc)
            @php $row = $reconciliation['by_location'][$loc->id] ?? null; @endphp
            @if($row)
              <tr>
                <td class="small text-muted">{{ $loop->iteration }}</td>
                <td class="fw-semibold">{{ $loc->name }}</td>
                <td class="text-center">{{ $row['active_cameras'] }}</td>
                <td class="text-center fw-bold text-primary">{{ $row['camera_actual'] !== null ? $row['camera_actual'] : '—' }}</td>
                <td class="text-center fw-bold">{{ $row['system_active'] }}</td>
                <td class="text-end">
                  @if($row['status'] === 'matched')
                    <span class="badge bg-success-subtle text-success">Matched</span>
                  @elseif($row['status'] === 'unregistered_detected')
                    <span class="badge bg-danger-subtle text-danger">+{{ $row['variance'] }} Unregistered</span>
                  @elseif($row['status'] === 'fewer_detected')
                    <span class="badge bg-warning-subtle text-warning-emphasis">{{ $row['variance'] }} vs System</span>
                  @elseif($row['status'] === 'unchecked')
                    <span class="badge bg-secondary-subtle text-secondary">Not Scanned</span>
                  @else
                    <span class="badge bg-light text-muted border">No Cameras</span>
                  @endif
                </td>
              </tr>
            @endif
          @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Recent Camera Count History (Server-Side DataTable) -->
  <div class="col-lg-6">
    <div class="sp-card p-3 p-md-4 h-100">
      <h6 class="fw-bold mb-3"><i class="bi bi-clock-history me-1 text-primary"></i>Recent Camera Scan Log</h6>
      <div class="table-responsive">
        <table id="dtCameraLogs" class="table table-hover table-sm align-middle mb-0 w-100">
          <thead class="table-light">
            <tr>
              <th style="width:42px;">#</th>
              <th>Time</th>
              <th>Camera</th>
              <th class="text-center">Cam Count</th>
              <th class="text-center">Branch Total / Sys</th>
              <th class="text-end">Variance</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

@if($canManage)
<!-- Register Monitoring Camera Modal -->
<div class="modal fade" id="addCameraModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('cameras.store') }}" class="modal-content border-0 shadow">
      @csrf
      <div class="modal-header border-bottom">
        <h6 class="modal-title fw-bold"><i class="bi bi-camera-video me-1 text-primary"></i>Register Camera</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Parking Branch *</label>
            <select name="location_id" class="form-select" required>
              @foreach($locations as $loc)
                <option value="{{ $loc->id }}" @selected($selectedLocationId === $loc->id)>{{ $loc->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Camera Purpose *</label>
            <select name="camera_role" class="form-select" required>
              <option value="entry_gate">Entry Gate Camera (ANPR)</option>
              <option value="exit_gate">Exit Gate Camera (ANPR)</option>
              <option value="monitoring" selected>Parking Monitoring (Counting)</option>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Camera Name *</label>
            <input type="text" name="name" class="form-control" placeholder="e.g. Yard North Overview" required>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Parking Zone</label>
            <input type="text" name="zone_name" class="form-control" placeholder="e.g. Zone A">
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Connection Type *</label>
            <select name="stream_type" class="form-select" id="addStreamType" required>
              <option value="rtsp">RTSP IP Camera Stream</option>
              <option value="http_snapshot">HTTP Snapshot URL (JPEG)</option>
              <option value="mjpeg">MJPEG Stream</option>
              <option value="manual_test">Manual / Photo Upload Test</option>
            </select>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Min Confidence</label>
            <input type="number" name="confidence_threshold" class="form-control" value="0.30" step="0.05" min="0.10" max="0.95">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Camera Stream / Snapshot URL</label>
          <input type="text" name="stream_url" id="addStreamUrl" class="form-control" placeholder="rtsp://user:pass@192.168.1.50:554/Streaming/Channels/101">
          <div class="form-text">Leave blank only when using Manual / Photo Upload Test mode.</div>
        </div>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="is_active" value="1" id="addCamActive" checked>
          <label class="form-check-label small fw-semibold" for="addCamActive">Active (include in branch vehicle count total)</label>
        </div>
      </div>
      <div class="modal-footer border-top">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm px-3"><i class="bi bi-check2-circle me-1"></i>Save Camera</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Monitoring Camera Modal -->
<div class="modal fade" id="editCameraModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="editCameraForm" action="" class="modal-content border-0 shadow">
      @csrf
      @method('PATCH')
      <div class="modal-header border-bottom">
        <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1 text-primary"></i>Edit Camera</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Parking Branch *</label>
            <select name="location_id" id="editCamLocation" class="form-select" required>
              @foreach($locations as $loc)
                <option value="{{ $loc->id }}">{{ $loc->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Camera Purpose *</label>
            <select name="camera_role" id="editCamRole" class="form-select" required>
              <option value="entry_gate">Entry Gate Camera (ANPR)</option>
              <option value="exit_gate">Exit Gate Camera (ANPR)</option>
              <option value="monitoring">Parking Monitoring (Counting)</option>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Camera Name *</label>
            <input type="text" name="name" id="editCamName" class="form-control" required>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Parking Zone</label>
            <input type="text" name="zone_name" id="editCamZone" class="form-control">
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Connection Type *</label>
            <select name="stream_type" id="editCamStreamType" class="form-select" required>
              <option value="rtsp">RTSP IP Camera Stream</option>
              <option value="http_snapshot">HTTP Snapshot URL (JPEG)</option>
              <option value="mjpeg">MJPEG Stream</option>
              <option value="manual_test">Manual / Photo Upload Test</option>
            </select>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Min Confidence</label>
            <input type="number" name="confidence_threshold" id="editCamConfidence" class="form-control" step="0.05" min="0.10" max="0.95">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Camera Stream / Snapshot URL</label>
          <input type="text" name="stream_url" id="editCamStreamUrl" class="form-control">
        </div>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editCamActive">
          <label class="form-check-label small fw-semibold" for="editCamActive">Active (include in branch vehicle count total)</label>
        </div>
      </div>
      <div class="modal-footer border-top">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-sky btn-sm px-3"><i class="bi bi-check2-circle me-1"></i>Update Camera</button>
      </div>
    </form>
  </div>
</div>
@endif
@endsection

@push('scripts')
<script>
  $(function () {
    if ($('#dtCameraBranches tbody tr').length) {
      $('#dtCameraBranches').DataTable(window.spDataTableDefaults({ pageLength: 10 }));
    }
    $('#dtCameraLogs').DataTable(window.spDataTableDefaults({
      serverSide: true,
      ajax: {
        url: "{{ route('dt.cameras.logs') }}",
        data: function (d) {
          d.location_id = "{{ $selectedLocationId ?: '' }}";
        }
      },
      order: [[1, 'desc']],
      columns: [
        window.spSnColumn(),
        { data: 'captured_at', className: 'small text-nowrap' },
        {
          data: 'camera_name',
          orderable: false,
          className: 'small',
          render: (_, __, row) => `<div class="fw-semibold">${window.spEscapeHtml(row.camera_name)}</div><div class="text-muted">${window.spEscapeHtml(row.location_name)}</div>`
        },
        { data: 'detected_total', className: 'text-center fw-bold text-primary' },
        {
          data: 'location_camera_total',
          className: 'text-center small',
          render: (_, __, row) => `${row.location_camera_total} / ${row.system_active_count}`
        },
        {
          data: 'variance',
          className: 'text-end',
          render: (v) => {
            const n = Number(v || 0);
            if (n === 0) return '<span class="badge bg-success-subtle text-success">0</span>';
            if (n > 0) return `<span class="badge bg-danger-subtle text-danger">+${n}</span>`;
            return `<span class="badge bg-warning-subtle text-warning-emphasis">${n}</span>`;
          }
        }
      ],
    }));
  });

  function showCameraAlert(type, message) {
    $('#cameraActionAlert')
      .removeClass('d-none alert-success alert-danger alert-info')
      .addClass('alert-' + type)
      .html(message);
  }

  // Populate Edit Camera Modal
  $(document).on('click', '.btn-edit-camera', function () {
    const $b = $(this);
    $('#editCameraForm').attr('action', $b.data('update-url'));
    $('#editCamLocation').val($b.data('location-id'));
    $('#editCamName').val($b.data('name'));
    $('#editCamZone').val($b.data('zone-name') || '');
    $('#editCamRole').val($b.data('camera-role') || 'monitoring');
    $('#editCamStreamType').val($b.data('stream-type'));
    $('#editCamStreamUrl').val($b.data('stream-url') || '');
    $('#editCamConfidence').val($b.data('confidence') || 0.30);
    $('#editCamActive').prop('checked', String($b.data('active')) === '1');
  });

  // Scan single camera stream
  $(document).on('click', '.btn-scan-camera', function () {
    const $btn = $(this);
    const url = $btn.data('scan-url');
    const origHtml = $btn.html();
    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Scanning...');

    $.post(url)
      .done(function (res) {
        window.spSwalSuccess(
          '',
          'Camera Scan Complete',
          `<strong>${res.camera_name}</strong> detected <strong>${res.detected_total}</strong> vehicle(s) in ${res.processing_time_ms} ms.`
        );
        setTimeout(() => window.location.reload(), 1200);
      })
      .fail(function (xhr) {
        const msg = xhr.responseJSON?.error || 'Could not scan camera stream.';
        showCameraAlert('danger', `<strong>Scan failed:</strong> ${msg}`);
      })
      .always(function () {
        $btn.prop('disabled', false).html(origHtml);
      });
  });

  // Test single camera with an uploaded parking photo
  $(document).on('change', '.input-test-photo', function () {
    const file = this.files[0];
    if (!file) return;
    const url = $(this).data('scan-url');
    const formData = new FormData();
    formData.append('image', file);

    showCameraAlert('info', '<span class="spinner-border spinner-border-sm me-2"></span>Counting vehicles in uploaded photo...');

    $.ajax({
      url: url,
      method: 'POST',
      data: formData,
      processData: false,
      contentType: false,
    })
      .done(function (res) {
        window.spSwalSuccess(
          '',
          'Photo Count Complete',
          `<strong>${res.camera_name}</strong> detected <strong>${res.detected_total}</strong> vehicle(s) in ${res.processing_time_ms} ms.`
        );
        setTimeout(() => window.location.reload(), 1200);
      })
      .fail(function (xhr) {
        const msg = xhr.responseJSON?.error || 'Vehicle counting failed.';
        showCameraAlert('danger', `<strong>Photo test failed:</strong> ${msg}`);
      });
  });

  // Scan all active stream cameras
  $('#btnScanAllCameras').on('click', function () {
    const $btn = $(this);
    const origHtml = $btn.html();
    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Scanning All...');

    $.post("{{ route('cameras.scan-all') }}", {
      location_id: "{{ $selectedLocationId ?: '' }}"
    })
      .done(function (res) {
        if (res.scanned_count === 0) {
          showCameraAlert('info', 'No active cameras with RTSP/HTTP stream URLs found. Use <strong>Test Photo</strong> on a camera or add a stream URL.');
        } else {
          window.spSwalSuccess(
            `Scanned ${res.scanned_count} camera(s): ${res.succeeded} succeeded, ${res.failed} offline.`,
            'All Cameras Scanned'
          );
          setTimeout(() => window.location.reload(), 1200);
        }
      })
      .fail(function (xhr) {
        showCameraAlert('danger', xhr.responseJSON?.error || 'Bulk camera scan failed.');
      })
      .always(function () {
        $btn.prop('disabled', false).html(origHtml);
      });
  });
</script>
@endpush
