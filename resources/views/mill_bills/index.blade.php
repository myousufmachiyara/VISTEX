@extends('layouts.app')
@section('title', 'Mill Bills')
@section('content')
<div class="row"><div class="col">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  <section class="card">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title">Mill Bills</h2>
      <div class="d-flex flex-wrap gap-2">
        <form method="GET" class="d-flex gap-2">
          <select name="vendor_id" class="form-control" onchange="this.form.submit()"><option value="">All mills</option>
            @foreach($vendors as $v)<option value="{{ $v->id }}" @selected(request('vendor_id') == $v->id)>{{ $v->name }}</option>@endforeach</select>
          <select name="status" class="form-control" onchange="this.form.submit()"><option value="">All</option>
            @foreach(['Posted', 'Cancelled'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select>
        </form>
        @can('mill_bills.create')<a href="{{ route('mill_bills.create') }}" class="btn btn-primary">Enter Mill Bill</a>@endcan
      </div>
    </header>
    <div class="card-body">
      @if($waiting->isNotEmpty())
        <div class="alert alert-info small py-2">GRNs waiting for the mill's bill:
          @foreach($waiting as $vid => $n)
            <a href="{{ route('mill_bills.create', ['vendor_id' => $vid]) }}" class="ms-2">{{ $vendors->firstWhere('id', $vid)->name ?? "#$vid" }} ({{ $n }})</a>
          @endforeach
        </div>
      @endif
      <div class="table-responsive">
      <table class="table table-bordered table-striped small">
        <thead><tr><th>Date</th><th>Bill #</th><th>Mill</th><th>Mill's bill #</th><th class="text-end">Meters</th><th class="text-end">Charge</th>
          <th class="text-end">GST</th><th class="text-end">Total</th><th>Due</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($bills as $b)
          <tr class="{{ $b->isCancelled() ? 'text-muted' : '' }}">
            <td>{{ $b->bill_date->format('d-M-Y') }}</td><td><a href="{{ route('mill_bills.show', $b->id) }}">{{ $b->bill_no }}</a></td>
            <td>{{ $b->vendor->name ?? '' }}</td><td>{{ $b->vendor_bill_no }}</td><td class="text-end">{{ number_format($b->meters, 2) }}</td>
            <td class="text-end">{{ number_format($b->charge_amount, 2) }}</td><td class="text-end">{{ number_format($b->gst_amount, 2) }}</td>
            <td class="text-end fw-bold">{{ number_format($b->total, 2) }}</td><td>{{ $b->due_date?->format('d-M-Y') }}</td>
            <td><span class="badge bg-{{ $b->isCancelled() ? 'secondary' : 'success' }}">{{ $b->status }}</span></td></tr>
        @empty
          <tr><td colspan="10" class="text-muted">No mill bills yet.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>
  </section>
</div></div>
@endsection
