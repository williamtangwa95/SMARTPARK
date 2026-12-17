<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; }
    h2 { color: #0284c7; margin-bottom: 4px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border: 1px solid #cbd5e1; padding: 5px; text-align: left; }
    th { background: #f0f9ff; }
  </style>
</head>
<body>
  <h2>SmartPark Operational &amp; Revenue Report</h2>
  <p>Period: {{ $report['from']->format('Y-m-d') }} to {{ $report['to']->format('Y-m-d') }} | Total Revenue: <strong>{{ number_format($report['total_revenue'], 2) }} TZS</strong> (Cash: {{ number_format($report['cash_revenue'], 2) }} | Mobile Money: {{ number_format($report['mobile_money_revenue'], 2) }})</p>
  <table>
    <thead>
      <tr><th>Ticket</th><th>Location</th><th>Plate</th><th>Category</th><th>Entry</th><th>Exit</th><th>Hours</th><th>Amount (TZS)</th><th>Status</th></tr>
    </thead>
    <tbody>
      @foreach($report['sessions'] as $s)
      <tr>
        <td>{{ $s->ticket_number }}</td>
        <td>{{ $s->location?->name }}</td>
        <td>{{ $s->vehicle?->plate_number_raw }}</td>
        <td>{{ $s->category?->name }}</td>
        <td>{{ $s->entry_time?->format('Y-m-d H:i') }}</td>
        <td>{{ $s->exit_time?->format('Y-m-d H:i') ?? '-' }}</td>
        <td>{{ $s->billable_hours ?? '-' }}</td>
        <td>{{ number_format((float) $s->total_amount, 2) }}</td>
        <td>{{ strtoupper($s->session_status) }}</td>
      </tr>
      @endforeach
    </tbody>
  </table>
</body>
</html>
