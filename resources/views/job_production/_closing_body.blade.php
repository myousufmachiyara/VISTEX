{{-- Job closing report body — shared by the screen and the print. Needs $p, $r. --}}
@php
  $n = fn($v, $d = 2) => number_format((float) $v, $d);
  $yd = fn($m) => (float) $m / \App\Services\JobClosingService::YD;
  $lots = collect($r['lots']);
  $cols = collect(\App\Services\JobClosingService::COLUMNS)->filter(fn($l, $k) => $lots->sum($k) != 0 || in_array($k, ['dispatched', 'wastage', 'leftover']));
  $recv = $lots->sum('received');
  $pct = fn($v) => $recv > 0 ? $n($v / $recv * 100, 1) . '%' : '—';
  $inProcess = $lots->sum(fn($l) => $l['opened'] + $l['remedy'] + $l['reprocess'] + $l['at_mill'] + $l['qc_passed'] + $l['cut']);
  $tiles = [
    ['Received', $recv, 'All fabric received for the PO'],
    ['Dispatched', $lots->sum('dispatched'), 'Left the gate to the customer'],
    ['Packed, at gate', $lots->sum('packed'), 'Packed, not yet dispatched'],
    ['In process', $inProcess, 'Opened, QC, remedy, reprocess, cut'],
    ['Unopened', $lots->sum('fresh'), 'Packs still packed'],
    ['Leftover + pieces', $lots->sum('leftover') + $lots->sum('remnant'), 'Stays in stock, same design / lot'],
    ['Wastage', $lots->sum('wastage'), 'Cutting wastage'],
    ['Other', $lots->sum('other') + $lots->sum('rejected') + $lots->sum('other_status'), 'Rejected, mill shrinkage, adjustments'],
  ];
  $q = $r['qc']; $w = $r['wastage']; $pk = $r['packing']; $mo = $r['money'];
  $qp = fn($v) => $q['checked'] > 0 ? $n($v / $q['checked'] * 100, 1) . '%' : '—';
@endphp

<h4 class="cr-h">1. Fabric — where it went <small>(meters; yards in brackets)</small></h4>
<div class="cr-tiles">
  @foreach($tiles as [$label, $v, $hint])
    <div class="cr-tile"><div class="t">{{ $label }}</div><div class="v">{{ $n($v) }} m</div><div class="s">{{ $n($yd($v)) }} yd · {{ $pct($v) }}</div><div class="h">{{ $hint }}</div></div>
  @endforeach
</div>
<div class="cr-scroll">
<table class="cr">
  <thead><tr><th>Lot</th><th class="r">Received</th>@foreach($cols as $k => $l)<th class="r">{{ $l }}</th>@endforeach<th class="r">Other movements</th></tr></thead>
  <tbody>
  @forelse($lots as $l)
    <tr><td>{{ $l['lot_no'] }}</td><td class="r b">{{ $n($l['received']) }}</td>
      @foreach($cols as $k => $_)<td class="r">{{ $l[$k] != 0 ? $n($l[$k]) : '—' }}</td>@endforeach
      <td class="r">{{ abs($l['other']) > 0.0005 ? $n($l['other']) : '—' }}</td></tr>
  @empty
    <tr><td colspan="{{ $cols->count() + 3 }}" class="mute">No fabric received for this job's processing POs yet.</td></tr>
  @endforelse
  </tbody>
  @if($lots->count())
  <tfoot>
    <tr><td>Total m</td><td class="r">{{ $n($recv) }}</td>@foreach($cols as $k => $_)<td class="r">{{ $n($lots->sum($k)) }}</td>@endforeach<td class="r">{{ $n($lots->sum('other')) }}</td></tr>
    <tr class="sub"><td>Total yd</td><td class="r">{{ $n($yd($recv)) }}</td>@foreach($cols as $k => $_)<td class="r">{{ $n($yd($lots->sum($k))) }}</td>@endforeach<td class="r">{{ $n($yd($lots->sum('other'))) }}</td></tr>
  </tfoot>
  @endif
</table>
</div>
<div class="note">Received = GRNs of the job's processing POs. Other movements = received less everything accounted for (mill shrinkage on reprocess, returns to the mill, adjustments).</div>

