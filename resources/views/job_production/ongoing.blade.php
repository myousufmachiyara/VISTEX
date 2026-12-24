@extends('layouts.app')
@section('title', 'Ongoing Production')
@section('content')
@php
  $m = fn($v) => $v > 0.0005 ? number_format($v, 0) : '—';
  $late = $rows->filter(fn($r) => $r->left !== null && $r->left < 0)->count();
  $soon = $rows->filter(fn($r) => $r->left !== null && $r->left >= 0 && $r->left <= 14)->count();
@endphp
<div class="row"><div class="col">
  <section class="card">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title">Ongoing Production Orders</h2>
      <div>
        <a href="{{ route('job_production.index') }}" class="btn btn-sm btn-outline-secondary">All production orders</a>
        @can('production_orders.create')<a href="{{ route('job_production.create') }}" class="btn btn-sm btn-primary">Start Production</a>@endcan
      </div>
    </header>
    <div class="card-body">
      <div class="d-flex flex-wrap gap-2 mb-3">
        <div class="border rounded px-3 py-2"><small class="text-muted d-block">Running</small><strong class="fs-5">{{ $rows->count() }}</strong></div>
        <div class="border rounded px-3 py-2"><small class="text-muted d-block">Past delivery date</small><strong class="fs-5 text-danger">{{ $late }}</strong></div>
        <div class="border rounded px-3 py-2"><small class="text-muted d-block">Due in 14 days</small><strong class="fs-5 text-warning">{{ $soon }}</strong></div>
        <div class="border rounded px-3 py-2"><small class="text-muted d-block">Pieces ordered / packed</small><strong class="fs-5">{{ number_format($rows->sum('ordered')) }} / {{ number_format($rows->sum('packed')) }}</strong></div>
        <form class="ms-auto d-flex gap-2 align-items-center">
          <input name="q" class="form-control form-control-sm" placeholder="Production #, job #, customer, PO" value="{{ request('q') }}">
          <button class="btn btn-sm btn-outline-primary">Search</button>
        </form>
      </div>
      <div class="table-responsive">
      <table class="table table-bordered table-sm align-middle">
        <thead class="table-light"><tr>
          <th>Production #</th><th>Job / Customer</th><th>Customer PO</th><th>Started</th><th>Delivery</th>
          <th class="text-end">Ordered m</th><th class="text-end">Pcs ordered</th><th style="min-width:150px">Packed</th><th class="text-end">Dispatched pcs</th>
          <th class="text-end">Fabric to open/QC m</th><th class="text-end">QC passed m</th><th class="text-end">Remedy / reprocess m</th>
          @if($rows->sum('expenses') > 0)<th class="text-end">Expenses</th>@endif
        </tr></thead>
        <tbody>
        @forelse($rows as $r)
          @php $o = $r->o; @endphp
          <tr class="{{ $r->left !== null && $r->left < 0 ? 'table-danger' : ($r->left !== null && $r->left <= 14 ? 'table-warning' : '') }}">
            <td><a href="{{ route('job_production.show', $o->id) }}"><strong>{{ $o->production_no }}</strong></a></td>
            <td>{{ $o->job->job_no ?? '' }}<br><small class="text-muted">{{ $o->job->customer->name ?? '' }}</small></td>
            <td>{{ $o->job->customer_po_number ?? '—' }}</td>
            <td>{{ $o->start_date?->format('d-M-Y') }}<br><small class="text-muted">{{ $r->days !== null ? $r->days . ' days' : '' }}</small></td>
            <td>
              @if($r->due){{ $r->due->format('d-M-Y') }}<br>
                <small class="{{ $r->left < 0 ? 'text-danger fw-bold' : 'text-muted' }}">{{ $r->left < 0 ? abs($r->left) . ' days late' : ($r->left === 0 ? 'today' : $r->left . ' days left') }}</small>
              @else — @endif
            </td>
            <td class="text-end">{{ $m($r->ordered_m) }}</td>
            <td class="text-end">{{ $r->ordered ? number_format($r->ordered) : '—' }}</td>
            <td>
              @if($r->pct !== null)
                <div class="progress" style="height:16px"><div class="progress-bar {{ $r->pct >= 100 ? 'bg-success' : '' }}" style="width:{{ $r->pct }}%">{{ $r->pct }}%</div></div>
                <small class="text-muted">{{ number_format($r->packed) }} pcs</small>
              @else <small class="text-muted">{{ $r->packed ? number_format($r->packed) . ' pcs' : '—' }}</small> @endif
            </td>
            <td class="text-end">{{ $r->sent ? number_format($r->sent) : '—' }}</td>
            <td class="text-end">{{ $m($r->fabric) }}</td>
            <td class="text-end">{{ $m($r->qc) }}</td>
            <td class="text-end">{{ $m($r->remedy) }}</td>
            @if($rows->sum('expenses') > 0)<td class="text-end">{{ $r->expenses ? number_format($r->expenses, 2) : '—' }}</td>@endif
          </tr>
        @empty
          <tr><td colspan="13" class="text-muted">No production order is running.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
      <small class="text-muted">Sorted by delivery date. Red = past delivery date, yellow = due within 14 days. Packed % = packed pieces ÷ pieces ordered.</small>
    </div>
  </section>
</div></div>
@endsection
