@extends('layouts.app')
@section('title', 'Mill Bill ' . $bill->bill_no)
@section('content')
<div class="row"><div class="col">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  <section class="card mb-3">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title mb-0">Mill Bill {{ $bill->bill_no }} <span class="badge bg-{{ $bill->isCancelled() ? 'secondary' : 'success' }} ms-1">{{ $bill->status }}</span></h2>
      <div class="d-flex gap-1">
        @can('mill_bills.print')<a href="{{ route('mill_bills.print', $bill->id) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fa fa-print"></i> Print</a>@endcan
        @if(!$bill->isCancelled())
          @can('mill_bills.delete')
          <form method="POST" action="{{ route('mill_bills.cancel', $bill->id) }}" onsubmit="return confirm('Cancel {{ $bill->bill_no }}? The payable is reversed and its GRNs can be billed again.')">@csrf<button class="btn btn-sm btn-outline-danger">Cancel bill</button></form>
          @endcan
        @endif
        <a href="{{ route('mill_bills.index') }}" class="btn btn-sm btn-default">Back</a>
      </div>
    </header>
    <div class="card-body">
      @include('wht_notes._doc_box', ['type' => 'MillBill', 'id' => $bill->id, 'gross' => (float) $bill->total, 'currency' => 'PKR', 'party' => 'vendor'])
      <div class="row small mb-3">
        <div class="col-md-3"><strong>Mill:</strong> {{ $bill->vendor->name ?? '' }}</div>
        <div class="col-md-2"><strong>Mill's bill #:</strong> {{ $bill->vendor_bill_no }}</div>
        <div class="col-md-2"><strong>Date:</strong> {{ $bill->bill_date->format('d-M-Y') }}</div>
        <div class="col-md-2"><strong>Due:</strong> {{ $bill->due_date?->format('d-M-Y') }}</div>
        <div class="col-md-3"><strong>By:</strong> {{ $bill->creator->name ?? '' }}</div>
      </div>
      <table class="table table-sm table-bordered small">
        <thead class="table-light"><tr><th>GRN</th><th>Date</th><th>PO</th><th>Job / customer PO</th><th class="text-end">Meters</th><th class="text-end">Rate</th>
          <th class="text-end">Charge</th><th class="text-end">GST</th><th class="text-end">Total</th></tr></thead>
        <tbody>
        @foreach($bill->items as $it)
          <tr><td><a href="{{ route('purchase_receivings.show', $it->purchase_receiving_id) }}">{{ $it->receiving->receiving_no ?? '' }}</a></td>
            <td>{{ $it->receiving?->receiving_date?->format('d-M-Y') }}</td><td>{{ $it->purchaseOrder->order_no ?? '' }}</td>
            <td>{{ $it->purchaseOrder->job->job_no ?? '—' }}{{ $it->purchaseOrder?->job?->customer_po_number ? ' · ' . $it->purchaseOrder->job->customer_po_number : '' }}</td>
            <td class="text-end">{{ number_format($it->meters, 2) }}</td><td class="text-end">{{ number_format($it->rate, 2) }}</td>
            <td class="text-end">{{ number_format($it->charge_amount, 2) }}</td><td class="text-end">{{ $it->gst_amount ? number_format($it->gst_amount, 2) : '—' }}</td>
            <td class="text-end">{{ number_format($it->charge_amount + $it->gst_amount, 2) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot class="fw-bold"><tr><td colspan="4" class="text-end">Total</td><td class="text-end">{{ number_format($bill->meters, 2) }}</td><td></td>
          <td class="text-end">{{ number_format($bill->charge_amount, 2) }}</td><td class="text-end">{{ number_format($bill->gst_amount, 2) }}</td><td class="text-end">{{ number_format($bill->total, 2) }}</td></tr></tfoot>
      </table>
      <div class="small">
        Amount on the mill's bill: <strong>{{ number_format($bill->vendor_bill_amount, 2) }}</strong>
        @if(abs($bill->vendor_bill_amount - $bill->total) >= 0.005)<span class="text-muted">(rounding difference {{ number_format($bill->vendor_bill_amount - $bill->total, 2) }} — payable is the matched total)</span>@endif
        @if($pdc)<br>Payment: <strong>{{ $pdc->pdc_no }}</strong>, due {{ $pdc->due_date?->format('d-M-Y') }}@endif
        @if($bill->remarks)<br>Remarks: {{ $bill->remarks }}@endif
      </div>
    </div>
  </section>
</div></div>
@include('partials.history', ['subject' => $bill])
@endsection
