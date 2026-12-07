@extends('layouts.app')
@section('title', 'Opening Stock ' . $doc->doc_no)
@section('content')
<div class="row"><div class="col">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  <section class="card mb-3">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title mb-0">Opening Stock {{ $doc->doc_no }}
        <span class="badge bg-{{ $doc->isDraft() ? 'warning text-dark' : 'success' }} ms-1">{{ $doc->status }}</span></h2>
      <div class="d-flex gap-1">
        @if($doc->isDraft())
          @can('opening_stock.edit')<a href="{{ route('opening_stock.edit', $doc->id) }}" class="btn btn-sm btn-outline-primary">Edit</a>@endcan
          @can('opening_stock.approve')
          <form method="POST" action="{{ route('opening_stock.approve', $doc->id) }}"
                onsubmit="return confirm('Approve {{ $doc->doc_no }}? Its stock is posted on {{ $doc->posting_date->format('d-M-Y') }} and the document is locked.')">@csrf
            <button class="btn btn-sm btn-success">Approve &amp; post stock</button></form>
          @endcan
          @can('opening_stock.delete')
          <form method="POST" action="{{ route('opening_stock.destroy', $doc->id) }}" onsubmit="return confirm('Delete draft {{ $doc->doc_no }}?')">@csrf @method('DELETE')
            <button class="btn btn-sm btn-outline-danger">Delete</button></form>
          @endcan
        @endif
        <a href="{{ route('opening_stock.index') }}" class="btn btn-sm btn-default">Back</a>
      </div>
    </header>
    <div class="card-body">
      <div class="row small mb-3">
        <div class="col-md-2"><strong>Posting date:</strong> {{ $doc->posting_date->format('d-M-Y') }}</div>
        <div class="col-md-3"><strong>Entered by:</strong> {{ $doc->creator->name ?? '' }}</div>
        <div class="col-md-3"><strong>Approved:</strong> {{ $doc->approver ? $doc->approver->name . ' · ' . $doc->approved_at->format('d-M-Y H:i') : '—' }}</div>
        <div class="col-md-4"><strong>Remarks:</strong> {{ $doc->remarks ?: '—' }}</div>
      </div>
      @if($doc->isDraft())
        <div class="alert alert-warning small py-2">Draft — nothing is in stock yet. Check the lines, then <b>Approve</b> to post them.</div>
      @else
        <div class="alert alert-success small py-2">Posted. Greige at a mill is now free stock at that mill: issue it against a Processing (Mill) P.O from
          <a href="{{ route('issuances.create', ['type' => 'greige_processing']) }}">Issuance → Greige for processing</a> and pick its lot.</div>
      @endif

      @foreach($doc->items->groupBy('location_id') as $locId => $items)
        @php $loc = $items->first()->location; @endphp
        <h6 class="mt-3 mb-1">{{ $loc->name ?? '' }} <span class="badge bg-light text-dark border">{{ $loc && $loc->vendor_id ? 'Mill · ' . ($loc->vendor->name ?? '') : 'Our warehouse' }}</span></h6>
        <div class="table-responsive">
        <table class="table table-sm table-bordered small mb-2">
          <thead class="table-light"><tr><th>Product</th><th>Lot No</th><th class="text-end">Bags / Rolls</th><th class="text-end">Quantity</th><th>Unit</th>
            <th class="text-end">Rate</th><th class="text-end">Amount</th><th>Supplier / Weaver</th><th>Remarks</th></tr></thead>
          <tbody>
          @foreach($items as $it)
            <tr><td>{{ $it->product->name ?? '' }}</td><td>{{ $it->lot_no }}</td><td class="text-end">{{ $it->bags !== null ? number_format($it->bags, 0) : '' }}</td>
              <td class="text-end">{{ number_format($it->quantity, 2) }}</td><td>{{ $it->product->measurementUnit->shortcode ?? '' }}</td>
              <td class="text-end">{{ number_format($it->rate, 2) }}</td><td class="text-end">{{ number_format($it->amount, 2) }}</td>
              <td>{{ $it->supplier_name }}</td><td>{{ $it->remarks }}</td></tr>
          @endforeach
          </tbody>
          <tfoot class="table-light fw-bold"><tr><td colspan="3" class="text-end">{{ $loc->name ?? '' }} total</td>
            <td class="text-end">{{ number_format($items->sum('quantity'), 2) }}</td><td></td><td></td><td class="text-end">{{ number_format($items->sum('amount'), 2) }}</td><td colspan="2"></td></tr></tfoot>
        </table>
        </div>
      @endforeach
      <div class="text-end fw-bold">Grand total: {{ number_format($doc->total_quantity, 2) }} · Rs {{ number_format($doc->total_amount, 2) }}</div>
    </div>
  </section>

  @if($voucher)
  <section class="card">
    <header class="card-header"><h2 class="card-title mb-0">Voucher {{ $voucher->voucher_no }}</h2></header>
    <div class="card-body">
      <table class="table table-sm table-bordered small mb-0" style="max-width:700px">
        <thead class="table-light"><tr><th>Account</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
        <tbody>@foreach($voucher->entries as $e)
          <tr><td>{{ $e->account->account_code ?? '' }} — {{ $e->account->name ?? '' }}</td><td class="text-end">{{ $e->debit > 0 ? number_format($e->debit, 2) : '' }}</td>
            <td class="text-end">{{ $e->credit > 0 ? number_format($e->credit, 2) : '' }}</td></tr>
        @endforeach</tbody>
      </table>
    </div>
  </section>
  @endif
</div></div>
@endsection
