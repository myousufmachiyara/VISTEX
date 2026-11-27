{{-- Packing list table in the client's layout. Vars: $pl, $p --}}
@php
  $bolting = $pl->isBolting();
  $po = $p->job->customer_po_number;
  $f = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
  $groups = $pl->rows->groupBy('cutting_program_line_id');
  $poQtyTotal = $groups->sum(fn($g) => (float) ($g->first()->programLine->total_yards ?? 0));
  $prevPallet = null;
@endphp
<table class="pl-table">
  <thead><tr>
    <th>PO #</th><th>COLLECTION</th><th>DESCRIPTION</th><th>SKU{{ $bolting ? '' : ' #' }}</th><th>WIDTH</th><th class="r">PO QTY</th>
    @if($bolting)<th class="r">PER BOLT YARD</th><th class="r">BOLT QTY</th><th class="r">PACKED YARD</th><th class="r">CTN #</th>
    @else<th class="r">ROLL #</th><th class="r">YARD</th>@endif
    <th class="c">%</th><th class="c">pallet</th>
  </tr></thead>
  <tbody>
  @foreach($groups as $lineId => $rows)
    @php $line = $rows->first()->programLine; @endphp
    @foreach($rows as $i => $r)
      <tr>
        <td>{{ $po }}</td><td>{{ $pl->collection }}</td><td>{{ $line->design ?? '' }}</td><td>{{ $line->sku ?? '' }}</td><td>{{ $line->width ?? '' }}</td>
        <td class="r">{{ $i === $rows->keys()->first() ? $f($line->total_yards ?? 0) : '' }}</td>
        @if($bolting)
          <td class="r">{{ $f($r->yards_per_bolt) }}</td><td class="r">{{ $f($r->bolts) }}</td><td class="r">{{ $f($r->yards) }}</td><td class="r">{{ $r->package_no }}</td>
        @else
          <td class="r">{{ $r->package_no }}</td><td class="r">{{ $f($r->yards) }}</td>
        @endif
        <td class="c">{{ $r->is_tp ? 'T/P' : '' }}</td>
        <td class="c">{{ $r->pallet_no !== null && $r->pallet_no !== $prevPallet ? $r->pallet_no : '' }}</td>
      </tr>
      @php $prevPallet = $r->pallet_no ?? $prevPallet; @endphp
    @endforeach
    @if($groups->count() > 1)
      @php $po1 = (float) ($line->total_yards ?? 0); $y1 = $rows->sum('yards'); @endphp
      <tr class="sub"><td colspan="5">{{ $line->sku ?? '' }} total</td><td class="r">{{ $f($po1) }}</td>
        @if($bolting)<td></td><td class="r">{{ $f($rows->sum('bolts')) }}</td><td class="r">{{ $f($y1) }}</td><td class="r">{{ $rows->count() }}</td>
        @else<td class="r">{{ $rows->count() }}</td><td class="r">{{ $f($y1) }}</td>@endif
        <td class="c">{{ $po1 > 0 ? number_format($y1 / $po1 * 100, 1) . '%' : '' }}</td><td></td></tr>
    @endif
  @endforeach
  </tbody>
  <tfoot>
    @php $yd = $pl->rows->sum('yards'); @endphp
    <tr class="tot"><td colspan="5" class="c">&lt;&lt;&lt;&lt;&lt;&lt;&lt;&lt;&nbsp;&nbsp; G.TOTAL &nbsp;=&gt;&gt;&gt;&gt;&gt;&gt;&gt;</td><td class="r">{{ $f($poQtyTotal) }}</td>
      @if($bolting)<td></td><td class="r">{{ $f($pl->rows->sum('bolts')) }}</td><td class="r">{{ $f($yd) }}</td><td class="r">{{ $pl->rows->count() }}</td>
      @else<td class="r">{{ $pl->rows->count() }}</td><td class="r">{{ $f($yd) }}</td>@endif
      <td class="c">{{ $poQtyTotal > 0 ? number_format($yd / $poQtyTotal * 100, 1) . '%' : '' }}</td>
      <td class="c">{{ $pl->rows->pluck('pallet_no')->filter()->unique()->count() ?: '' }}</td></tr>
  </tfoot>
</table>
