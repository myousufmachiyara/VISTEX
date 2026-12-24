@extends('layouts.app')
@section('title', $st->import_no)
@section('content')
<div class="row"><div class="col">
  <section class="card">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title">{{ $st->import_no }} <small class="text-muted fs-6">{{ $st->bankAccount->name ?? '' }} · {{ $st->file_name }}</small></h2>
      <div class="d-flex gap-2">
        <a href="{{ route('reports.show', ['group' => 'accounts', 'key' => 'cash_bank_book', 'account_id' => $st->bank_account_id, 'from' => $st->from_date?->format('Y-m-d'), 'to' => $st->to_date?->format('Y-m-d')]) }}" class="btn btn-sm btn-outline-secondary">Bank book for this period</a>
        <form action="{{ route('bank_statements.destroy', $st->id) }}" method="POST">@csrf @method('DELETE')
          <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Undo {{ $st->import_no }}? All {{ $st->posted_count }} vouchers of this import are reversed.')">Undo import</button></form>
      </div>
    </header>
    <div class="card-body">
      <p class="small">Imported by {{ $st->creator->name ?? '' }} on {{ $st->created_at?->format('d-M-Y H:i') }} — {{ $st->posted_count }} line(s) posted{{ $st->lines_count > $st->posted_count ? ', ' . ($st->lines_count - $st->posted_count) . ' skipped as already imported' : '' }}.</p>
      <div class="table-responsive">
      <table class="table table-sm table-bordered">
        <thead class="table-light"><tr><th>Date</th><th>Description</th><th>Ref</th><th class="text-end">Money in</th><th class="text-end">Money out</th><th>Posted to</th><th>Voucher</th></tr></thead>
        <tbody>
        @foreach($st->lines as $l)
          <tr><td>{{ $l->line_date->format('d-M-Y') }}</td><td class="small">{{ $l->description }}</td><td>{{ $l->ref_no }}</td>
            <td class="text-end text-success">{{ (float) $l->money_in ? number_format($l->money_in, 2) : '' }}</td><td class="text-end text-danger">{{ (float) $l->money_out ? number_format($l->money_out, 2) : '' }}</td>
            <td>{{ $l->account->name ?? '' }}{{ $l->party_type ? ' · ' . ucfirst($l->party_type) . ' #' . $l->party_id : '' }}</td>
            <td>@if($l->voucher)<a href="{{ route('vouchers.index', $l->voucher->type) }}">{{ $l->voucher->voucher_no }}</a>@endif</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="text-end">{{ number_format($st->total_in, 2) }}</td><td class="text-end">{{ number_format($st->total_out, 2) }}</td><td colspan="2"></td></tr></tfoot>
      </table>
      </div>
    </div>
  </section>
</div></div>
@endsection