<div class="cr-2">
  <div>
    <h4 class="cr-h">2. QC <small>({{ $q['count'] }} checks, meters)</small></h4>
    <table class="cr">
      <thead><tr><th>Result</th><th class="r">Meters</th><th class="r">% of checked</th></tr></thead>
      <tbody>
        <tr><td>Checked</td><td class="r b">{{ $n($q['checked']) }}</td><td class="r">100%</td></tr>
        <tr><td>Passed A</td><td class="r">{{ $n($q['pass_a']) }}</td><td class="r">{{ $qp($q['pass_a']) }}</td></tr>
        <tr><td>Passed B</td><td class="r">{{ $n($q['pass_b']) }}</td><td class="r">{{ $qp($q['pass_b']) }}</td></tr>
        @if($q['pass_c'] > 0)<tr><td>Passed C</td><td class="r">{{ $n($q['pass_c']) }}</td><td class="r">{{ $qp($q['pass_c']) }}</td></tr>@endif
        <tr><td>Reprocess at mill</td><td class="r">{{ $n($q['reprocess']) }}</td><td class="r">{{ $qp($q['reprocess']) }}</td></tr>
        <tr><td>Remedy in-house</td><td class="r">{{ $n($q['remedy']) }}</td><td class="r">{{ $qp($q['remedy']) }}</td></tr>
      </tbody>
    </table>
    @if($q['defects'])<div class="note"><b>Defects found:</b> @foreach($q['defects'] as $d => $c){{ $d }} ({{ $c }}){{ $loop->last ? '' : ', ' }}@endforeach</div>@endif
    @if($q['remedies']->count())<div class="note"><b>Remedies:</b> @foreach($q['remedies'] as $rm){{ $rm->status }}: {{ $rm->n }} ({{ $n($rm->q) }} m){{ $loop->last ? '' : ' · ' }}@endforeach</div>@endif
  </div>
  <div>
    <h4 class="cr-h">3. Cutting &amp; wastage <small>(yards)</small></h4>
    <table class="cr">
      <thead><tr><th>Category</th><th class="r">Yards</th><th class="r">% of fabric taken</th></tr></thead>
      <tbody>
        <tr><td>Fabric taken for cutting</td><td class="r b">{{ $n($w['taken']) }}</td><td class="r">100%</td></tr>
        <tr><td>Cut to program</td><td class="r">{{ $n($w['cut']) }}</td><td class="r">{{ $n($w['cut_pct'], 1) }}%</td></tr>
        @foreach($w['categories'] as $c)
          <tr><td>{{ $c['name'] }} <span class="mute">{{ $c['is_waste'] ? '(wastage)' : '(usable pieces)' }}</span></td><td class="r">{{ $n($c['yards']) }}</td><td class="r">{{ $n($c['pct'], 1) }}%</td></tr>
        @endforeach
        <tr><td>Leftover <span class="mute">(stays in stock)</span></td><td class="r">{{ $n($w['leftover']) }}</td><td class="r">{{ $n($w['leftover_pct'], 1) }}%</td></tr>
      </tbody>
      <tfoot><tr><td>Total wastage</td><td class="r">{{ $n($w['waste']) }}</td><td class="r">{{ $w['taken'] > 0 ? $n($w['waste'] / $w['taken'] * 100, 1) : '0.0' }}%</td></tr></tfoot>
    </table>
  </div>
</div>

<h4 class="cr-h">4. By SKU <small>(yards)</small></h4>
<div class="cr-scroll">
<table class="cr">
  <thead><tr><th>PO #</th><th>SKU</th><th>Article</th><th>Put-up</th><th>Consignee</th><th class="r">PO qty</th><th class="r">Units cut</th><th class="r">Cut</th>
    <th class="r">Wastage + pieces</th><th class="r">Leftover</th><th class="r">Packed</th><th class="r">Pkgs</th><th class="r">% of PO</th><th class="r">Dispatched</th><th class="r">Invoiced</th><th class="r">Amount</th></tr></thead>
  <tbody>
  @forelse($r['lines'] as $x)
    <tr><td>{{ $x['line']->po_number }}</td><td class="b">{{ $x['line']->sku }}</td><td>{{ $x['line']->article }}</td><td>{{ $x['line']->put_up_label }}</td><td>{{ $x['line']->consignee ?: '—' }}</td>
      <td class="r">{{ $n($x['po_yards']) }}</td><td class="r">{{ $x['units'] ? $n($x['units'], 0) : '—' }}</td><td class="r">{{ $n($x['cut']) }}</td>
      <td class="r">{{ $n($x['waste']) }}</td><td class="r">{{ $n($x['leftover']) }}</td><td class="r b">{{ $n($x['packed']) }}</td><td class="r">{{ $x['packages'] }}</td>
      <td class="r {{ $x['pct'] !== null && $x['pct'] < 100 ? 'warn' : '' }}">{{ $x['pct'] !== null ? $n($x['pct'], 1) . '%' : '—' }}</td>
      <td class="r">{{ $n($x['dispatched']) }}</td><td class="r">{{ $n($x['invoiced']) }}</td><td class="r">{{ $x['amount'] ? $n($x['amount']) : '—' }}</td></tr>
  @empty
    <tr><td colspan="16" class="mute">No cutting program lines for PO {{ $p->job->customer_po_number }}.</td></tr>
  @endforelse
  </tbody>
  @if($r['lines']->count())
  @php $L = $r['lines']; $poT = $L->sum('po_yards'); @endphp
  <tfoot><tr><td colspan="5">Total</td><td class="r">{{ $n($poT) }}</td><td class="r">{{ $n($L->sum('units'), 0) }}</td><td class="r">{{ $n($L->sum('cut')) }}</td>
    <td class="r">{{ $n($L->sum('waste')) }}</td><td class="r">{{ $n($L->sum('leftover')) }}</td><td class="r">{{ $n($L->sum('packed')) }}</td><td class="r">{{ $L->sum('packages') }}</td>
    <td class="r">{{ $poT > 0 ? $n($L->sum('packed') / $poT * 100, 1) . '%' : '—' }}</td><td class="r">{{ $n($L->sum('dispatched')) }}</td><td class="r">{{ $n($L->sum('invoiced')) }}</td>
    <td class="r">{{ $n($L->sum('amount')) }}</td></tr></tfoot>
  @endif
