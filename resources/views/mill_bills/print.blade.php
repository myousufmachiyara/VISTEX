<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $bill->bill_no }} — Mill Bill</title>
<style>
  :root { --g:#7a9563; --gd:#5f7a49; --gl:#eef2e8; --line:#cfd6c6; --ink:#2b2f33; }
  * { box-sizing:border-box; }
  body { font-family:"Segoe UI", Calibri, Arial, sans-serif; color:var(--ink); font-size:11.5px; margin:0; }
  .page { max-width:820px; margin:0 auto; padding:24px 28px; }
  .top { display:flex; justify-content:space-between; align-items:flex-end; border-bottom:2px solid var(--g); padding-bottom:8px; }
  .top img { height:46px; } .top h1 { margin:0; font-size:18px; letter-spacing:4px; color:var(--gd); text-align:right; } .top div div { text-align:right; color:#6b7280; }
  table { width:100%; border-collapse:collapse; } .kv td { border:1px solid var(--line); padding:4px 8px; } .kv td.k { background:var(--gl); font-weight:600; width:18%; }
  .lines { margin-top:12px; } .lines th { background:var(--g); color:#fff; padding:5px; font-size:10.5px; } .lines td { border:1px solid var(--line); padding:5px; }
  .lines tfoot td { background:var(--gl); font-weight:700; } .r { text-align:right; }
  .void { color:#b91c1c; font-weight:700; letter-spacing:2px; }
  .sign { display:flex; gap:20px; margin-top:48px; } .sign div { flex:1; border-top:1px solid #999; text-align:center; padding-top:4px; color:#6b7280; }
  .noprint { position:fixed; right:16px; bottom:16px; } .noprint button { background:var(--g); color:#fff; border:0; padding:8px 16px; border-radius:4px; cursor:pointer; }
  @media print { .noprint { display:none; } .page { padding:0; } @page { size:A4; margin:10mm; } }
</style>
</head>
<body onload="setTimeout(() => window.print(), 300)">
<div class="noprint"><button onclick="window.print()">Print</button></div>
<div class="page">
  <div class="top"><img src="{{ asset('assets/img/vistex-logo.png') }}" alt="Vistex">
    <div><h1>MILL BILL</h1><div>{{ $bill->bill_no }}@if($bill->isCancelled()) · <span class="void">CANCELLED</span>@endif</div></div></div>
  <table class="kv" style="margin-top:12px">
    <tr><td class="k">Mill</td><td>{{ $bill->vendor->name ?? '' }}</td><td class="k">Mill's bill #</td><td>{{ $bill->vendor_bill_no }}</td></tr>
    <tr><td class="k">Bill date</td><td>{{ $bill->bill_date->format('d-M-Y') }}</td><td class="k">Due date</td><td>{{ $bill->due_date?->format('d-M-Y') }}</td></tr>
  </table>
  <table class="lines">
    <thead><tr><th>#</th><th>GRN</th><th>Date</th><th>PO</th><th>Job / PO</th><th class="r">Meters</th><th class="r">Rate</th><th class="r">Charge</th><th class="r">GST</th><th class="r">Total</th></tr></thead>
    <tbody>
    @foreach($bill->items as $it)
      <tr><td>{{ $loop->iteration }}</td><td>{{ $it->receiving->receiving_no ?? '' }}</td><td>{{ $it->receiving?->receiving_date?->format('d-M-Y') }}</td>
        <td>{{ $it->purchaseOrder->order_no ?? '' }}</td><td>{{ $it->purchaseOrder->job->customer_po_number ?? ($it->purchaseOrder->job->job_no ?? '—') }}</td>
        <td class="r">{{ number_format($it->meters, 2) }}</td><td class="r">{{ number_format($it->rate, 2) }}</td><td class="r">{{ number_format($it->charge_amount, 2) }}</td>
        <td class="r">{{ number_format($it->gst_amount, 2) }}</td><td class="r">{{ number_format($it->charge_amount + $it->gst_amount, 2) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="5" class="r">Total (PKR)</td><td class="r">{{ number_format($bill->meters, 2) }}</td><td></td><td class="r">{{ number_format($bill->charge_amount, 2) }}</td>
      <td class="r">{{ number_format($bill->gst_amount, 2) }}</td><td class="r">{{ number_format($bill->total, 2) }}</td></tr></tfoot>
  </table>
  @if($bill->remarks)<p><strong>Remarks:</strong> {{ $bill->remarks }}</p>@endif
  <div class="sign"><div>Prepared by ({{ $bill->creator->name ?? '' }})</div><div>Checked by</div><div>Approved by</div></div>
</div>
</body>
</html>
