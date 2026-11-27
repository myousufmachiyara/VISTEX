<!doctype html>
<html><head><meta charset="utf-8"><title>Packing List {{ $pl->packing_no }}</title>
<style>
  body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #000; margin: 16px; }
  .hdr td { padding: 2px 8px 2px 0; font-weight: bold; } .hdr td.v { font-weight: normal; }
  h1 { text-align: center; font-size: 18px; margin: 0 0 8px; letter-spacing: 1px; }
  .pl-table { border-collapse: collapse; width: 100%; margin-top: 8px; }
  .pl-table th, .pl-table td { border: 1px solid #000; padding: 3px 5px; }
  .pl-table th { background: #d9d9d9; font-size: 10px; } .r { text-align: right; } .c { text-align: center; }
  .sub td { font-weight: bold; background: #f2f2f2; } .tot td { font-weight: bold; background: #d9d9d9; }
  .noprint { margin-bottom: 10px; } @media print { .noprint { display: none; } body { margin: 0; } }
</style></head>
<body>
  <div class="noprint"><button onclick="window.print()">Print</button> <a href="{{ route('job_production.packing.show', [$p->id, $pl->id]) }}">Back</a></div>
  <h1>PACKING LIST</h1>
  <table class="hdr">
    <tr><td>DATE</td><td class="v">{{ $pl->packing_date->format('d/m/Y') }}</td></tr>
    <tr><td>CUSTOMER</td><td class="v">{{ strtoupper($p->job->customer->name ?? '') }}</td></tr>
    @if($pl->ship_to)<tr><td>SHIP</td><td class="v">{{ strtoupper($pl->ship_to) }}</td></tr>@endif
    <tr><td>COLLECTION</td><td class="v">{{ $pl->collection }}</td></tr>
    <tr><td>PO #</td><td class="v">{{ $p->job->customer_po_number }}</td></tr>
  </table>
  @include('packing_lists._table')
  <p style="margin-top:6px">{{ $pl->packing_no }}{{ $pl->isDraft() ? ' — DRAFT' : '' }}</p>
</body></html>
