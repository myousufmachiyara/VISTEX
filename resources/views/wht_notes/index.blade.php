@extends('layouts.app')
@section('title', 'WHT Credit Notes')
@section('content')
<div class="row"><div class="col">
  <section class="card">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <header class="card-header"><h2 class="card-title">Withholding Tax (WHT) Credit Notes</h2></header>
    <div class="card-body">
      <p class="small text-muted">Vendor: we deduct WHT when paying — <em>Dr Accounts Payable (vendor), Cr WHT Payable</em>; the GRN / mill bill payment PDC is reduced.
        Customer: the customer deducts WHT when paying us — <em>Dr WHT Receivable, Cr Accounts Receivable (customer)</em>; a credit note settles that part of the invoice.
        Deduct on a document from the GRN / mill bill / sale invoice page, or here on account (e.g. at payment / receipt time).</p>

      @if($canManage)
      <form action="{{ route('wht_notes.store') }}" method="POST" class="row g-2 align-items-end border rounded p-2 bg-light mb-3">@csrf
        <div class="col-12"><strong class="small">WHT on account (not against one document)</strong></div>
        <div class="col-6 col-md-2"><label class="small">Party type</label><select name="party_type" class="form-control form-control-sm" id="whtPt"><option value="vendor">Vendor</option><option value="customer">Customer</option></select></div>
        <div class="col-6 col-md-3"><label class="small">Party</label>
          <select name="party_id" class="form-control form-control-sm select2-js" id="whtParty">
            @foreach($vendors as $v)<option value="{{ $v->id }}" data-t="vendor">{{ $v->name }}</option>@endforeach
            @foreach($customers as $c)<option value="{{ $c->id }}" data-t="customer" disabled>{{ $c->name }}</option>@endforeach
          </select></div>
        <div class="col-6 col-md-2"><label class="small">Date</label><input type="date" name="note_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}"></div>
        <div class="col-6 col-md-2"><label class="small">On amount (PKR)</label><input type="number" step="0.01" name="base_amount" class="form-control form-control-sm wht-base"></div>
        <div class="col-4 col-md-1"><label class="small">WHT %</label><input type="number" step="0.001" name="rate" class="form-control form-control-sm wht-rate"></div>
        <div class="col-8 col-md-2"><label class="small">WHT amount</label><input type="number" step="0.01" name="amount" class="form-control form-control-sm wht-amt"></div>
        <div class="col-6 col-md-2"><label class="small">Certificate / CPR no.</label><input name="certificate_no" class="form-control form-control-sm"></div>
        <div class="col-6 col-md-4"><label class="small">Remarks</label><input name="remarks" class="form-control form-control-sm"></div>
        <div class="col-md-2"><button class="btn btn-sm btn-warning">Record WHT</button></div>
      </form>
      @endif

      <form class="row g-2 mb-2">
        <div class="col-6 col-md-2"><select name="party_type" class="form-control form-control-sm"><option value="">Vendors &amp; customers</option><option value="vendor" @selected(request('party_type') === 'vendor')>Vendors</option><option value="customer" @selected(request('party_type') === 'customer')>Customers</option></select></div>
        <div class="col-6 col-md-2"><input type="date" name="from" class="form-control form-control-sm" value="{{ request('from') }}"></div>
        <div class="col-6 col-md-2"><input type="date" name="to" class="form-control form-control-sm" value="{{ request('to') }}"></div>
        <div class="col-6 col-md-1"><button class="btn btn-sm btn-outline-primary">Filter</button></div>
      </form>
      <div class="table-responsive">
      <table class="table table-sm table-bordered table-striped">
        <thead class="table-light"><tr><th>WHT #</th><th>Date</th><th>Party</th><th>Document</th><th class="text-end">On amount</th><th class="text-end">Rate</th><th class="text-end">WHT</th><th class="text-end">PKR</th><th>Certificate</th><th>Voucher</th><th>By</th><th></th></tr></thead>
        <tbody>
        @forelse($notes as $n)
          <tr>
            <td>{{ $n->wht_no }}</td><td>{{ $n->note_date->format('d-M-Y') }}</td>
            <td><span class="badge bg-{{ $n->party_type === 'customer' ? 'info text-dark' : 'secondary' }}">{{ ucfirst($n->party_type) }}</span> {{ $n->party_name }}</td>
            <td>{{ $n->document_no ?? 'on account' }}</td>
            <td class="text-end">{{ number_format($n->base_amount, 2) }}</td><td class="text-end">{{ $n->rate !== null ? rtrim(rtrim(number_format($n->rate, 3), '0'), '.') . '%' : '' }}</td>
            <td class="text-end">{{ $n->currency }} {{ number_format($n->amount, 2) }}</td><td class="text-end">{{ number_format($n->amount_pkr, 2) }}</td>
            <td>{{ $n->certificate_no }}</td><td class="small">{{ $n->voucher->voucher_no ?? '' }}</td><td class="small">{{ $n->creator->name ?? '' }}</td>
            <td>@if($canManage)<form action="{{ route('wht_notes.destroy', $n->id) }}" method="POST">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger py-0" onclick="return confirm('Delete {{ $n->wht_no }}?')">&times;</button></form>@endif</td>
          </tr>
        @empty
          <tr><td colspan="12" class="text-muted">No WHT recorded.</td></tr>
        @endforelse
        </tbody>
        <tfoot><tr class="fw-bold"><td colspan="7" class="text-end">Total (PKR)</td><td class="text-end">{{ number_format($notes->sum('amount_pkr'), 2) }}</td><td colspan="4"></td></tr></tfoot>
      </table>
      </div>
    </div>
  </section>
</div></div>
<script>
$(function () {
  $('#whtPt').on('change', function () {
    const t = this.value, s = $('#whtParty');
    s.find('option').each(function () { $(this).prop('disabled', $(this).data('t') !== t); });
    s.val(s.find(`option[data-t=${t}]`).first().val()).trigger('change');
  });
  $(document).on('input', '.wht-rate, .wht-base', function () {
    const f = $(this).closest('form'), b = parseFloat(f.find('.wht-base').val()) || 0, r = parseFloat(f.find('.wht-rate').val());
    if (!isNaN(r)) f.find('.wht-amt').val((b * r / 100).toFixed(2));
  });
});
</script>
@endsection
