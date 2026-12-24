@extends('layouts.app')
@section('title', 'Accounts Dashboard')
@section('content')
@php
  $n = fn($v) => number_format(abs($v), 2);
  $cash = $cards->where('a.account_type', 'cash'); $bank = $cards->where('a.account_type', 'bank');
  $rep = fn($key, $p = []) => route('reports.show', array_merge(['group' => 'accounts', 'key' => $key], $p));
@endphp
<style>
  .acc-card { display:block; border:1px solid #e3e6ea; border-radius:10px; padding:12px 14px; background:#fff; color:inherit; text-decoration:none; height:100%; transition:box-shadow .15s, border-color .15s; }
  .acc-card:hover { box-shadow:0 3px 12px rgba(0,0,0,.08); border-color:#6b8e4e; color:inherit; }
  .acc-card .bal { font-size:1.35rem; font-weight:700; }
  .acc-card .sub { font-size:11px; color:#6b7280; }
  .acc-total { border-radius:10px; padding:12px 14px; color:#fff; height:100%; }
</style>
<div class="row"><div class="col">
  <section class="card">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title">Accounts Dashboard <small class="text-muted fs-6">as on {{ now()->format('d-M-Y') }}</small></h2>
      <div class="d-flex flex-wrap gap-1">
        <a href="{{ $rep('trial_balance') }}" class="btn btn-sm btn-outline-secondary">Trial Balance</a>
        <a href="{{ $rep('profit_loss') }}" class="btn btn-sm btn-outline-secondary">Profit &amp; Loss</a>
        <a href="{{ $rep('balance_sheet') }}" class="btn btn-sm btn-outline-secondary">Balance Sheet</a>
        <a href="{{ $rep('day_book', ['from' => $today, 'to' => $today]) }}" class="btn btn-sm btn-outline-secondary">Today's Day Book</a>
        @if(Route::has('bank_statements.create'))@can('vouchers.create')<a href="{{ route('bank_statements.create') }}" class="btn btn-sm btn-primary">Import Bank Statement</a>@endcan @endif
      </div>
    </header>
    <div class="card-body">
      <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="acc-total" style="background:#3f6b2f"><div class="small">Cash in hand</div><div class="fs-4 fw-bold">{{ $n($cash->sum('balance')) }}{{ $cash->sum('balance') < 0 ? ' Cr' : '' }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="acc-total" style="background:#1f5f8b"><div class="small">Bank balances</div><div class="fs-4 fw-bold">{{ $n($bank->sum('balance')) }}{{ $bank->sum('balance') < 0 ? ' Cr' : '' }}</div></div></div>
        <div class="col-6 col-lg-3"><a href="{{ $rep('customer_balances') }}" class="acc-card" style="background:#fff7ed"><div class="sub">Receivable from customers</div><div class="bal text-warning">{{ $n($receivable) }}</div><div class="sub">open the list →</div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ $rep('vendor_balances') }}" class="acc-card" style="background:#fef2f2"><div class="sub">Payable to vendors</div><div class="bal text-danger">{{ $n($payable) }}</div><div class="sub">open the list →</div></a></div>
      </div>

      @foreach(['Bank Accounts' => $bank, 'Cash Accounts' => $cash] as $title => $list)
        <h6 class="mt-2 mb-2">{{ $title }} <small class="text-muted">— click an account for its statement (this month)</small></h6>
        <div class="row g-3 mb-3">
          @forelse($list as $c)
            <div class="col-12 col-md-6 col-xl-4">
              <a href="{{ $c->url }}" class="acc-card">
                <div class="d-flex justify-content-between"><strong>{{ $c->a->name }}</strong><small class="text-muted">{{ $c->a->account_code }}</small></div>
                <div class="bal {{ $c->balance < 0 ? 'text-danger' : '' }}">{{ $n($c->balance) }} <small class="fs-6">{{ $c->balance < 0 ? 'Cr (overdrawn)' : 'Dr' }}</small></div>
                <div class="d-flex justify-content-between sub mt-1">
                  <span>Today: <span class="text-success">+{{ number_format($c->in_today, 0) }}</span> / <span class="text-danger">−{{ number_format($c->out_today, 0) }}</span></span>
                  <span>Month: <span class="text-success">+{{ number_format($c->in_month, 0) }}</span> / <span class="text-danger">−{{ number_format($c->out_month, 0) }}</span></span>
                </div>
                <div class="sub">Last entry: {{ $c->last ? \Carbon\Carbon::parse($c->last)->format('d-M-Y') : '—' }}</div>
              </a>
            </div>
          @empty
            <div class="col"><span class="text-muted small">No {{ strtolower($title) }} in the Chart of Accounts.</span></div>
          @endforelse
        </div>
      @endforeach

      <div class="row g-3">
        <div class="col-lg-6">
          <h6>Cheques due (next 15 days)</h6>
          <table class="table table-sm table-bordered">
            <thead class="table-light"><tr><th>Due</th><th>PDC</th><th>Party</th><th>Cheque</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            @forelse($cheques as $c)
              <tr class="{{ $c->due && $c->due < $today ? 'table-danger' : '' }}">
                <td>{{ $c->due ? \Carbon\Carbon::parse($c->due)->format('d-M') : '' }}</td>
                <td>@if(Route::has('pdcs.show'))<a href="{{ route('pdcs.show', $c->pdc_id) }}">{{ $c->pdc_no }}</a>@else{{ $c->pdc_no }}@endif</td>
                <td>{{ $c->party }}</td><td>{{ $c->cheque_no }}</td><td>{{ $c->status }}</td><td class="text-end">{{ number_format($c->amount, 2) }}</td>
              </tr>
            @empty
              <tr><td colspan="6" class="text-muted small">No cheques due.</td></tr>
            @endforelse
            </tbody>
          </table>
        </div>
        <div class="col-lg-6">
          <h6>Latest vouchers</h6>
          <table class="table table-sm table-bordered">
            <thead class="table-light"><tr><th>Date</th><th>Voucher</th><th>Type</th><th>Narration</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            @forelse($recent as $v)
              <tr><td>{{ $v->voucher_date->format('d-M') }}</td><td><a href="{{ route('vouchers.index', $v->type) }}">{{ $v->voucher_no }}</a></td><td>{{ ucfirst($v->type) }}</td>
                <td class="small">{{ \Illuminate\Support\Str::limit($v->narration, 45) }}</td><td class="text-end">{{ number_format($v->entries->sum('debit'), 2) }}</td></tr>
            @empty
              <tr><td colspan="5" class="text-muted small">No vouchers yet.</td></tr>
            @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</div></div>
@endsection
