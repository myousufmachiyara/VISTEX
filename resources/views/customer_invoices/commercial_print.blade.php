<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $invoice->invoice_no }} — Commercial Invoice</title>
@php
  $i = $invoice;
  $c = $company;
  $sym = ['USD' => '$', 'EUR' => '€', 'GBP' => '£'][$i->currency] ?? '';
  $money = fn($v) => $sym ? $sym . number_format((float) $v, 2) : number_format((float) $v, 2) . ' ' . $i->currency;
  $qty = fn($v) => number_format((float) $v, abs($v - round($v)) < 0.005 ? 0 : 2);
  // One line per SKU (cutting program line); an SKU can span several delivered lots
  $lines = $i->items->groupBy(fn($it) => $it->cutting_program_line_id ?: 'i' . $it->id)->map(function ($g) {
      $f = $g->first(); $l = $f->programLine;
      return ['po' => $l->po_number ?? '', 'sku' => $l->sku ?? ($f->product->sku ?? ''), 'description' => $f->description, 'uom' => $f->unit ?: 'YD',
              'qty' => $g->sum('quantity'), 'packages' => $g->sum('packages'), 'rate' => $f->rate, 'amount' => $g->sum('amount')];
  })->values();
  $cancelled = $i->status === 'Cancelled';
  $stamp = ($i->created_at ?? now())->copy()->timezone('Asia/Karachi');
