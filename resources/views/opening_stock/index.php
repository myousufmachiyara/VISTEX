@extends('layouts.app')
@section('title', 'Opening Stock')
@section('content')
<div class="row"><div class="col">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  <section class="card">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title">Opening Stock</h2>
      <div class="d-flex flex-wrap gap-2">
        <form method="GET"><select name="status" class="form-control" onchange="this.form.submit()"><option value="">All</option>
          @foreach(['Draft', 'Approved'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select></form>
        @can('opening_stock.create')<a href="{{ route('opening_stock.create') }}" class="btn btn-primary">New Opening Stock</a>@endcan
      </div>
    </header>
    <div class="card-body">
      <p class="small text-muted mb-2">Stock already lying in our warehouses and at the mills on the go-live date. Approve a document to post its stock;
        greige at a processing mill can then be issued against a Processing (Mill) P.O from <a href="{{ route('issuances.index') }}">Issuance</a>.</p>
      <div class="table-responsive">
      <table class="table table-bordered table-striped small">
        <thead><tr><th>Doc #</th><th>Posting date</th><th class="text-end">Lines</th><th class="text-end">Quantity</th><th class="text-end">Value</th><th>Status</th><th>By</th><th>Remarks</th></tr></thead>
        <tbody>
        @forelse($docs as $d)
          <tr><td><a href="{{ route('opening_stock.show', $d->id) }}">{{ $d->doc_no }}</a></td><td>{{ $d->posting_date->format('d-M-Y') }}</td>
            <td class="text-end">{{ $d->items_count }}</td><td class="text-end">{{ number_format($d->total_quantity, 2) }}</td>
            <td class="text-end">{{ number_format($d->total_amount, 2) }}</td>
            <td><span class="badge bg-{{ $d->isDraft() ? 'warning text-dark' : 'success' }}">{{ $d->status }}</span></td>
            <td>{{ $d->creator->name ?? '' }}</td><td>{{ \Illuminate\Support\Str::limit($d->remarks, 60) }}</td></tr>
        @empty
          <tr><td colspan="8" class="text-muted">No opening stock entered yet.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>
  </section>
</div></div>
@endsection

