@extends('layouts.app')
@section('title', 'Cutting Program — Preview')
@section('content')
@php
  $n = fn($v, $d = 2) => $v === null || $v === '' ? '—' : (!is_numeric($v) ? $v : ($d === 0 ? number_format((float) $v) : rtrim(rtrim(number_format((float) $v, $d), '0'), '.')));
  $labels = ['planned_ship_date' => 'Ship date', 'customer_name' => 'Customer', 'shipment_type' => 'Direct/Drop', 'consignee' => 'Consignee', 'po_number' => 'PO',
    'sku' => 'SKU', 'design' => 'Design', 'width' => 'Width', 'quality' => 'Quality', 'article' => 'Article', 'put_up' => 'Put-up', 'put_up_yards' => 'Put-up yd',
    'total_yards' => 'Total yards', 'total_units' => 'Units', 'allowance_pct' => 'Allowance %', 'tp_allowed' => 'TP', 'bolt_tube_size' => 'Bolt/Tube', 'belly_band' => 'BellyBand'];
@endphp
<div class="row"><div class="col">
  <section class="card">
    <header class="card-header"><h2 class="card-title">Preview — {{ $fileName }} <small class="text-muted">(tab "{{ $parsed['sheet'] }}")</small></h2></header>
    <div class="card-body">
      <div class="d-flex flex-wrap gap-4 mb-3">
        <div><span class="badge bg-success fs-6">{{ count($p['new']) }}</span> new</div>
        <div><span class="badge bg-info fs-6">{{ count($p['changed']) }}</span> changed</div>
        <div><span class="badge bg-secondary fs-6">{{ $p['same'] }}</span> unchanged</div>
        <div><span class="badge bg-warning text-dark fs-6">{{ $p['missing']->count() }}</span> no longer in the sheet</div>
        <div class="text-muted">{{ count($parsed['rows']) }} lines · {{ $n(array_sum(array_column($parsed['rows'], 'total_yards'))) }} yards</div>
      </div>
      @if($parsed['warnings'])
        <div class="alert alert-warning small"><strong>Check these rows:</strong><ul class="mb-0">@foreach($parsed['warnings'] as $w)<li>{{ $w }}</li>@endforeach</ul></div>
      @endif

      @if($p['changed'])
      <h6 class="mt-3">Changed lines</h6>
      <table class="table table-sm table-bordered small">
        <thead><tr><th>Row</th><th>PO</th><th>SKU</th><th>Article</th><th>Consignee</th><th>What changes</th></tr></thead>
        <tbody>
        @foreach($p['changed'] as $c)
          <tr><td>{{ $c['row']['sheet_row'] }}</td><td>{{ $c['row']['po_number'] }}</td><td>{{ $c['row']['sku'] }}</td><td>{{ $c['row']['article'] }}</td><td>{{ $c['row']['consignee'] ?: '—' }}</td>
            <td>@foreach($c['diff'] as $field => [$old, $new])<div><strong>{{ $labels[$field] ?? $field }}:</strong> {{ $n($old) }} → <span class="text-primary">{{ $n($new) }}</span></div>@endforeach</td></tr>
        @endforeach
        </tbody>
      </table>
      @endif

      @if($p['missing']->isNotEmpty())
      <h6 class="mt-3">No longer in the sheet <small class="text-muted">(kept and marked, not deleted)</small></h6>
      <table class="table table-sm table-bordered small">
        <thead><tr><th>Ship date</th><th>Customer</th><th>PO</th><th>SKU</th><th>Article</th><th class="text-end">Yards</th></tr></thead>
        <tbody>@foreach($p['missing'] as $l)<tr><td>{{ $l->planned_ship_date?->format('d-M-Y') }}</td><td>{{ $l->customer_name }}</td><td>{{ $l->po_number }}</td><td>{{ $l->sku }}</td><td>{{ $l->article }}</td><td class="text-end">{{ $n($l->total_yards) }}</td></tr>@endforeach</tbody>
      </table>
      @endif

      @if($p['new'])
      <h6 class="mt-3">New lines</h6>
      <div class="table-responsive" style="max-height:420px">
      <table class="table table-sm table-bordered small">
        <thead class="text-nowrap"><tr><th>Row</th><th>Ship date</th><th>Customer</th><th>PO</th><th>SKU</th><th>Design</th><th>Article</th><th class="text-end">Put-up</th><th class="text-end">Yards</th><th class="text-end">Units</th><th>Consignee</th></tr></thead>
        <tbody>
        @foreach($p['new'] as $r)
          <tr><td>{{ $r['sheet_row'] }}</td><td class="text-nowrap">{{ $r['planned_ship_date'] ? \Carbon\Carbon::parse($r['planned_ship_date'])->format('d-M-Y') : '—' }}</td><td>{{ $r['customer_name'] }}</td><td>{{ $r['po_number'] }}</td>
            <td class="text-nowrap">{{ $r['sku'] }}</td><td>{{ $r['design'] }}</td><td>{{ $r['article'] }}</td><td class="text-end">{{ $n($r['put_up']) }}</td>
            <td class="text-end">{{ $n($r['total_yards']) }}</td><td class="text-end">{{ $n($r['total_units'], 0) }}</td><td>{{ $r['consignee'] ?: '—' }}</td></tr>
        @endforeach
        </tbody>
      </table>
      </div>
      @endif
      @if(!$p['new'] && !$p['changed'] && $p['missing']->isEmpty())
        <div class="alert alert-info">Nothing has changed since the last import.</div>
      @endif
    </div>
    <footer class="card-footer d-flex justify-content-between">
      <a href="{{ route('cutting_programs.import') }}" class="btn btn-default">Cancel</a>
      <form method="POST" action="{{ route('cutting_programs.confirm') }}">@csrf<input type="hidden" name="token" value="{{ $token }}">
        <button class="btn btn-primary" @disabled(!$p['new'] && !$p['changed'] && $p['missing']->isEmpty())>Confirm Import</button></form>
    </footer>
  </section>
</div></div>
@endsection
