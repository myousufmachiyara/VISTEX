{{-- Fields of one production expense (add / edit). $opt = accounts & vendors, $e = expense being edited or null, $pid = production order id. --}}
@php $e = $e ?? null; $sfx = $e ? $e->id : 'new'; @endphp
<input type="hidden" name="job_production_id" value="{{ $pid }}">
<div class="col-6 col-md-2"><label class="small">Date *</label><input type="date" name="expense_date" class="form-control form-control-sm" required value="{{ $e?->expense_date?->format('Y-m-d') ?? date('Y-m-d') }}"></div>
<div class="col-12 col-md-3"><label class="small">Expense account (Dr) *</label>
  <select name="expense_account_id" class="form-control form-control-sm pex-s2" required><option value="">Select…</option>
    @foreach($opt['expenseAccounts'] as $a)<option value="{{ $a->id }}" @selected($e?->expense_account_id == $a->id)>{{ $a->account_code }} — {{ $a->name }}</option>@endforeach
  </select></div>
<div class="col-6 col-md-2"><label class="small">Amount *</label><input type="number" name="amount" class="form-control form-control-sm" step="0.01" min="0.01" required value="{{ $e?->amount }}"></div>
<div class="col-12 col-md-3"><label class="small">Staff (COA account)</label>
  <select name="staff_account_id" class="form-control form-control-sm pex-s2 pex-staff"><option value="">— none —</option>
    @foreach($opt['staffAccounts'] as $a)<option value="{{ $a->id }}" @selected($e?->staff_account_id == $a->id)>{{ $a->name }}</option>@endforeach
  </select></div>
<div class="col-12 col-md-3"><label class="small">Payable / paid from (Cr)</label>
  <select name="payable_account_id" class="form-control form-control-sm pex-s2 pex-pay" data-ap="{{ $opt['apId'] }}"><option value="">Staff account (if chosen)</option>
    @foreach($opt['payableAccounts'] as $a)<option value="{{ $a->id }}" @selected($e?->payable_account_id == $a->id && $e?->payable_account_id != $e?->staff_account_id)>{{ $a->account_code }} — {{ $a->name }}</option>@endforeach
  </select></div>
<div class="col-12 col-md-3 pex-vendor" @if(!$e?->vendor_id) style="display:none" @endif><label class="small">Vendor (for payable)</label>
  <select name="vendor_id" class="form-control form-control-sm pex-s2"><option value="">— none —</option>
    @foreach($opt['vendors'] as $v)<option value="{{ $v->id }}" @selected($e?->vendor_id == $v->id)>{{ $v->name }}</option>@endforeach
  </select></div>
<div class="col-6 col-md-2"><label class="small">Ref / bill no.</label><input name="ref_no" class="form-control form-control-sm" maxlength="100" value="{{ $e?->ref_no }}"></div>
<div class="col-12 col-md-4"><label class="small">Description</label><input name="description" class="form-control form-control-sm" maxlength="500" value="{{ $e?->description }}" placeholder="e.g. stitching labour, loading, freight"></div>
