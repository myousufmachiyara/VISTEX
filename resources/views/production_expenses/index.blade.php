@extends('layouts.app')
@section('title', 'Production Expenses')
@section('content')
<div class="row"><div class="col">
  <section class="card">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <header class="card-header"><h2 class="card-title">Production Order Expenses</h2></header>
    <div class="card-body">
      <form class="row g-2 mb-3">
        <div class="col-6 col-md-2"><input type="date" name="from" class="form-control form-control-sm" value="{{ request('from') }}"></div>
        <div class="col-6 col-md-2"><input type="date" name="to" class="form-control form-control-sm" value="{{ request('to') }}"></div>
        <div class="col-12 col-md-3"><select name="production_id" class="form-control form-control-sm select2-js"><option value="">All production orders</option>
          @foreach($productions as $p)<option value="{{ $p->id }}" @selected(request('production_id') == $p->id)>{{ $p->production_no }} · {{ $p->job->job_no ?? '' }}{{ $p->status === 'Closed' ? ' (closed)' : '' }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><select name="staff_account_id" class="form-control form-control-sm select2-js"><option value="">All staff</option>
          @foreach($staff as $a)<option value="{{ $a->id }}" @selected(request('staff_account_id') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><select name="expense_account_id" class="form-control form-control-sm select2-js"><option value="">All expense accounts</option>
          @foreach($expenseAccounts as $a)<option value="{{ $a->id }}" @selected(request('expense_account_id') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
        <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
      </form>

      @if($byOrder->count() > 1)
      <h6>By production order</h6>
      <table class="table table-sm table-bordered w-auto mb-3">
        <thead class="table-light"><tr><th>Production #</th><th>Job</th><th>Customer</th><th class="text-end">Entries</th><th class="text-end">Total</th></tr></thead>
        <tbody>@foreach($byOrder as $r)<tr><td><a href="{{ route('job_production.show', $r['p']->id) }}#expenses">{{ $r['p']->production_no }}</a></td><td>{{ $r['p']->job->job_no ?? '' }}</td>
          <td>{{ $r['p']->job->customer->name ?? '' }}</td><td class="text-end">{{ $r['count'] }}</td><td class="text-end">{{ number_format($r['total'], 2) }}</td></tr>@endforeach</tbody>
      </table>
      @endif

      <div class="table-responsive">
      <table class="table table-sm table-bordered table-striped">
        <thead class="table-light"><tr><th>Date</th><th>Expense #</th><th>Production #</th><th>Job</th><th>Expense account</th><th>Description</th><th>Staff</th><th>Payable / paid from</th><th>Ref</th><th class="text-end">Amount</th><th>Voucher</th><th>By</th></tr></thead>
        <tbody>
        @forelse($expenses as $e)
          <tr>
            <td>{{ $e->expense_date->format('d-M-Y') }}</td><td>{{ $e->expense_no }}</td>
            <td><a href="{{ route('job_production.show', $e->job_production_id) }}#expenses">{{ $e->production->production_no ?? '' }}</a></td><td>{{ $e->production->job->job_no ?? '' }}</td>
            <td>{{ $e->expenseAccount->name ?? '' }}</td><td>{{ $e->description }}</td><td>{{ $e->staffAccount->name ?? '' }}</td>
            <td>{{ $e->payableAccount->name ?? '' }}{{ $e->vendor ? ' · ' . $e->vendor->name : '' }}</td><td>{{ $e->ref_no }}</td>
            <td class="text-end">{{ number_format($e->amount, 2) }}</td><td class="small">{{ $e->voucher->voucher_no ?? '' }}</td><td class="small">{{ $e->creator->name ?? '' }}</td>
          </tr>
        @empty
          <tr><td colspan="12" class="text-muted">No expenses for these filters. Add them on a production order page (section "Expenses against this order").</td></tr>
        @endforelse
        </tbody>
        <tfoot><tr class="fw-bold"><td colspan="9" class="text-end">Total</td><td class="text-end">{{ number_format($expenses->sum('amount'), 2) }}</td><td colspan="2"></td></tr></tfoot>
      </table>
      </div>
    </div>
  </section>
</div></div>
@endsection
