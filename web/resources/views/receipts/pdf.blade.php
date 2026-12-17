<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
    .header { text-align: center; border-bottom: 2px solid #0284c7; padding-bottom: 8px; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    td { padding: 5px 4px; border-bottom: 1px solid #e2e8f0; }
    .label { color: #475569; font-weight: bold; width: 42%; }
    .total { font-size: 15px; font-weight: bold; color: #0284c7; }
  </style>
</head>
<body>
  <div class="header">
    @if(file_exists(public_path('images/smartpark-logo.png')))
      <img src="{{ public_path('images/smartpark-logo.png') }}" alt="SmartPark" style="height:34px;margin-bottom:4px;"><br>
    @endif
    <h2 style="margin:0;">{{ $receipt->business?->name ?? 'SmartPark' }}</h2>
    <div>{{ $receipt->location?->name }}</div>
    <small>Receipt #: {{ $receipt->receipt_number }}</small>
  </div>
  <table>
    <tr><td class="label">Vehicle Plate</td><td><strong>{{ $receipt->session?->vehicle?->plate_number_raw }}</strong></td></tr>
    <tr><td class="label">Vehicle Category</td><td>{{ $receipt->session?->category?->name }}</td></tr>
    @php
      $tz = $receipt->business?->timezone ?? config('app.timezone', 'Africa/Dar_es_Salaam');
      $entryDt = $receipt->session?->entry_time?->copy()->setTimezone($tz);
      $exitDt = $receipt->session?->exit_time?->copy()->setTimezone($tz);
      $issuedDt = $receipt->issued_at?->copy()->setTimezone($tz);
      $durText = '-';
      if ($entryDt && $exitDt) {
          $mins = max(0, (int) floor($entryDt->diffInSeconds($exitDt, false) / 60));
          $h = intdiv($mins, 60);
          $m = $mins % 60;
          $durText = $h > 0 ? "{$h} hr {$m} min" : "{$m} min";
      }
    @endphp
    <tr><td class="label">Entry Time ({{ $tz }})</td><td>{{ $entryDt?->format('Y-m-d H:i:s') }}</td></tr>
    <tr><td class="label">Exit Time ({{ $tz }})</td><td>{{ $exitDt?->format('Y-m-d H:i:s') ?? 'Active' }}</td></tr>
    <tr><td class="label">Parking Duration</td><td>{{ $durText }}</td></tr>
    <tr><td class="label">Billable Hours (Ceil)</td><td>{{ $receipt->session?->billable_hours ?? 1 }} hr(s)</td></tr>
    <tr><td class="label">Hourly Rate (Locked at Entry)</td><td>{{ number_format((float) $receipt->session?->entry_hourly_rate, 2) }} TZS</td></tr>
    <tr><td class="label">Total Amount</td><td class="total">{{ number_format((float) $receipt->session?->total_amount, 2) }} TZS</td></tr>
    <tr><td class="label">Payment Method</td><td>{{ strtoupper($receipt->payment?->method ?? $receipt->receipt_type) }}</td></tr>
    <tr><td class="label">Payment Reference</td><td>{{ $receipt->payment?->reference ?? '-' }}</td></tr>
    <tr><td class="label">Attendant</td><td>{{ $receipt->issuer?->name ?? '-' }}</td></tr>
    <tr><td class="label">Issued At ({{ $tz }})</td><td>{{ $issuedDt?->format('Y-m-d H:i:s') }}</td></tr>
  </table>
</body>
</html>
