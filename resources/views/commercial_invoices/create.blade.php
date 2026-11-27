@extends('layouts.app')
@section('title', 'Commercial Invoice — ' . $p->production_no)
@section('content')
@php
  $job = $p->job;
  $h = $draft['header'];
  $v = fn($k) => old($k, $h[$k] ?? '');
  $cur = $h['currency'];
@endphp
<div class="row"><div class="col">
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

  {{-- Which delivered packing lists go on this invoice --}}
  @if($available->count() > 1)
  <form method="GET" class="card mb-3"><div class="card-body small py-2">
    <strong>Packing lists on this invoice:</strong>
    @foreach($available as $pk)
      <label class="ms-3"><input type="checkbox" name="lists[]" value="{{ $pk->id }}" @checked(in_array($pk->id, $picked))> {{ $pk->packing_no }}
        <span class="text-muted">({{ $pk->total_packages }} {{ strtolower($pk->package_label) }})</span></label>
    @endforeach
    <button class="btn btn-sm btn-outline-secondary ms-2">Update</button>
  </div></form>
  @endif

  <form method="POST" action="{{ route('job_production.invoice.store', $p->id) }}" id="ciForm">
  @csrf
  @foreach($draft['lists'] as $pk)<input type="hidden" name="lists[]" value="{{ $pk->id }}">@endforeach

  <section class="card mb-3">
    <header class="card-header d-flex justify-content-between align-items-center">
      <h2 class="card-title mb-0">Commercial Invoice <small class="text-muted">{{ $job->customer->name ?? '' }} · PO {{ $job->customer_po_number }} ·
        {{ $draft['lists']->pluck('packing_no')->implode(', ') }}</small></h2>
    </header>
    <div class="card-body">
      <div class="row g-2 mb-2">
        <div class="col-md-2"><label class="form-label">Invoice No.</label><input name="invoice_no" class="form-control form-control-sm" value="{{ $v('invoice_no') }}" maxlength="50"></div>
        <div class="col-md-2"><label class="form-label">Date</label><input type="date" name="invoice_date" class="form-control form-control-sm" value="{{ $v('invoice_date') }}" required></div>
        <div class="col-md-2"><label class="form-label">Container No.</label><input name="container_no" class="form-control form-control-sm" value="{{ $v('container_no') }}"></div>
        <div class="col-md-2"><label class="form-label">Currency</label><input class="form-control form-control-sm" value="{{ $cur }}" disabled></div>
        @if($cur !== 'PKR')
        <div class="col-md-2"><label class="form-label">Exchange rate (PKR per {{ $cur }})</label>
          <input type="number" step="0.0001" min="0" name="exchange_rate" class="form-control form-control-sm" value="{{ $v('exchange_rate') }}" required></div>
        @endif
      </div>
      <div class="row g-2 mb-2">
        <div class="col-md-4"><label class="form-label">Consignee</label><input name="consignee_name" class="form-control form-control-sm" value="{{ $v('consignee_name') }}"></div>
        <div class="col-md-8"><label class="form-label">Consignee address</label><input name="consignee_address" class="form-control form-control-sm" value="{{ $v('consignee_address') }}"></div>
      </div>
      <div class="fw-bold small text-uppercase text-muted mt-3 mb-1">Shipment details</div>
      <div class="row g-2">
        <div class="col-md-3"><label class="form-label">Shipping method</label><input name="shipping_method" class="form-control form-control-sm" value="{{ $v('shipping_method') }}"></div>
        <div class="col-md-3"><label class="form-label">Payment terms</label><input name="payment_terms" class="form-control form-control-sm" value="{{ $v('payment_terms') }}"></div>
        <div class="col-md-3"><label class="form-label">FI number</label><input name="fi_number" class="form-control form-control-sm" value="{{ $v('fi_number') }}"></div>
        <div class="col-md-3"><label class="form-label">H.S code</label><input name="hs_code" class="form-control form-control-sm" value="{{ $v('hs_code') }}"></div>
        <div class="col-md-3"><label class="form-label">Country of origin</label><input name="country_of_origin" class="form-control form-control-sm" value="{{ $v('country_of_origin') }}"></div>
        <div class="col-md-3"><label class="form-label">Shipped from</label><input name="shipped_from" class="form-control form-control-sm" value="{{ $v('shipped_from') }}"></div>
        <div class="col-md-3"><label class="form-label">Destination</label><input name="destination" class="form-control form-control-sm" value="{{ $v('destination') }}" placeholder="e.g. Houston, TX, USA"></div>
        <div class="col-md-3"><label class="form-label">Collection</label><input name="collection" class="form-control form-control-sm" value="{{ $v('collection') }}"></div>
      </div>
    </div>
  </section>

  <section class="card mb-3">
    <header class="card-header"><h2 class="card-title">Line items</h2></header>
    <div class="card-body">
      <div class="table-responsive">
      <table class="table table-sm table-bordered small mb-0 align-middle text-nowrap" id="ciLines">
        <thead><tr><th>S.No</th><th>PO #</th><th>Collection</th><th>SKU</th><th style="min-width:280px">Description</th><th>UOM</th>
          <th class="text-end">Qty</th><th class="text-end">Packages</th><th class="text-end" style="width:120px">Unit rate ({{ $cur }})</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
        @foreach($draft['lines'] as $n => $x)
          @php $id = $x['line']->id; @endphp
          <tr data-yards="{{ $x['yards'] }}">
            <td>{{ $n + 1 }}</td><td>{{ $x['line']->po_number }}</td><td>{{ $x['collection'] }}</td><td class="fw-bold">{{ $x['line']->sku }}</td>
            <td><input name="lines[{{ $id }}][description]" class="form-control form-control-sm" value="{{ old("lines.$id.description", $x['description']) }}"></td>
            <td>YD</td><td class="text-end">{{ number_format($x['yards'], 2) }}</td><td class="text-end">{{ $x['packages'] }}</td>
            <td><input type="number" step="0.0001" min="0" name="lines[{{ $id }}][rate]" class="form-control form-control-sm text-end ci-rate"
                       value="{{ old("lines.$id.rate", $x['rate']) }}" required></td>
            <td class="text-end ci-amt"></td>
          </tr>
        @endforeach
        </tbody>
        <tfoot><tr class="fw-bold"><td colspan="6" class="text-end">GRAND TOTAL</td><td class="text-end">{{ number_format($draft['lines']->sum('yards'), 2) }} YD</td>
          <td class="text-end">{{ $draft['lines']->sum('packages') }}</td><td></td><td class="text-end" id="ciTotal"></td></tr></tfoot>
      </table>
      </div>
      <div class="small text-muted mt-1">Quantities are the yards on the packing lists. The rate defaults to the last rate billed to this customer for the SKU, else the customer order's price per yard.</div>
      <div class="mt-3"><label class="form-label">Remarks</label><textarea name="remarks" class="form-control form-control-sm" rows="2">{{ old('remarks') }}</textarea></div>
    </div>
    <footer class="card-footer d-flex justify-content-between">
      <a href="{{ route('job_production.show', $p->id) }}#invoice" class="btn btn-default">Cancel</a>
      <button class="btn btn-primary" onclick="return confirm('Post this commercial invoice? It is booked to the customer\'s account.')">Post Invoice</button>
    </footer>
  </section>
  </form>
</div></div>
<script>
(function () {
  const cur = @json($cur);
  const fmt = v => v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  function calc() {
    let t = 0;
    document.querySelectorAll('#ciLines tbody tr').forEach(tr => {
      const a = Math.round(parseFloat(tr.dataset.yards) * (parseFloat(tr.querySelector('.ci-rate').value) || 0) * 100) / 100;
      tr.querySelector('.ci-amt').textContent = fmt(a); t += a;
    });
    document.getElementById('ciTotal').textContent = cur + ' ' + fmt(t);
  }
  document.querySelectorAll('.ci-rate').forEach(i => i.addEventListener('input', calc));
  calc();
})();
</script>
@endsection
