{{-- Production order page: expenses booked against this order. --}}
<section class="card mb-3" id="expenses">
  <header class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h2 class="card-title mb-0">Expenses against this order
      <small class="text-muted fs-6">— total {{ number_format($expenses->sum('amount'), 2) }}</small></h2>
    <a href="{{ route('production_expenses.index', ['production_id' => $p->id]) }}" class="btn btn-sm btn-outline-secondary">All expenses list</a>
  </header>
  <div class="card-body">
    @if($expenses->isNotEmpty())
    <div class="table-responsive">
    <table class="table table-sm table-bordered">
      <thead class="table-light"><tr><th>Date</th><th>Expense #</th><th>Expense account</th><th>Description</th><th>Staff</th><th>Payable / paid from</th><th>Ref</th><th class="text-end">Amount</th><th>By</th><th></th></tr></thead>
      <tbody>
      @foreach($expenses as $e)
        <tr>
          <td>{{ $e->expense_date->format('d-M-Y') }}</td><td>{{ $e->expense_no }}</td>
          <td>{{ $e->expenseAccount->name ?? '' }}</td><td>{{ $e->description }}</td><td>{{ $e->staffAccount->name ?? '' }}</td>
          <td>{{ $e->payableAccount->name ?? '' }}{{ $e->vendor ? ' · ' . $e->vendor->name : '' }}</td><td>{{ $e->ref_no }}</td>
          <td class="text-end">{{ number_format($e->amount, 2) }}</td><td class="small">{{ $e->creator->name ?? '' }}</td>
          <td class="text-nowrap">
            @if($opt)
              <button type="button" class="btn btn-xs btn-sm btn-outline-primary py-0" data-bs-toggle="collapse" data-bs-target="#pexEdit{{ $e->id }}">Edit</button>
              <form action="{{ route('production_expenses.destroy', $e->id) }}" method="POST" class="d-inline">@csrf @method('DELETE')
                <button class="btn btn-sm btn-outline-danger py-0" onclick="return confirm('Delete {{ $e->expense_no }}? Its voucher is reversed.')">&times;</button></form>
            @endif
          </td>
        </tr>
        @if($opt)
        <tr class="collapse" id="pexEdit{{ $e->id }}"><td colspan="10">
          <form action="{{ route('production_expenses.update', $e->id) }}" method="POST" class="row g-2 align-items-end pex-form">@csrf @method('PUT')
            @include('production_expenses._form_fields', ['opt' => $opt, 'e' => $e, 'pid' => $p->id])
            <div class="col-md-2"><button class="btn btn-sm btn-primary">Save changes</button></div>
          </form>
        </td></tr>
        @endif
      @endforeach
      </tbody>
      <tfoot><tr class="fw-bold"><td colspan="7" class="text-end">Total</td><td class="text-end">{{ number_format($expenses->sum('amount'), 2) }}</td><td colspan="2"></td></tr></tfoot>
    </table>
    </div>
    @else
      <p class="text-muted small">No expenses booked against this order yet.</p>
    @endif

    @if($opt)
      <form action="{{ route('production_expenses.store') }}" method="POST" class="row g-2 align-items-end border rounded p-2 bg-light pex-form">@csrf
        <div class="col-12"><strong class="small">Add expense</strong> <small class="text-muted">— posts a journal: Dr expense account, Cr payable / paying account (or the staff account)</small></div>
        @include('production_expenses._form_fields', ['opt' => $opt, 'e' => null, 'pid' => $p->id])
        <div class="col-md-2"><button class="btn btn-sm btn-success">Add Expense</button></div>
      </form>
      @if($opt['staffAccounts']->isEmpty())<small class="text-muted">No staff accounts yet — add them in Chart of Accounts with type <strong>Staff / Employee</strong>.</small>@endif
    @endif
  </div>
</section>
<script>
$(function () {
  $('.pex-form .pex-s2').each(function () { $(this).select2({ width: '100%', dropdownParent: $(this).closest('form') }); });
  $('.pex-form').on('change', '.pex-pay', function () {
    const f = $(this).closest('form'), ap = String($(this).data('ap'));
    f.find('.pex-vendor').toggle(this.value === ap);
    if (this.value !== ap) f.find('[name=vendor_id]').val('').trigger('change.select2');
  });
});
</script>
