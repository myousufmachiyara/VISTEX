<!doctype html>
<html><head><meta charset="utf-8"><title>Accessory Consumption {{ $pl->packing_no }}</title>
<style>
  body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #000; margin: 16px; }
  h1 { font-size: 16px; margin: 0 0 10px; }
  .hdr td { padding: 3px 10px 3px 0; } .hdr td.k { font-weight: bold; }
  table.t { border-collapse: collapse; width: 100%; margin-top: 10px; } table.t th, table.t td { border: 1px solid #000; padding: 4px 6px; }
  table.t th { background: #d9d9d9; } .r { text-align: right; }
  .sig { display: flex; justify-content: space-between; margin-top: 60px; } .sig div { width: 22%; border-top: 1px solid #000; text-align: center; padding-top: 4px; font-weight: bold; }
  .noprint { margin-bottom: 10px; } @media print { .noprint { display: none; } body { margin: 0; } }
</style></head>
<body>
  <div class="noprint"><button onclick="window.print()">Print</button> <a href="{{ route('job_production.packing.show', [$p->id, $pl->id]) }}">Back</a></div>
  <h1>Accessory Consumption Detail</h1>
  <table class="hdr">
    <tr><td class="k">Date:</td><td>{{ $pl->packing_date->format('d/m/Y') }}</td><td class="k">Packing List:</td><td>{{ $pl->packing_no }}</td></tr>
    <tr><td class="k">Customer:</td><td>{{ strtoupper($p->job->customer->name ?? '') }}</td><td class="k">Invoice No:</td><td>&nbsp;</td></tr>
    <tr><td class="k">Collection(s):</td><td>{{ $pl->collection }}</td><td class="k">PO(s):</td><td>{{ $p->job->customer_po_number }}</td></tr>
    <tr><td class="k">Comments:</td><td colspan="3">{{ $pl->remarks }}</td></tr>
  </table>
  <table class="t">
    <thead><tr><th style="width:50px">Sr. #</th><th>SKU #</th><th>Item Name</th><th>Unit of Measurement (UOM)</th><th class="r">Total Qty. Used</th></tr></thead>
    <tbody>
    @forelse($pl->consumptions as $i => $c)
      <tr><td>{{ $i + 1 }}</td><td>{{ $c->product->sku ?? '' }}</td><td>{{ $c->product->name ?? '' }}</td><td>{{ $c->product->measurementUnit->name ?? '' }}</td>
        <td class="r">{{ rtrim(rtrim(number_format($c->quantity, 4), '0'), '.') }}</td></tr>
    @empty
      <tr><td colspan="5">No packaging recorded.</td></tr>
    @endforelse
    </tbody>
  </table>
  <div class="sig"><div>Prepared By</div><div>Approved By</div><div>Issued By</div><div>Received by</div></div>
</body></html>
