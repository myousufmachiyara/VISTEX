@extends('layouts.app')
@section('title', 'Closing Report — ' . $p->production_no)
@section('content')
@php $job = $p->job; $open = $p->isOpen(); @endphp
<style>
  .cr { width:100%; border-collapse:collapse; font-size:12px; } .cr th, .cr td { border:1px solid #d9dee3; padding:4px 7px; white-space:nowrap; }
  .cr th { background:#f3f5f7; font-weight:600; } .cr tfoot td { font-weight:700; background:#eef1f4; } .cr tr.sub td { font-weight:500; background:#f7f8fa; }
  .cr tr.tot td { font-weight:700; } .cr .r { text-align:right; } .cr .b { font-weight:600; } .mute { color:#8a939c; } .warn { color:#b45309; }
  .cr-h { font-size:14px; font-weight:700; margin:18px 0 6px; } .cr-h small { font-weight:400; color:#8a939c; }
  .cr-tiles { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:8px; margin-bottom:10px; }
  .cr-tile { border:1px solid #d9dee3; border-radius:6px; padding:8px 10px; } .cr-tile .t { font-size:11px; color:#6b7280; text-transform:uppercase; letter-spacing:.5px; }
  .cr-tile .v { font-size:17px; font-weight:700; } .cr-tile .s { font-size:11px; } .cr-tile .h { font-size:10px; color:#9aa3ab; }
  .cr-2 { display:grid; grid-template-columns:1fr 1fr; gap:20px; } @media (max-width: 900px) { .cr-2 { grid-template-columns:1fr; } }
  .cr-scroll { overflow-x:auto; } .note { font-size:11px; color:#6b7280; margin-top:4px; }
</style>
<div class="row"><div class="col">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  <section class="card mb-3">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title mb-0">Job Closing Report — {{ $p->production_no }} <span class="badge bg-{{ $open ? 'primary' : 'secondary' }} ms-1">{{ $p->status }}</span></h2>
      <div class="d-flex gap-1">
        <a href="{{ route('job_production.closing.print', $p->id) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fa fa-print"></i> Print</a>
        <a href="{{ route('job_production.show', $p->id) }}" class="btn btn-sm btn-default">Back to production</a>
      </div>
    </header>
    <div class="card-body">
      <div class="row small mb-2">
        <div class="col-md-3"><strong>Customer:</strong> {{ $job->customer->name ?? '' }}</div>
        <div class="col-md-2"><strong>PO #:</strong> {{ $job->customer_po_number }}</div>
        <div class="col-md-2"><strong>Job:</strong> {{ $job->job_no }}</div>
        <div class="col-md-2"><strong>Lots:</strong> {{ implode(', ', $p->lotNumbers()) ?: '—' }}</div>
        <div class="col-md-3"><strong>Started:</strong> {{ $p->start_date?->format('d-M-Y') }}</div>
      </div>
      @include('job_production._closing_body')
    </div>
  </section>

  {{-- Close / reopen --}}
  <section class="card mb-4" id="close">
    <header class="card-header"><h2 class="card-title">Close production order</h2></header>
    <div class="card-body small">
      @if(!$open)
        <p class="mb-2">Closed {{ $p->closed_at?->format('d-M-Y H:i') }} by {{ $p->closer->name ?? '' }}.@if($p->closing_remarks) <br><strong>Remarks:</strong> {{ $p->closing_remarks }}@endif</p>
        @can('production_orders.delete')
        <form method="POST" action="{{ route('job_production.reopen', $p->id) }}" onsubmit="return confirm('Reopen {{ $p->production_no }}?')">@csrf<button class="btn btn-sm btn-outline-warning">Reopen</button></form>
        @endcan
      @elseif($r['blockers'])
        <p class="mb-1 fw-bold">Not ready to close:</p>
        <ul class="mb-0">@foreach($r['blockers'] as $b)<li>{{ $b }}</li>@endforeach</ul>
      @elseif(auth()->user()->can('production_orders.edit'))
        <form method="POST" action="{{ route('job_production.close', $p->id) }}" onsubmit="return confirm('Close {{ $p->production_no }}? No more kanta, QC, cutting or packing can be recorded.')">
          @csrf
          <p class="mb-2">Nothing is in progress. Unopened packs, leftover and usable pieces stay in stock under lot {{ implode(', ', $p->lotNumbers()) }}.</p>
          @if($r['qc_left']->isNotEmpty())
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="qc_to_leftover" value="1" id="qcLeft">
              <label class="form-check-label" for="qcLeft">Move the QC-passed fabric not cut ({{ number_format($r['qc_left']->sum('qty'), 2) }} m:
                {{ $r['qc_left']->map(fn($x) => "{$x['lot_no']} {$x['grade']} " . number_format($x['qty'], 2) . ' m')->implode(', ') }}) to leftover</label>
            </div>
          @endif
          <div class="mb-2" style="max-width:600px"><label class="form-label">Closing remarks</label><textarea name="closing_remarks" class="form-control form-control-sm" rows="2" maxlength="1000"></textarea></div>
          <button class="btn btn-sm btn-danger">Close production order</button>
        </form>
      @endif
    </div>
  </section>
</div></div>
@endsection
