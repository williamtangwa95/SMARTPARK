@extends('layouts.app')
@section('title', 'Reports & Audit Logs')
@section('content')
<style>
  .stat-pill { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 0.9rem 1.1rem; display: flex; align-items: center; gap: 0.85rem; height: 100%; }
  .stat-icon { width: 42px; height: 42px; border-radius: 10px; background: #f0f9ff; color: #0284c7; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0; }
  .rep-tabs .nav-link { color: #475569; font-weight: 600; border-radius: 10px; padding: 0.55rem 1.05rem; transition: all .15s ease; }
  .rep-tabs .nav-link:hover { background: #f0f9ff; color: #0284c7; }
  .rep-tabs .nav-link.active { background: #0ea5e9; color: #fff; box-shadow: 0 3px 10px rgba(14,165,233,.25); }
</style>

<!-- Compact Solid Sky-Blue Header Banner -->
<div class="sp-page-hero">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <div class="d-flex align-items-center flex-wrap gap-2">
        <h5 class="fw-bold mb-0"><i class="bi bi-file-earmark-bar-graph-fill me-1"></i>Reports &amp; Audit Analytics</h5>
        <span class="badge bg-white bg-opacity-25 text-white fw-semibold">{{ $report['from']->format('M d') }} &ndash; {{ $report['to']->format('M d, Y') }}</span>
      </div>
      <div class="small text-white-50 mt-1">
        {{ !empty($filters['location_id']) ? 'Filtered by selected branch' : 'All accessible branches' }} &bull; Revenue, sessions, OCR accuracy &amp; audit logs
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="{{ route('reports.export.pdf', $filters) }}" class="btn btn-light text-danger btn-sm fw-semibold px-3">
        <i class="bi bi-file-earmark-pdf-fill me-1"></i>Export PDF
      </a>
      <a href="{{ route('reports.export.excel', $filters) }}" class="btn btn-outline-light btn-sm fw-semibold px-3">
        <i class="bi bi-file-earmark-excel-fill me-1"></i>Export Excel (.xlsx)
      </a>
    </div>
  </div>
</div>

<!-- Filter Bar -->
<div class="sp-card p-3 mb-4">
  <form method="GET" action="{{ route('reports.index') }}" class="row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label small fw-semibold mb-1">Branch / Location</label>
      <select name="location_id" class="form-select form-select-sm">
        <option value="">All Accessible Branches</option>
        @foreach($accessibleLocations as $loc)
          <option value="{{ $loc->id }}" {{ (string)($filters['location_id'] ?? '') === (string)$loc->id ? 'selected' : '' }}>
            {{ $loc->name }}
          </option>
        @endforeach
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1">From Date</label>
      <input type="date" name="from" class="form-control form-control-sm" value="{{ $filters['from'] ?? $report['from']->format('Y-m-d') }}">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1">To Date</label>
      <input type="date" name="to" class="form-control form-control-sm" value="{{ $filters['to'] ?? $report['to']->format('Y-m-d') }}">
    </div>
    <div class="col-md-5 d-flex flex-wrap gap-2 justify-content-md-end">
      <a href="{{ route('reports.index', ['from' => now()->format('Y-m-d'), 'to' => now()->format('Y-m-d'), 'location_id' => $filters['location_id'] ?? null]) }}" class="btn btn-outline-secondary btn-sm">Today</a>
      <a href="{{ route('reports.index', ['from' => now()->startOfWeek()->format('Y-m-d'), 'to' => now()->format('Y-m-d'), 'location_id' => $filters['location_id'] ?? null]) }}" class="btn btn-outline-secondary btn-sm">This Week</a>
      <a href="{{ route('reports.index', ['from' => now()->startOfMonth()->format('Y-m-d'), 'to' => now()->format('Y-m-d'), 'location_id' => $filters['location_id'] ?? null]) }}" class="btn btn-outline-secondary btn-sm">This Month</a>
      <button type="submit" class="btn btn-sky btn-sm px-3"><i class="bi bi-funnel me-1"></i>Apply</button>
    </div>
  </form>
</div>

<!-- Executive KPI Summary Strip -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="stat-pill">
      <div class="stat-icon text-success" style="background:#f0fdf4;"><i class="bi bi-cash-coin"></i></div>
      <div>
        <div class="small text-muted">Total Revenue</div>
        <div class="fs-5 fw-bold text-success lh-sm">{{ number_format($report['total_revenue'], 0) }} TZS</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-pill">
      <div class="stat-icon"><i class="bi bi-wallet2"></i></div>
      <div class="small">
        <div class="text-muted">Cash vs. Mobile Money</div>
        <div class="fw-bold">Cash: {{ number_format($report['cash_revenue'], 0) }}</div>
        <div class="text-primary fw-semibold">Snippe: {{ number_format($report['mobile_money_revenue'], 0) }}</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-pill">
      <div class="stat-icon" style="background:#eef2ff;color:#4f46e5;"><i class="bi bi-arrow-left-right"></i></div>
      <div>
        <div class="small text-muted">Entries / Exits</div>
        <div class="fs-5 fw-bold lh-sm">{{ $report['entries_count'] }} / {{ $report['exits_count'] }}</div>
        <div class="small text-muted">{{ $report['active_count'] }} active now</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="stat-pill">
      <div class="stat-icon text-warning" style="background:#fffbeb;"><i class="bi bi-upc-scan"></i></div>
      <div>
        <div class="small text-muted">ANPR / OCR Scans</div>
        <div class="fs-5 fw-bold lh-sm">{{ $report['ocr_stats']['total_scans'] }}</div>
        <div class="small text-muted">{{ $report['ocr_stats']['verified_scans'] }} verified &bull; {{ $report['ocr_stats']['corrected_scans'] }} corrected</div>
      </div>
    </div>
  </div>
</div>

<!-- Tabbed Reports Workspace -->
<div class="sp-card p-3 p-md-4">
  <ul class="nav nav-pills rep-tabs flex-wrap gap-2 pb-3 mb-4 border-bottom" id="reportTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#rep-sessions" type="button" data-tab-key="sessions">
        <i class="bi bi-car-front me-1"></i>Parking Sessions <span class="badge bg-light text-dark ms-1">{{ $report['sessions']->count() }}</span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" data-bs-toggle="pill" data-bs-target="#rep-revenue" type="button" data-tab-key="revenue">
        <i class="bi bi-bar-chart-line me-1"></i>Revenue Breakdown
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link" data-bs-toggle="pill" data-bs-target="#rep-audit" type="button" data-tab-key="audit">
        <i class="bi bi-shield-lock me-1"></i>Audit Logs <span class="badge bg-light text-dark ms-1">{{ $report['audit_logs']->count() }}</span>
      </button>
    </li>
  </ul>

  <div class="tab-content">
    <!-- TAB 1: PARKING SESSIONS -->
    <div class="tab-pane fade show active" id="rep-sessions" role="tabpanel">
      <div class="row g-2 align-items-center mb-3">
        <div class="col-md-5">
          <div class="input-group input-group-sm">
            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
            <input type="text" id="sessionSearch" class="form-control" placeholder="Search ticket, plate, branch, or category...">
          </div>
        </div>
        <div class="col-md-7 d-flex justify-content-md-end">
          <select id="sessionStatusFilter" class="form-select form-select-sm" style="max-width: 200px;">
            <option value="ALL">All Statuses</option>
            <option value="active">Active</option>
            <option value="pending_payment">Pending Payment</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Ticket</th>
              <th>Plate</th>
              <th>Branch &amp; Category</th>
              <th>Entry Time</th>
              <th>Exit Time</th>
              <th class="text-center">Hours</th>
              <th class="text-end">Amount (TZS)</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody id="sessionsTableBody">
            @forelse($report['sessions'] as $s)
            @php
              $statusBadge = match($s->session_status) {
                'completed' => 'bg-success-subtle text-success border border-success-subtle',
                'active' => 'bg-info-subtle text-dark border border-info-subtle',
                'pending_payment' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                default => 'bg-secondary-subtle text-secondary',
              };
            @endphp
            <tr class="session-row"
                data-search="{{ strtolower($s->ticket_number . ' ' . ($s->vehicle?->plate_number_raw ?? '') . ' ' . ($s->location?->name ?? '') . ' ' . ($s->category?->name ?? '')) }}"
                data-status="{{ $s->session_status }}">
              <td class="small font-monospace text-nowrap">{{ $s->ticket_number }}</td>
              <td class="text-nowrap">
                <div class="d-inline-flex align-items-center gap-1">
                  <span class="plate-badge">{{ $s->vehicle?->plate_number_raw ?? '-' }}</span>
                  @if($s->vehicle?->plate_number_raw)
                    <button type="button" class="btn-copy-plate" data-plate="{{ $s->vehicle->plate_number_raw }}" title="Copy plate number" aria-label="Copy plate {{ $s->vehicle->plate_number_raw }}">
                      <i class="bi bi-clipboard"></i>
                    </button>
                  @endif
                </div>
              </td>
              <td class="small">
                <div class="fw-semibold">{{ $s->location?->name ?? '-' }}</div>
                <div class="text-muted">{{ $s->category?->name ?? '-' }} &bull; {{ number_format((float)$s->entry_hourly_rate, 0) }} TZS/hr</div>
              </td>
              <td class="small text-nowrap">{{ $s->entry_time?->format('Y-m-d H:i') ?? '-' }}</td>
              <td class="small text-nowrap">{{ $s->exit_time?->format('Y-m-d H:i') ?? '—' }}</td>
              <td class="text-center fw-semibold">{{ $s->billable_hours ?? '—' }}</td>
              <td class="text-end fw-bold text-nowrap">{{ number_format((float)$s->total_amount, 0) }}</td>
              <td><span class="badge rounded-pill px-2 py-1 {{ $statusBadge }}">{{ strtoupper(str_replace('_', ' ', $s->session_status)) }}</span></td>
            </tr>
            @empty
            <tr><td colspan="8" class="text-center text-muted py-4">No parking sessions recorded for the selected period.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <!-- TAB 2: REVENUE BREAKDOWN -->
    <div class="tab-pane fade" id="rep-revenue" role="tabpanel">
      <div class="row g-4">
        <div class="col-lg-6">
          <div class="border rounded-3 p-3 h-100">
            <h6 class="fw-bold mb-3"><i class="bi bi-building me-1 text-primary"></i>Revenue by Branch</h6>
            @php $maxLocRev = max(1, (float) $report['revenue_by_location']->max('revenue')); @endphp
            @forelse($report['revenue_by_location'] as $row)
              @php $pct = round(((float)$row->revenue / $maxLocRev) * 100); @endphp
              <div class="mb-3">
                <div class="d-flex justify-content-between small mb-1">
                  <span class="fw-semibold">{{ $row->location?->name ?? 'Branch #'.$row->location_id }} <span class="text-muted">({{ $row->tx_count }} tx)</span></span>
                  <span class="fw-bold text-success">{{ number_format((float)$row->revenue, 0) }} TZS</span>
                </div>
                <div class="progress" style="height: 8px;"><div class="progress-bar bg-info" style="width: {{ $pct }}%"></div></div>
              </div>
            @empty
              <p class="text-muted small mb-0">No completed payments in this period.</p>
            @endforelse
          </div>
        </div>

        <div class="col-lg-6">
          <div class="border rounded-3 p-3 h-100">
            <h6 class="fw-bold mb-3"><i class="bi bi-tags me-1 text-primary"></i>Revenue by Vehicle Category</h6>
            @php $maxCatRev = max(1, (float) $report['revenue_by_category']->max('revenue')); @endphp
            @forelse($report['revenue_by_category'] as $row)
              @php $pct = round(((float)$row->revenue / $maxCatRev) * 100); @endphp
              <div class="mb-3">
                <div class="d-flex justify-content-between small mb-1">
                  <span class="fw-semibold">{{ $row->category?->name ?? 'Category #'.$row->vehicle_category_id }} <span class="text-muted">({{ $row->session_count }} sessions)</span></span>
                  <span class="fw-bold text-primary">{{ number_format((float)$row->revenue, 0) }} TZS</span>
                </div>
                <div class="progress" style="height: 8px;"><div class="progress-bar bg-primary" style="width: {{ $pct }}%"></div></div>
              </div>
            @empty
              <p class="text-muted small mb-0">No paid sessions in this period.</p>
            @endforelse
          </div>
        </div>
      </div>
    </div>

    <!-- TAB 3: AUDIT LOGS -->
    <div class="tab-pane fade" id="rep-audit" role="tabpanel">
      <div class="mb-3" style="max-width: 340px;">
        <div class="input-group input-group-sm">
          <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
          <input type="text" id="auditSearch" class="form-control" placeholder="Filter audit logs by action, user, or reason...">
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>Timestamp</th>
              <th>Action</th>
              <th>Performed By</th>
              <th>Reason / Notes</th>
              <th>IP Address</th>
            </tr>
          </thead>
          <tbody>
            @forelse($report['audit_logs'] as $log)
            <tr class="audit-row" data-search="{{ strtolower($log->action . ' ' . ($log->user?->name ?? 'system') . ' ' . ($log->reason ?? '')) }}">
              <td class="text-nowrap text-muted">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
              <td><span class="badge bg-light text-dark border font-monospace">{{ $log->action }}</span></td>
              <td class="fw-semibold">{{ $log->user?->name ?? 'System / Webhook' }}</td>
              <td>{{ $log->reason ?: '—' }}</td>
              <td class="font-monospace text-muted">{{ $log->ip_address ?: '—' }}</td>
            </tr>
            @empty
            <tr><td colspan="5" class="text-center text-muted py-4">No audit events recorded yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function($){
  const savedTab = localStorage.getItem('smartpark_report_tab');
  if (savedTab) {
    const btn = document.querySelector(`#reportTabs button[data-tab-key="${savedTab}"]`);
    if (btn) new bootstrap.Tab(btn).show();
  }
  $('#reportTabs button[data-bs-toggle="pill"]').on('shown.bs.tab', function(e){
    localStorage.setItem('smartpark_report_tab', $(e.target).data('tab-key'));
  });

  function filterSessions() {
    const q = ($('#sessionSearch').val() || '').trim().toLowerCase();
    const st = $('#sessionStatusFilter').val();
    $('.session-row').each(function(){
      $(this).toggle($(this).data('search').includes(q) && (st === 'ALL' || $(this).data('status') === st));
    });
  }
  $('#sessionSearch').on('input', filterSessions);
  $('#sessionStatusFilter').on('change', filterSessions);

  $('#auditSearch').on('input', function(){
    const q = ($(this).val() || '').trim().toLowerCase();
    $('.audit-row').each(function(){
      $(this).toggle($(this).data('search').includes(q));
    });
  });
})(jQuery);
</script>
@endpush
