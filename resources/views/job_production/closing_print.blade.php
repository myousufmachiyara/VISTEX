<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $p->production_no }} — Job Closing Report</title>
@php $job = $p->job; @endphp
<style>
  :root { --g:#7a9563; --gd:#5f7a49; --gl:#eef2e8; --line:#cfd6c6; --ink:#2b2f33; }
  * { box-sizing:border-box; }
  body { font-family:"Segoe UI", Calibri, Arial, sans-serif; color:var(--ink); font-size:10.5px; margin:0; }
  .page { max-width:1120px; margin:0 auto; padding:18px 22px 30px; }
  .top { display:flex; justify-content:space-between; align-items:flex-start; border-bottom:2px solid var(--g); padding-bottom:8px; }
  .top img { height:46px; } .top h1 { margin:4px 0 2px; font-size:18px; letter-spacing:4px; color:var(--gd); text-align:right; } .top .sub { text-align:right; color:#6b7280; }
  .info { display:flex; flex-wrap:wrap; gap:4px 26px; margin:8px 0 2px; } .info b { color:var(--gd); }
  .cr { width:100%; border-collapse:collapse; } .cr th, .cr td { border:1px solid var(--line); padding:3px 5px; white-space:nowrap; }
  .cr th { background:var(--g); color:#fff; font-weight:600; font-size:9.5px; } .cr tfoot td { background:var(--gl); font-weight:700; } .cr tr.sub td { background:#f7f9f4; }
  .cr tr.tot td { font-weight:700; } .r { text-align:right; } .b { font-weight:700; } .mute { color:#8a939c; } .warn { color:#b45309; }
  .cr-h { color:var(--gd); letter-spacing:2px; font-size:11px; margin:12px 0 4px; text-transform:uppercase; } .cr-h small { text-transform:none; letter-spacing:0; color:#6b7280; font-weight:400; }
  .cr-tiles { display:grid; grid-template-columns:repeat(8, 1fr); gap:5px; margin-bottom:6px; }
  .cr-tile { border:1px solid var(--line); padding:4px 6px; } .cr-tile .t { font-size:8.5px; text-transform:uppercase; color:#6b7280; } .cr-tile .v { font-size:12.5px; font-weight:700; }
  .cr-tile .s { font-size:9px; } .cr-tile .h { display:none; }
  .cr-2 { display:grid; grid-template-columns:1fr 1fr; gap:16px; } .note { font-size:9px; color:#6b7280; margin-top:3px; }
  .sign { display:flex; gap:24px; margin-top:34px; } .sign div { flex:1; border-top:1px solid #999; text-align:center; padding-top:3px; color:#6b7280; }
  .noprint { position:fixed; right:16px; bottom:16px; } .noprint button { background:var(--g); color:#fff; border:0; padding:8px 16px; border-radius:4px; cursor:pointer; }
  @media print { .noprint { display:none; } .page { padding:0; max-width:none; } @page { size:A4 landscape; margin:8mm; } }
</style>
</head>
<body onload="setTimeout(() => window.print(), 300)">
<div class="noprint"><button onclick="window.print()">Print</button></div>
<div class="page">
  <div class="top">
    <img src="{{ asset('assets/img/vistex-logo.png') }}" alt="Vistex">
    <div><h1>JOB CLOSING REPORT</h1><div class="sub">{{ $p->production_no }} · {{ $p->status }}{{ $p->closed_at ? ' ' . $p->closed_at->format('d-M-Y') : '' }} · printed {{ now()->timezone('Asia/Karachi')->format('d-M-Y H:i') }}</div></div>
  </div>
  <div class="info">
    <span><b>Customer</b> {{ $job->customer->name ?? '' }}</span><span><b>PO #</b> {{ $job->customer_po_number }}</span><span><b>Job</b> {{ $job->job_no }}</span>
    <span><b>Lots</b> {{ implode(', ', $p->lotNumbers()) ?: '—' }}</span><span><b>Started</b> {{ $p->start_date?->format('d-M-Y') }}</span>
    @if($p->closing_remarks)<span><b>Remarks</b> {{ $p->closing_remarks }}</span>@endif
  </div>
  @include('job_production._closing_body')
  <div class="sign"><div>Prepared by</div><div>Production Manager</div><div>Accounts</div><div>Approved by</div></div>
</div>
</body>
</html>
