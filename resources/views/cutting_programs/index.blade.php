@extends('layouts.app')
@section('title', 'Cutting Program')
@section('content')
@php
  $n = fn($v, $d = 2) => $v === null ? '—' : ($d === 0 ? number_format((float) $v) : rtrim(rtrim(number_format((float) $v, $d), '0'), '.'));
  $byDate = $lines->groupBy(fn($l) => $l->planned_ship_date?->format('Y-m-d') ?? '');
@endphp
<div class="row"><div class="col">
  <section class="card">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <div>
        <h2 class="card-title mb-0">Cutting Program</h2>
        @if($lastImport)<div class="small text-muted">Last imported {{ $lastImport->created_at->format('d-M-Y H:i') }} by {{ $lastImport->user->name ?? '' }} — {{ $lastImport->file_name }}</div>@endif
      </div>
      @can('cutting_programs.create')<a href="{{ route('cutting_programs.import') }}" class="btn btn-primary"><i class="fa fa-file-excel"></i> Import Sheet</a>@endcan
    </header>
    <div class="card-body">
      <form class="row g-2 mb-3">
        <div class="col-6 col-md-2"><label class="small">Ship from</label><input type="date" name="from" class="form-control form-control-sm" value="{{ $f['from'] ?? '' }}"></div>
        <div class="col-6 col-md-2"><label class="small">Ship to</label><input type="date" name="to" class="form-control form-control-sm" value="{{ $f['to'] ?? '' }}"></div>
        <div class="col-6 col-md-2"><label class="small">Customer</label><select name="customer" class="form-control form-control-sm"><option value="">All</option>@foreach($customers as $c)<option @selected(($f['customer'] ?? '') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="small">PO</label><select name="po" class="form-control form-control-sm"><option value="">All</option>@foreach($pos as $c)<option @selected(($f['po'] ?? '') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="col-6 col-md-1"><label class="small">Article</label><select name="article" class="form-control form-control-sm"><option value="">All</option>@foreach($articles as $c)<option @selected(($f['article'] ?? '') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="small">SKU / design / consignee</label><input name="q" class="form-control form-control-sm" value="{{ $f['q'] ?? '' }}"></div>
        <div class="col-6 col-md-1"><label class="small">Show</label><select name="show" class="form-control form-control-sm">
          <option value="">Current</option><option value="removed" @selected(($f['show'] ?? '') === 'removed')>Not in sheet</option><option value="all" @selected(($f['show'] ?? '') === 'all')>All</option></select></div>
        <div class="col-12"><button class="btn btn-sm btn-outline-primary">Filter</button> <a href="{{ route('cutting_programs.index') }}" class="btn btn-sm btn-link">Clear</a></div>
      </form>
      @if($removedCount && ($f['show'] ?? '') !== 'removed')
        <div class="alert alert-warning py-2 small">{{ $removedCount }} line(s) are no longer in the latest sheet. <a href="{{ route('cutting_programs.index', ['show' => 'removed']) }}">Review them</a>.</div>
      @endif

      <div class="d-flex flex-wrap gap-4 mb-3 small">
        <div><strong>{{ $lines->count() }}</strong> lines</div>
        <div><strong>{{ $lines->pluck('po_number')->unique()->count() }}</strong> POs</div>
        <div><strong>{{ $n($lines->sum('total_yards')) }}</strong> yards</div>
        <div><strong>{{ $n($lines->sum('total_units'), 0) }}</strong> units</div>
      </div>

      <div class="table-responsive">
      <table class="table table-sm table-bordered small">
        <thead class="text-nowrap"><tr><th>PO</th><th>SKU</th><th>Design</th><th>Width</th><th>Quality</th><th>Article</th><th class="text-end">Put-up</th>
          <th class="text-end">Total yards</th><th class="text-end">Units</th><th>Direct / Drop</th><th>Consignee</th><th class="text-end">± Allow.</th><th>TP</th><th>Bolt / Tube</th><th>BellyBand</th><th></th></tr></thead>
        <tbody>
        @forelse($byDate as $date => $dl)
          <tr class="table-primary"><td colspan="16"><strong>Ship {{ $date ? \Carbon\Carbon::parse($date)->format('d-M-Y') : 'date not set' }}</strong>
            — {{ $dl->count() }} lines · {{ $n($dl->sum('total_yards')) }} yd · {{ $n($dl->sum('total_units'), 0) }} units</td></tr>
          @foreach($dl->groupBy('po_number') as $po => $pl)
            @php $first = $pl->first(); $job = $jobs[$po] ?? null; @endphp
            <tr class="table-light"><td colspan="16"><strong>{{ $first->customer_name }} — PO {{ $po }}</strong>
              · {{ $pl->count() }} lines · {{ $n($pl->sum('total_yards')) }} yd · {{ $n($pl->sum('total_units'), 0) }} units
              @if($job) · job <a href="{{ route('jobs.show', $job->id) }}">{{ $job->job_no }}</a>@else <span class="text-muted">· no customer job with this PO yet</span>@endif</td></tr>
            @foreach($pl as $l)
              <tr class="{{ $l->in_latest_sheet ? '' : 'text-muted' }}">
                <td>{{ $l->po_number }}</td><td class="text-nowrap">{{ $l->sku }}</td><td>{{ $l->design }}</td><td>{{ $l->width }}</td><td>{{ $l->quality }}</td>
                <td>{{ $l->article }}</td><td class="text-end text-nowrap">{{ $l->put_up_label }}</td>
                <td class="text-end">{{ $n($l->total_yards) }}</td><td class="text-end">{{ $n($l->total_units, 0) }}</td>
                <td>{{ $l->shipment_type ?: '—' }}</td><td>{{ $l->consignee ?: '—' }}</td>
                <td class="text-end">{{ $l->allowance_pct !== null ? $n($l->allowance_pct) . '%' : '—' }}</td>
                <td>{{ $l->tp_allowed ?: '—' }}</td><td>{{ $l->bolt_tube_size ?: '—' }}</td><td>{{ $l->belly_band ?: '—' }}</td>
                <td class="text-nowrap">
                  @if(!$l->in_latest_sheet)<span class="badge bg-warning text-dark">Not in sheet</span>@endif
                  @can('cutting_programs.delete')
                  <form method="POST" action="{{ route('cutting_programs.destroy', $l->id) }}" class="d-inline" onsubmit="return confirm('Delete this line?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 text-danger">Delete</button></form>
                  @endcan
                </td>
              </tr>
            @endforeach
          @endforeach
        @empty
          <tr><td colspan="16" class="text-muted">No cutting program yet. Import the sheet to start.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>
  </section>
</div></div>
@endsection