@endphp
<style>
  :root { --g:#7a9563; --gd:#5f7a49; --gl:#eef2e8; --ink:#2b2f33; --mute:#6b7280; --line:#cfd6c6; }
  * { box-sizing:border-box; }
  body { font-family:"Segoe UI", Calibri, Arial, sans-serif; color:var(--ink); font-size:11px; margin:0; background:#fff; }
  .page { max-width:1120px; margin:0 auto; padding:22px 26px 40px; position:relative; }
  .top { display:flex; justify-content:space-between; align-items:flex-start; border-bottom:2px solid var(--g); padding-bottom:10px; }
  .top img { height:54px; }
  .title { text-align:right; }
  .title h1 { margin:6px 0 2px; font-size:20px; letter-spacing:5px; color:var(--gd); font-weight:600; }
  .title div { color:var(--mute); font-size:10px; }
  table { width:100%; border-collapse:collapse; }
  .kv td { border:1px solid var(--line); padding:4px 8px; vertical-align:top; }
  .kv td.k { background:var(--gl); font-weight:600; width:16%; }
  .kv.half td.k { width:22%; }
  .grid2 { display:flex; gap:28px; }
  .grid2 > div { flex:1; }
  h3 { color:var(--gd); letter-spacing:3px; font-size:11px; margin:16px 0 5px; font-weight:700; text-transform:uppercase; }
  .ship td.k { width:18%; } .ship td.v { width:32%; }
  .lines th { background:var(--g); color:#fff; padding:5px 6px; font-size:10px; font-weight:600; border:1px solid var(--g); }
  .lines td { border:1px solid var(--line); padding:5px 6px; }
  .lines tfoot td { background:var(--gd); color:#fff; font-weight:700; border-color:var(--gd); }
  .r { text-align:right; } .c { text-align:center; } .b { font-weight:700; }
  .approve .name { font-weight:700; font-size:13px; margin-top:2px; }
  .approve div { line-height:1.5; }
  .foot { text-align:center; color:var(--mute); font-size:9px; margin-top:30px; }
  .void { position:absolute; top:240px; left:0; right:0; text-align:center; font-size:110px; color:rgba(200,0,0,.12); transform:rotate(-18deg); font-weight:800; pointer-events:none; }
  .noprint { position:fixed; right:16px; bottom:16px; }
  .noprint button { background:var(--g); color:#fff; border:0; padding:8px 16px; border-radius:4px; cursor:pointer; font-size:13px; }
  @media print { .noprint { display:none; } .page { padding:0; max-width:none; } @page { size:A4 landscape; margin:9mm; } }
</style>
</head>
<body onload="setTimeout(() => window.print(), 300)">
<div class="noprint"><button onclick="window.print()">Print</button></div>
<div class="page">
  @if($cancelled)<div class="void">CANCELLED</div>@endif
  <div class="top">
    <img src="{{ asset('assets/img/vistex-logo.png') }}" alt="Vistex">
    <div class="title"><h1>COMMERCIAL INVOICE</h1><div>Invoice No. {{ $i->invoice_no }}</div></div>
  </div>

  <table class="kv" style="margin-top:12px">
    <tr><td class="k">Invoice No.</td><td>{{ $i->invoice_no }}</td></tr>
    <tr><td class="k">Date</td><td>{{ $i->invoice_date->format('d/m/Y') }}</td></tr>
    <tr><td class="k">Container No.</td><td>{{ $i->container_no ?: '—' }}</td></tr>
  </table>

  <div class="grid2">
    <div>
      <h3>Shipper</h3>
      <table class="kv half">
        <tr><td class="k">Shipper</td><td>{{ $c['company_name'] ?? '' }}</td></tr>
        <tr><td class="k">Address</td><td>{{ $c['company_address'] ?? '' }}</td></tr>
        @if(!empty($c['company_ntn']))<tr><td class="k">NTN</td><td>{{ $c['company_ntn'] }}</td></tr>@endif
        @if(!empty($c['company_stn']))<tr><td class="k">STN</td><td>{{ $c['company_stn'] }}</td></tr>@endif
      </table>
    </div>
    <div>
      <h3>Consignee</h3>
      <table class="kv half">
        <tr><td class="k">Consignee</td><td>{{ $i->consignee_name ?: ($i->customer->name ?? '') }}</td></tr>
        <tr><td class="k">Address</td><td>{{ $i->consignee_address ?: ($i->customer->address ?? '') }}</td></tr>
      </table>
    </div>
  </div>

  <h3>Shipment Details</h3>
  <table class="kv ship">
    <tr><td class="k">Shipping Method</td><td class="v">{{ $i->shipping_method ?: '—' }}</td><td class="k">Payment Terms</td><td class="v">{{ $i->payment_terms ?: '—' }}</td></tr>
    <tr><td class="k">FI Number</td><td class="v">{{ $i->fi_number ?: 'N/A' }}</td><td class="k">Currency</td><td class="v">{{ $i->currency }}</td></tr>
    <tr><td class="k">Country of Origin</td><td class="v">{{ $i->country_of_origin ?: '—' }}</td><td class="k">H.S Code</td><td class="v">{{ $i->hs_code ?: '—' }}</td></tr>
    <tr><td class="k">Shipped From</td><td class="v">{{ $i->shipped_from ?: '—' }}</td><td class="k">Destination</td><td class="v">{{ $i->destination ?: '—' }}</td></tr>
    <tr><td class="k">Total Packages</td><td class="v">{{ $i->total_packages }}</td><td class="k">Collection</td><td class="v">{{ $i->collection ?: '—' }}</td></tr>
  </table>

  <h3>Line Items — Vistex Invoice Number: {{ $i->invoice_no }} — Customer PO Number(s): {{ $i->customer_po_numbers }}</h3>
  <table class="lines">
    <thead><tr><th class="c">S.No</th><th class="c">PO #</th><th class="c">Collection</th><th class="c">SKU</th><th class="c">Description</th>
      <th class="c">UOM</th><th class="c">Qty</th><th class="c">Packages</th><th class="c">Unit Rate</th><th class="c">Amount</th></tr></thead>
    <tbody>
    @foreach($lines as $n => $l)
      <tr><td class="c">{{ $n + 1 }}</td><td class="c">{{ $l['po'] }}</td><td class="c">{{ $i->collection }}</td><td class="c b">{{ $l['sku'] }}</td>
        <td>{{ $l['description'] }}</td><td class="c">{{ $l['uom'] }}</td><td class="r">{{ $qty($l['qty']) }}</td><td class="r">{{ $l['packages'] }}</td>
        <td class="r b">{{ $money($l['rate']) }}</td><td class="r b">{{ $money($l['amount']) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="6" class="r">GRAND TOTAL</td><td class="r">{{ $qty($lines->sum('qty')) }} YD</td><td class="r">{{ $lines->sum('packages') }}</td>
      <td></td><td class="r">{{ $money($i->total) }}</td></tr></tfoot>
  </table>

  <h3>Banking Information</h3>
  <table class="kv ship">
    <tr><td class="k">Bank Name</td><td class="v">{{ $c['bank_name'] ?? '' }}</td><td class="k">Bank Address</td><td class="v">{{ $c['bank_address'] ?? '' }}</td></tr>
    <tr><td class="k">SWIFT Code</td><td class="v">{{ $c['bank_swift'] ?? '' }}</td><td class="k">Account Title</td><td class="v">{{ $c['bank_account_title'] ?? '' }}</td></tr>
    <tr><td class="k">IBAN</td><td class="v">{{ $c['bank_iban'] ?? '' }}</td><td class="k"></td><td class="v"></td></tr>
  </table>

  <h3>Approved By</h3>
  <div class="approve">
    <div class="name">{{ $c['approver_name'] ?? '' }}</div>
    <div>{{ $c['approver_designation'] ?? '' }}</div>
    <div>{{ $c['company_name'] ?? '' }}</div>
    <div style="color:var(--mute)">Date: {{ $i->invoice_date->format('j F Y') }} | Time: {{ $stamp->format('H:i') }} PKT</div>
  </div>

  <div class="foot">{{ $c['company_name'] ?? '' }} • {{ $c['company_address'] ?? '' }}</div>
</div>
</body>
</html>
