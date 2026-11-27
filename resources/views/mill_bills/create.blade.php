@extends('layouts.app')
@section('title', 'Enter Mill Bill')
@section('content')
@php $picked = array_map('intval', (array) old('receivings', $lines->pluck('receiving.id')->all())); @endphp
<div class="row"><div class="col">
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

  <form method="GET" class="card mb-3"><div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center">
    <strong>Mill</strong>
    <select name="vendor_id" class="form-control" style="max-width:360px" onchange="this.form.submit()">
      <option value="">Choose the mill…</option>
      @foreach($vendors as $v)<option value="{{ $v->id }}" @selected($vendor?->id === $v->id)>{{ $v->name }} ({{ $waiting[$v->id] ?? 0 }} GRN)</option>@endforeach
    </select>
    @if($vendors->isEmpty())<span class="text-muted small">No processing GRNs are waiting for a mill bill.</span>@endif
  </div></form>

  @if($vendor)
  <form method="POST" action="{{ route('mill_bills.store') }}" id="mbForm">
  @csrf
  <input type="hidden" name="vendor_id" value="{{ $vendor->id }}">
  <section class="card mb-3">
    <header class="card-header"><h2 class="card-title">Mill bill — {{ $vendor->name }}</h2></header>
    <div class="card-body">
      <div class="row g-2 mb-3">
        <div class="col-md-3"><label class="form-label">Mill's bill #</label><input name="vendor_bill_no" class="form-control form-control-sm" value="{{ old('vendor_bill_no') }}" required maxlength="100"></div>
        <div class="col-md-2"><label class="form-label">Bill date</label><input type="date" name="bill_date" class="form-control form-control-sm" value="{{ old('bill_date', now()->toDateString()) }}" required></div>
        <div class="col-md-3"><label class="form-label">Amount on the mill's bill (PKR)</label>
          <input type="number" step="0.01" min="0" name="vendor_bill_amount" id="mbTheirs" class="form-control form-control-sm" value="{{ old('vendor_bill_amount') }}" required></div>
        <div class="col-md-4 d-flex align-items-end"><div id="mbCheck" class="small"></div></div>
      </div>
      <div class="table-responsive">
      <table class="table table-sm table-bordered small align-middle text-nowrap" id="mbTable">
        <thead><tr><th><input type="checkbox" id="mbAll" checked></th><th>GRN</th><th>Date</th><th>PO</th><th>Job / customer PO</th>
          <th class="text-end">Meters</th><th class="text-end">Rate</th><th class="text-end">Charge</th><th class="text-end">GST</th><th class="text-end">Total</th></tr></thead>
        <tbody>
        @forelse($lines as $l)
          @php $r = $l['receiving']; @endphp
          <tr data-total="{{ $l['total'] }}" data-charge="{{ $l['charge'] }}" data-gst="{{ $l['gst'] }}" data-m="{{ $l['meters'] }}">
            <td><input type="checkbox" name="receivings[]" value="{{ $r->id }}" class="mb-pick" @checked(in_array($r->id, $picked))></td>
            <td><a href="{{ route('purchase_receivings.show', $r->id) }}" target="_blank">{{ $r->receiving_no }}</a></td><td>{{ $r->receiving_date->format('d-M-Y') }}</td>
            <td>{{ $l['po']->order_no }}{{ $l['po']->isReprocess() ? ' (reprocess)' : '' }}</td>
            <td>{{ $l['po']->job->job_no ?? '—' }}{{ $l['po']->job?->customer_po_number ? ' · ' . $l['po']->job->customer_po_number : '' }}</td>
            <td class="text-end">{{ number_format($l['meters'], 2) }}</td><td class="text-end">{{ number_format($l['rate'], 2) }}</td>
            <td class="text-end">{{ number_format($l['charge'], 2) }}</td><td class="text-end">{{ $l['gst'] ? number_format($l['gst'], 2) . " ({$l['gst_rate']}%)" : '—' }}</td>
            <td class="text-end fw-bold">{{ number_format($l['total'], 2) }}</td></tr>
        @empty
          <tr><td colspan="10" class="text-muted">No unbilled GRNs for this mill.</td></tr>
        @endforelse
        </tbody>
        <tfoot><tr class="fw-bold"><td colspan="5" class="text-end">Picked</td><td class="text-end" id="mbM"></td><td></td><td class="text-end" id="mbC"></td>
          <td class="text-end" id="mbG"></td><td class="text-end" id="mbT"></td></tr></tfoot>
      </table>
      </div>
      <div class="small text-muted">Each GRN is billed as received: accepted meters × PO rate (+ GST per the PO). The amount on the mill's bill must agree with the GRNs picked.</div>
      <div class="mt-2"><label class="form-label">Remarks</label><textarea name="remarks" class="form-control form-control-sm" rows="2" maxlength="1000">{{ old('remarks') }}</textarea></div>
    </div>
    <footer class="card-footer d-flex justify-content-between">
      <a href="{{ route('mill_bills.index') }}" class="btn btn-default">Cancel</a>
      <button class="btn btn-primary" onclick="return confirm('Post this mill bill? The mill becomes a creditor for the total.')">Post Mill Bill</button>
    </footer>
  </section>
  </form>
  @endif
</div></div>
@if($vendor)
<script>
(function () {
  const fmt = v => v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const rows = [...document.querySelectorAll('#mbTable tbody tr[data-total]')];
  function calc() {
    let m = 0, c = 0, g = 0, t = 0;
    rows.forEach(tr => { if (tr.querySelector('.mb-pick').checked) { m += +tr.dataset.m; c += +tr.dataset.charge; g += +tr.dataset.gst; t += +tr.dataset.total; } });
    t = Math.round(t * 100) / 100;
    document.getElementById('mbM').textContent = fmt(m); document.getElementById('mbC').textContent = fmt(c);
    document.getElementById('mbG').textContent = fmt(g); document.getElementById('mbT').textContent = fmt(t);
    const theirs = parseFloat(document.getElementById('mbTheirs').value), box = document.getElementById('mbCheck');
    if (isNaN(theirs)) { box.innerHTML = ''; return; }
    const d = Math.round((theirs - t) * 100) / 100;
    box.innerHTML = Math.abs(d) <= 1 ? '<span class="text-success fw-bold">✓ Matches the GRNs picked</span>'
      : '<span class="text-danger fw-bold">Difference ' + fmt(d) + ' — check the GRNs picked</span>';
  }
  document.querySelectorAll('.mb-pick').forEach(i => i.addEventListener('change', calc));
  document.getElementById('mbAll').addEventListener('change', e => { rows.forEach(tr => tr.querySelector('.mb-pick').checked = e.target.checked); calc(); });
  document.getElementById('mbTheirs').addEventListener('input', calc);
  calc();
})();
</script>
@endif
@endsection