</table>
</div>

<div class="cr-2">
  <div>
    <h4 class="cr-h">5. Packing &amp; invoices</h4>
    <table class="cr">
      <tbody>
        <tr><td>Final packing lists</td><td class="r">{{ $pk['lists'] }}{{ $pk['drafts'] ? " (+{$pk['drafts']} draft)" : '' }}</td></tr>
        <tr><td>Cartons / rolls</td><td class="r">{{ $pk['cartons'] }} / {{ $pk['rolls'] }}</td></tr>
        <tr><td>Bolts</td><td class="r">{{ $n($pk['bolts'], 0) }}</td></tr>
        <tr><td>Packed yards</td><td class="r b">{{ $n($pk['yards']) }}</td></tr>
        <tr><td>Packaging used (PKR)</td><td class="r">{{ $n($pk['packaging']) }}</td></tr>
      </tbody>
    </table>
    <table class="cr" style="margin-top:6px">
      <thead><tr><th>Invoice</th><th>Date</th><th class="r">Packages</th><th class="r">Amount</th><th>Status</th></tr></thead>
      <tbody>
      @forelse($r['invoices'] as $inv)
        <tr class="{{ $inv->status === 'Cancelled' ? 'mute' : '' }}"><td>{{ $inv->invoice_no }}</td><td>{{ $inv->invoice_date->format('d-M-Y') }}</td><td class="r">{{ $inv->total_packages }}</td>
          <td class="r">{{ $inv->currency }} {{ $n($inv->total) }}</td><td>{{ $inv->status_label }}</td></tr>
      @empty
        <tr><td colspan="5" class="mute">No commercial invoices.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <div>
    <h4 class="cr-h">6. Money <small>(PKR)</small></h4>
    <table class="cr">
      <tbody>
        <tr><td>Fabric received at cost</td><td class="r">{{ $n($lots->sum('received_amount')) }}</td></tr>
        <tr><td>Packaging added</td><td class="r">{{ $n($mo['packaging']) }}</td></tr>
        <tr><td>Sales invoiced{{ $mo['invoiced_fc']->count() ? ' (' . $mo['invoiced_fc']->map(fn($v, $c) => "{$c} " . $n($v))->implode(', ') . ')' : '' }}</td><td class="r b">{{ $n($mo['revenue']) }}</td></tr>
        <tr><td>Cost of goods dispatched</td><td class="r">{{ $n($mo['cogs']) }}</td></tr>
        <tr class="tot"><td>Gross profit{{ $mo['margin'] !== null ? ' (' . $n($mo['margin'], 1) . '%)' : '' }}</td><td class="r">{{ $n($mo['gross']) }}</td></tr>
        @if(($mo['expenses'] ?? 0) > 0)
        <tr><td>Production expenses (booked against this order)</td><td class="r">{{ $n($mo['expenses']) }}</td></tr>
        <tr class="tot"><td>Net profit after expenses{{ $mo['net_margin'] !== null ? ' (' . $n($mo['net_margin'], 1) . '%)' : '' }}</td><td class="r">{{ $n($mo['net']) }}</td></tr>
        @endif
        <tr><td>Held as leftover</td><td class="r">{{ $n($mo['leftover_value']) }}</td></tr>
        <tr><td>Held as usable pieces</td><td class="r">{{ $n($mo['remnant_value']) }}</td></tr>
        <tr><td>Held as wastage</td><td class="r">{{ $n($mo['wastage_value']) }}</td></tr>
      </tbody>
    </table>
    <div class="note">Gross profit = invoiced (at the invoice exchange rate) less the cost of the goods dispatched, which includes fabric, processing and packaging.</div>
  </div>
</div>
