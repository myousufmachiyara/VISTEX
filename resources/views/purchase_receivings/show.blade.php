@extends('layouts.app')
@section('title', $receiving->receiving_no)
@section('content')
<div class="row"><div class="col">
  <section class="card">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <header class="card-header d-flex justify-content-between align-items-center">
      <h2 class="card-title">{{ $receiving->receiving_no }}
        @if($receiving->challan_id)<a href="{{ route('purchase_receivings.print', $receiving->id) }}" target="_blank" class="btn btn-sm btn-outline-danger ms-2"><i class="fas fa-file-pdf"></i> Print GRN</a>@endif
      </h2>
      <span class="badge bg-{{ match($receiving->status){'Approved'=>'success','Rejected'=>'danger',default=>'warning text-dark'} }}">{{ $receiving->status === 'PendingApproval' ? 'Pending Approval' : $receiving->status }}</span>
    </header>
    <div class="card-body">
      @if($receiving->status === 'PendingApproval' && $receiving->canBeApprovedBy(auth()->user()))
      <div class="alert alert-warning d-flex justify-content-between align-items-center">
        <span>Pending your approval.</span>
        <div>
          <form action="{{ route('purchase_receivings.approve', $receiving->id) }}" method="POST" class="d-inline">
            @csrf<button class="btn btn-success btn-sm" onclick="return confirm('Approve? This posts stock, vendor ledger, and creates a PDC.')">Approve</button>
          </form>
          <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal">Reject</button>
        </div>
      </div>
      <div class="modal fade" id="rejectModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
        <form action="{{ route('purchase_receivings.reject', $receiving->id) }}" method="POST">@csrf
          <div class="modal-header"><h5>Reject {{ $receiving->receiving_no }}</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
          <div class="modal-body"><textarea name="reason" class="form-control" rows="3" required placeholder="Reason"></textarea></div>
          <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Confirm Reject</button></div>
        </form>
      </div></div></div>
      @endif
      @php $isPurchase = ($receiving->purchaseOrder->type ?? null) === 'purchase'; $canManage = $receiving->canBeApprovedBy(auth()->user()); @endphp
      @if($isPurchase && $canManage && $receiving->status === 'PendingApproval')
        <div class="mb-3"><a href="{{ route('purchase_receivings.edit', $receiving->id) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i> Edit GRN</a></div>
      @endif
      @if($isPurchase && $canManage && $receiving->status === 'Approved')
        <div class="mb-3">
          <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#unapproveModal"><i class="fas fa-undo"></i> Revert Approval</button>
          <small class="text-muted ms-2">Removes the stock, vendor ledger entry and PDC so the GRN can be edited and approved again.</small>
        </div>
        <div class="modal fade" id="unapproveModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
          <form action="{{ route('purchase_receivings.unapprove', $receiving->id) }}" method="POST">@csrf
            <div class="modal-header"><h5>Revert approval of {{ $receiving->receiving_no }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
              <p class="small">The GRN goes back to <strong>Pending Approval</strong>. Its stock, purchase voucher and payment PDC are removed. This is refused if the goods were already issued, sold, moved or returned, or a cheque has been prepared.</p>
              <textarea name="reason" class="form-control" rows="3" required placeholder="Reason (e.g. wrong quantity entered)"></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-warning">Revert Approval</button></div>
          </form>
        </div></div></div>
      @endif
      @if($receiving->status === 'Rejected')<div class="alert alert-danger"><strong>Rejected:</strong> {{ $receiving->rejection_reason }}</div>@endif

      <div class="row mb-3">
        <div class="col-md-3"><strong>PO #:</strong> {{ $receiving->purchaseOrder->order_no ?? '' }}</div>
        <div class="col-md-3"><strong>Challan #:</strong> {{ $receiving->challan->challan_no ?? '' }}</div>
        <div class="col-md-3"><strong>Vendor:</strong> {{ $receiving->purchaseOrder->vendor->name ?? '' }}</div>
        <div class="col-md-3"><strong>Date:</strong> {{ $receiving->receiving_date->format('d-M-Y') }}</div>
        <div class="col-md-3 mt-1"><strong>Vendor Challan #:</strong> {{ $receiving->challan->vendor_challan_no ?? '—' }}</div>
        @if($receiving->vendor_invoice_no)<div class="col-md-3 mt-1"><strong>Vendor Invoice #:</strong> {{ $receiving->vendor_invoice_no }}</div>@endif
      </div>

      @if($receiving->status === 'Approved')
        @php $canInv = $receiving->canRecordInvoiceBy(auth()->user()); $invFiles = $receiving->vendor_invoice_files ?? []; @endphp
        <div class="border rounded p-3 mb-3 bg-light">
          <h6 class="mb-2"><i class="fas fa-file-invoice"></i> Vendor Invoice
            @if($receiving->vendor_invoice_at)<small class="text-muted fw-normal">— recorded by {{ $receiving->invoiceRecorder->name ?? '' }}, {{ $receiving->vendor_invoice_at->format('d-M-Y H:i') }}</small>@endif
          </h6>
          @if($canInv)
          <form action="{{ route('purchase_receivings.invoice', $receiving->id) }}" method="POST" enctype="multipart/form-data" class="row g-2 align-items-end">@csrf
            <div class="col-md-3"><label class="small">Invoice # <span class="text-danger">*</span></label><input name="vendor_invoice_no" class="form-control form-control-sm" maxlength="100" required value="{{ old('vendor_invoice_no', $receiving->vendor_invoice_no) }}"></div>
            <div class="col-md-2"><label class="small">Invoice date</label><input type="date" name="vendor_invoice_date" class="form-control form-control-sm" value="{{ old('vendor_invoice_date', $receiving->vendor_invoice_date?->format('Y-m-d')) }}"></div>
            <div class="col-md-4"><label class="small">Attach invoice (PDF / photo)</label><input type="file" name="invoice_files[]" class="form-control form-control-sm" multiple accept=".pdf,image/*,.xlsx,.xls,.doc,.docx"></div>
            <div class="col-md-3"><button class="btn btn-sm btn-primary">Save Invoice</button></div>
            @if($invFiles)
            <div class="col-12 small">
              @foreach($invFiles as $f)
                <span class="me-3"><a href="{{ asset('storage/' . $f) }}" target="_blank"><i class="fas fa-paperclip"></i> {{ basename($f) }}</a>
                  <label class="text-danger ms-1"><input type="checkbox" name="remove_files[]" value="{{ $f }}"> remove</label></span>
              @endforeach
            </div>
            @endif
          </form>
          @else
            <div class="small">
              <strong>Invoice #:</strong> {{ $receiving->vendor_invoice_no ?? 'not received yet' }}
              @if($receiving->vendor_invoice_date) · {{ $receiving->vendor_invoice_date->format('d-M-Y') }}@endif
              @foreach($invFiles as $f)<a href="{{ asset('storage/' . $f) }}" target="_blank" class="ms-2"><i class="fas fa-paperclip"></i> {{ basename($f) }}</a>@endforeach
            </div>
          @endif
        </div>
        @include('wht_notes._doc_box', ['type' => 'PurchaseReceiving', 'id' => $receiving->id, 'gross' => (float) $receiving->amount, 'currency' => 'PKR', 'party' => 'vendor'])
      @endif

      <table class="table table-bordered">
        <thead><tr><th>Product</th><th class="text-end">Received</th><th class="text-end">Rejected</th><th class="text-end">Accepted</th><th class="text-end">Amount</th><th>Return Status</th></tr></thead>
        <tbody>
          @foreach($receiving->items as $item)
          <tr>
            <td>{{ $item->product->name ?? '' }}@if($item->grade_label)<div class="small text-muted">Quality: {{ $item->grade_label }}</div>@endif</td>
            <td class="text-end">{{ number_format($item->quantity_received,3) }}</td>
            <td class="text-end">{{ number_format($item->quantity_rejected,3) }}</td>
            <td class="text-end">{{ number_format($item->quantity_accepted,3) }}</td>
            <td class="text-end">{{ number_format($item->amount,2) }}</td>
            <td>
              @if($item->quantity_rejected > 0)
                @if($item->quantity_pending_return > 0)
                  <span class="badge bg-warning text-dark">{{ $item->quantity_pending_return }} pending return</span>
                @else
                  <span class="badge bg-success">Returned</span>
                @endif
              @else
                —
              @endif
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
      <div class="text-end fw-bold">Total: {{ number_format($receiving->amount,2) }}</div>
      @if(($receiving->purchaseOrder->type ?? null) === 'processing')
        <div class="row small mt-2">
          <div class="col-md-6">
            <strong>Cost:</strong> {{ $receiving->purchaseOrder->isReprocess() ? 'fabric value' : 'greige used' }} {{ number_format($receiving->greige_cost_amount, 2) }} + processing charge {{ number_format($receiving->processing_charge_amount, 2) }}
            @if($receiving->is_final_receiving)<span class="badge bg-dark ms-1">Final delivery</span>@endif
          </div>
          <div class="col-md-6">
            <strong>{{ $receiving->purchaseOrder->isReprocess() ? 'Fabric used (reprocessed)' : 'Greige used at the mill' }}:</strong>
            @forelse($receiving->greige_consumed_meta ?? [] as $g)
              lot {{ $g['lot_no'] ?? '—' }}: {{ rtrim(rtrim(number_format($g['quantity'], 3), '0'), '.') }} m{{ $loop->last ? '' : ' · ' }}
            @empty
              none
            @endforelse
          </div>
        </div>
        @if($receiving->items->sum('quantity_rejected') > 0)<div class="small text-muted mt-1">Rejected meters were not stocked — they stay with the mill for reprocessing.</div>@endif
        @if($receiving->qc_status)
          <div class="small mt-2"><strong>QC:</strong>
            @if($receiving->qcInspection)
              <a href="{{ route('qc_inspections.show', $receiving->qcInspection->id) }}">{{ $receiving->qcInspection->qc_no }}</a> — {{ $receiving->qcInspection->status }}
            @else
              <span class="badge bg-warning text-dark">Pending</span>
              @can('qc_inspections.create')
                <form method="POST" action="{{ route('qc_inspections.start', $receiving->id) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary ms-1">Start QC</button></form>
              @endcan
            @endif
          </div>
        @endif
      @endif

      @if($receiving->status === 'Approved')
      <div class="alert alert-info mt-3">
        Return and Amendment actions for this receiving are part of the next build stage.
      </div>
      @endif
    </div>
    <footer class="card-footer text-end"><a href="{{ route('purchase_receivings.index') }}" class="btn btn-outline-secondary">Back</a></footer>
  </section>
</div></div>
@include('partials.history', ['subject' => $receiving])
@endsection