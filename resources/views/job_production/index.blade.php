@extends('layouts.app')
@section('title', 'Production Orders')
@section('content')
@php $f = fn($v) => $v > 0.0005 ? number_format($v, 2) : '—'; @endphp
<div class="row"><div class="col">
  <section class="card">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title">Production Orders</h2>
      @can('production_orders.create')<a href="{{ route('job_production.create') }}" class="btn btn-primary">Start Production</a>@endcan
    </header>
    <div class="card-body">
      <form class="row g-2 mb-3">
        <div class="col-md-4"><input name="q" class="form-control form-control-sm" placeholder="Production #, job # or customer PO" value="{{ request('q') }}"></div>
        <div class="col-md-2"><select name="status" class="form-control form-control-sm"><option value="">All</option>
          @foreach(['Open', 'Closed'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-sm btn-outline-primary">Filter</button></div>
      </form>
      <div class="table-responsive">
      <table class="table table-bordered table-striped table-sm">
        <thead><tr><th>Production #</th><th>Job</th><th>Customer</th><th>Customer PO</th><th>Started</th>
          <th class="text-end">Unopened m</th><th class="text-end">Awaiting QC m</th><th class="text-end">QC passed m</th><th class="text-end">Remedy / reprocess m</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($orders as $o)
          @php $s = $summaries[$o->id]; @endphp
          <tr>
            <td><a href="{{ route('job_production.show', $o->id) }}">{{ $o->production_no }}</a></td>
            <td>{{ $o->job->job_no ?? '' }}</td><td>{{ $o->job->customer->name ?? '' }}</td><td>{{ $o->job->customer_po_number ?? '—' }}</td>
            <td>{{ $o->start_date?->format('d-M-Y') }}</td>
            <td class="text-end">{{ $f($s->sum('fresh')) }}</td>
            <td class="text-end">{{ $f($s->sum('opened')) }}</td>
            <td class="text-end">{{ $f($s->sum('qc_A') + $s->sum('qc_B') + $s->sum('qc_C')) }}</td>
            <td class="text-end">{{ $f($s->sum('remedy') + $s->sum('reprocess') + $s->sum('at_mill')) }}</td>
            <td><span class="badge bg-{{ $o->isOpen() ? 'primary' : 'secondary' }}">{{ $o->status }}</span></td>
          </tr>
        @empty
          <tr><td colspan="10" class="text-muted">No production orders yet. Start one from an approved customer job.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
      {{ $orders->links() }}
    </div>
  </section>
</div></div>
@endsection
