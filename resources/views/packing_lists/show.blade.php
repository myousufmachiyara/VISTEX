@extends('layouts.app')
@section('title', 'Packing List ' . $pl->packing_no)
@section('content')
@php
  $draft = $pl->isDraft();
  $canEdit = auth()->user()->can('production_orders.edit') && $p->isOpen();
  $f = fn($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ','), '0'), '.');
@endphp
<style>
  .pl-table { border-collapse: collapse; width: 100%; font-size: 12px; } .pl-table th, .pl-table td { border: 1px solid #ccc; padding: 3px 6px; white-space: nowrap; }
  .pl-table th { background: #f1f1f1; } .pl-table .r { text-align: right; } .pl-table .c { text-align: center; }
  .pl-table .sub td { font-weight: 600; background: #f8f8f8; } .pl-table .tot td { font-weight: 700; background: #eee; }
</style>
<div class="row"><div class="col">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  <section class="card mb-3">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title mb-0">Packing List {{ $pl->packing_no }} <span class="badge bg-{{ $draft ? 'warning text-dark' : 'success' }} ms-1">{{ $pl->status }}</span>
        <small class="text-muted">{{ \App\Models\PackingList::LAYOUTS[$pl->layout] }}</small></h2>
      <div class="d-flex flex-wrap gap-1">
        <a href="{{ route('job_production.packing.print', [$p->id, $pl->id]) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fa fa-print"></i> Packing List</a>
        <a href="{{ route('job_production.packing.consumption', [$p->id, $pl->id]) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fa fa-print"></i> Consumption</a>
        @if($canEdit && $draft)
          <a href="{{ route('job_production.packing.edit', [$p->id, $pl->id]) }}" class="btn btn-sm btn-outline-primary">Edit</a>
          <form method="POST" action="{{ route('job_production.packing.finalize', [$p->id, $pl->id]) }}" onsubmit="return confirm('Finalize {{ $pl->packing_no }}? Cut pieces move to packed stock and the packaging is deducted.')">@csrf<button class="btn btn-sm btn-success">Finalize</button></form>
          @can('production_orders.delete')<form method="POST" action="{{ route('job_production.packing.destroy', [$p->id, $pl->id]) }}" onsubmit="return confirm('Delete draft {{ $pl->packing_no }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>@endcan
        @elseif($canEdit && !$pl->activeDispatch())
          <form method="POST" action="{{ route('job_production.packing.reopen', [$p->id, $pl->id]) }}" onsubmit="return confirm('Put {{ $pl->packing_no }} back to draft? Its stock moves and packaging deduction are reversed.')">@csrf<button class="btn btn-sm btn-outline-warning">Back to Draft</button></form>
        @endif
        <a href="{{ route('job_production.show', $p->id) }}#packing" class="btn btn-sm btn-default">Back</a>
      </div>
    </header>
    <div class="card-body">
      <div class="row small mb-2">
        <div class="col-md-2"><strong>Date:</strong> {{ $pl->packing_date->format('d-M-Y') }}</div>
        <div class="col-md-3"><strong>Customer:</strong> {{ $p->job->customer->name ?? '' }}</div>
        <div class="col-md-2"><strong>PO #:</strong> {{ $p->job->customer_po_number }}</div>
        <div class="col-md-2"><strong>Ship to:</strong> {{ $pl->ship_to ?: '—' }}</div>
        <div class="col-md-3"><strong>Collection:</strong> {{ $pl->collection ?: '—' }}</div>
      </div>
      <div class="row small mb-3">
        <div class="col-md-2"><strong>{{ $pl->package_label }}:</strong> {{ $pl->total_packages }}</div>
        @if($pl->isBolting())<div class="col-md-2"><strong>Bolts:</strong> {{ $f($pl->total_bolts) }}</div>@endif
        <div class="col-md-2"><strong>Yards:</strong> {{ number_format($pl->total_yards, 2) }}</div>
        <div class="col-md-3"><strong>Packed at:</strong> {{ $pl->location->name ?? '' }}</div>
        <div class="col-md-3">@if(!$draft)<strong>Finalized:</strong> {{ $pl->finalized_at?->format('d-M-Y H:i') }} by {{ $pl->finalizer->name ?? '' }}@endif</div>
      </div>
      <div class="table-responsive">@include('packing_lists._table')</div>
    </div>
  </section>

  @if(!$draft)
  @php $disp = $pl->dispatches->sortByDesc('id'); $active = $disp->firstWhere('status', '!=', \App\Models\StockMovement::REJECTED); @endphp
  <section class="card mb-3" id="dispatch">
    <header class="card-header"><h2 class="card-title">Dispatch &amp; invoice</h2></header>
    <div class="card-body small">
      @if($active)
        <p class="mb-1">Gate pass <a href="{{ route('stock_movements.show', $active->id) }}"><strong>{{ $active->movement_no }}</strong></a>
          · {{ $active->movement_date->format('d-M-Y') }}
          <span class="badge bg-{{ $active->status === \App\Models\StockMovement::RECEIVED ? 'success' : 'warning text-dark' }}">{{ $active->status_label }}</span></p>
        @if($active->status !== \App\Models\StockMovement::RECEIVED)
          <p class="text-muted mb-0">Next: the warehouse in-charge approves the gate pass, then the gatekeeper checks it out — the packed stock leaves and cost of goods sold is posted.</p>
        @elseif($pl->invoice)
          <p class="mb-0">Invoiced on <a href="{{ route('customer_invoices.show', $pl->invoice->id) }}"><strong>{{ $pl->invoice->invoice_no }}</strong></a>
            ({{ $pl->invoice->currency }} {{ number_format($pl->invoice->total, 2) }}, {{ $pl->invoice->status_label }}).</p>
        @else
          <p class="mb-1">Delivered — not invoiced yet.</p>
          @can('customer_invoices.create')<a href="{{ route('job_production.invoice.create', [$p->id, 'lists' => [$pl->id]]) }}" class="btn btn-sm btn-primary">Commercial invoice</a>@endcan
        @endif
      @elseif($canEdit)
        <form method="POST" action="{{ route('job_production.packing.dispatch', [$p->id, $pl->id]) }}" class="row g-2 align-items-end"
              onsubmit="return confirm('Create a dispatch gate pass for {{ $pl->packing_no }} ({{ $pl->total_packages }} {{ strtolower($pl->package_label) }})?')">
          @csrf
          <div class="col-md-2"><label class="form-label">Dispatch date</label><input type="date" name="dispatch_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required></div>
          <div class="col-md-6"><label class="form-label">Remarks (container, vehicle…)</label><input name="remarks" class="form-control form-control-sm" maxlength="500"></div>
          <div class="col-md-3"><button class="btn btn-sm btn-success">Create dispatch gate pass</button></div>
        </form>
        <div class="text-muted mt-1">Takes exactly this list's packed goods from {{ $pl->location->name ?? 'the warehouse' }}.</div>
      @else
        <p class="text-muted mb-0">Not dispatched yet.</p>
      @endif
      @foreach($disp->where('status', \App\Models\StockMovement::REJECTED) as $r)
        <div class="text-muted">Rejected gate pass {{ $r->movement_no }}{{ $r->rejection_reason ? ' — ' . $r->rejection_reason : '' }}</div>
      @endforeach
    </div>
  </section>
  @endif

  <section class="card mb-4">
    <header class="card-header"><h2 class="card-title">Packaging used</h2></header>
    <div class="card-body">
      <table class="table table-sm table-bordered small mb-0">
        <thead><tr><th>SKU #</th><th>Item</th><th>UOM</th><th class="text-end">Qty used</th><th class="text-end">Cost</th></tr></thead>
        <tbody>
        @forelse($pl->consumptions as $c)
          <tr><td>{{ $c->product->sku ?? '' }}</td><td>{{ $c->product->name ?? '' }}</td><td>{{ $c->product->measurementUnit->name ?? '' }}</td>
            <td class="text-end">{{ $f($c->quantity) }}</td><td class="text-end">{{ $draft ? '—' : number_format($c->amount, 2) }}</td></tr>
        @empty
          <tr><td colspan="5" class="text-muted">No packaging recorded.</td></tr>
        @endforelse
        </tbody>
        @if(!$draft && $pl->packaging_amount > 0)<tfoot><tr class="fw-bold"><td colspan="4" class="text-end">Added to the packed goods' cost</td><td class="text-end">{{ number_format($pl->packaging_amount, 2) }}</td></tr></tfoot>@endif
      </table>
      @if($draft)<div class="small text-muted mt-1">Stock is not touched until the list is finalized.</div>@endif
    </div>
  </section>
</div></div>
@endsection
