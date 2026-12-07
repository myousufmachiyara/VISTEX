@extends('layouts.app')
@section('title', $doc ? 'Edit ' . $doc->doc_no : 'New Opening Stock')
@section('content')
@php
  $old = old('items');
  $seed = is_array($old) ? array_values($old) : $lines;
  $locOptions = $locations->map(fn($l) => ['id' => $l->id, 'name' => $l->name, 'mill' => !is_null($l->vendor_id)])->values();
@endphp
<div class="row"><div class="col">
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

  <form method="POST" action="{{ $doc ? route('opening_stock.update', $doc->id) : route('opening_stock.store') }}" id="osForm">
    @csrf @if($doc) @method('PUT') @endif
    <section class="card mb-3">
      <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h2 class="card-title">{{ $doc ? 'Edit ' . $doc->doc_no : 'New Opening Stock' }}</h2>
        <div class="d-flex gap-2">
          <a href="{{ route('opening_stock.template') }}" class="btn btn-sm btn-outline-secondary"><i class="fa fa-download"></i> Download template</a>
          <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#importModal"><i class="fa fa-upload"></i> Import from Excel</button>
        </div>
      </header>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-2"><label class="form-label fw-semibold">Document #</label><input class="form-control" value="{{ $doc->doc_no ?? 'Auto' }}" disabled></div>
          <div class="col-md-2"><label class="form-label fw-semibold">Posting (go-live) date</label>
            <input type="date" name="posting_date" class="form-control" required value="{{ old('posting_date', $doc?->posting_date?->toDateString() ?? now()->toDateString()) }}">
            <div class="form-text">All lines are posted on this date.</div></div>
          <div class="col-md-8"><label class="form-label fw-semibold">Remarks</label>
            <input name="remarks" class="form-control" maxlength="1000" value="{{ old('remarks', $doc->remarks ?? '') }}" placeholder="e.g. Greige at process mills as per stock report of 02-Dec-26"></div>
        </div>
      </div>
    </section>

    <section class="card mb-3">
      <header class="card-header d-flex justify-content-between align-items-center">
        <h2 class="card-title mb-0">Stock lines</h2>
        <span class="small text-muted">At a mill location only greige fabric is allowed. Leave Lot No blank to get one automatically.</span>
      </header>
      <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0 align-middle" id="osTable">
          <thead class="table-light"><tr>
            <th style="width:36px">#</th><th style="min-width:220px">Location</th><th style="min-width:260px">Product</th><th style="width:130px">Lot No</th>
            <th style="width:90px" class="text-end">Bags / Rolls</th><th style="width:120px" class="text-end">Quantity</th><th style="width:60px">Unit</th>
            <th style="width:100px" class="text-end">Rate</th><th style="width:120px" class="text-end">Amount</th><th style="min-width:150px">Supplier / Weaver</th>
            <th style="min-width:140px">Remarks</th><th style="width:36px"></th></tr></thead>
          <tbody></tbody>
          <tfoot class="table-light fw-bold"><tr><td colspan="5" class="text-end">Total</td><td class="text-end" id="totQty">0</td><td></td><td></td>
            <td class="text-end" id="totAmt">0</td><td colspan="3"></td></tr></tfoot>
        </table>
        </div>
        <div class="p-2"><button type="button" class="btn btn-sm btn-outline-primary" id="addLine">+ Add line</button></div>
      </div>
    </section>

    <div class="d-flex justify-content-end gap-2 mb-4">
      <a href="{{ $doc ? route('opening_stock.show', $doc->id) : route('opening_stock.index') }}" class="btn btn-default">Cancel</a>
      <button class="btn btn-primary">Save as Draft</button>
    </div>
  </form>
</div></div>

{{-- Excel import --}}
<div class="modal fade" id="importModal" tabindex="-1"><div class="modal-dialog modal-xl"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Import opening stock from Excel</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <p class="small mb-2">Columns (first row = headings, any order): <b>Location</b> (mill / warehouse name), <b>Product</b> (exact name or SKU), <b>Quantity</b>,
      and optionally Lot No, Bags / Rolls, Rate, Supplier, Remarks. Total rows are skipped. Nothing is saved until you save the form.</p>
    <div class="d-flex gap-2 align-items-center mb-3">
      <input type="file" id="importFile" class="form-control" accept=".xlsx,.xls,.csv" style="max-width:420px">
      <button type="button" class="btn btn-primary" id="checkFile">Check file</button>
      <span id="importStatus" class="small"></span>
    </div>
    <div id="importResult" class="table-responsive" style="max-height:55vh"></div>
  </div>
  <div class="modal-footer">
    <label class="me-auto small"><input type="checkbox" id="replaceLines" checked> Replace the lines already on the form</label>
    <button type="button" class="btn btn-default" data-bs-dismiss="modal">Close</button>
    <button type="button" class="btn btn-success" id="useRows" disabled>Add ready rows to the form</button>
  </div>
</div></div></div>
@endsection

@push('scripts')
<script>
(function () {
  const LOCATIONS = @json($locOptions);
  const PRODUCTS = @json($products);
  const SEED = @json($seed);
  const tbody = document.querySelector('#osTable tbody');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = (n, d = 2) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  let idx = 0;

  function productOptions(isMill, selected) {
    return '<option value="">— product —</option>' + PRODUCTS.filter(p => !isMill || p.greige || p.id == selected)
      .map(p => `<option value="${p.id}" ${p.id == selected ? 'selected' : ''}>${esc(p.name)}${p.sku ? ' (' + esc(p.sku) + ')' : ''}</option>`).join('');
  }
  function locationOptions(selected) {
    const own = LOCATIONS.filter(l => !l.mill), mill = LOCATIONS.filter(l => l.mill);
    const o = l => `<option value="${l.id}" data-mill="${l.mill ? 1 : 0}" ${l.id == selected ? 'selected' : ''}>${esc(l.name)}</option>`;
    return '<option value="">— location —</option>' + (own.length ? `<optgroup label="Our warehouses">${own.map(o).join('')}</optgroup>` : '')
      + (mill.length ? `<optgroup label="Mills (greige only)">${mill.map(o).join('')}</optgroup>` : '');
  }
  function isMill(locId) { const l = LOCATIONS.find(x => x.id == locId); return !!(l && l.mill); }

  function addRow(d = {}) {
    const i = idx++;
    const tr = document.createElement('tr');
    tr.innerHTML = `<td class="text-muted rowno"></td>
      <td><select name="items[${i}][location_id]" class="form-control form-control-sm loc" required>${locationOptions(d.location_id)}</select></td>
      <td><select name="items[${i}][product_id]" class="form-control form-control-sm prod" required>${productOptions(isMill(d.location_id), d.product_id)}</select></td>
      <td><input name="items[${i}][lot_no]" class="form-control form-control-sm" maxlength="100" value="${esc(d.lot_no)}" placeholder="auto"></td>
      <td><input name="items[${i}][bags]" type="number" step="0.01" min="0" class="form-control form-control-sm text-end" value="${esc(d.bags)}"></td>
      <td><input name="items[${i}][quantity]" type="number" step="0.001" min="0.001" class="form-control form-control-sm text-end qty" required value="${esc(d.quantity)}"></td>
      <td class="unit small"></td>
      <td><input name="items[${i}][rate]" type="number" step="0.0001" min="0" class="form-control form-control-sm text-end rate" value="${esc(d.rate)}"></td>
      <td class="text-end amt"></td>
      <td><input name="items[${i}][supplier_name]" class="form-control form-control-sm" maxlength="191" value="${esc(d.supplier_name)}"></td>
      <td><input name="items[${i}][remarks]" class="form-control form-control-sm" maxlength="255" value="${esc(d.remarks)}"></td>
      <td><button type="button" class="btn btn-sm btn-link text-danger del" title="Remove">&times;</button></td>`;
    tbody.appendChild(tr);
    tr.querySelector('.loc').addEventListener('change', e => {
      const sel = tr.querySelector('.prod'), cur = sel.value;
      sel.innerHTML = productOptions(isMill(e.target.value), cur);
      if (isMill(e.target.value) && cur && !PRODUCTS.find(p => p.id == cur && p.greige)) sel.value = '';
      refresh();
    });
    tr.addEventListener('input', refresh); tr.addEventListener('change', refresh);
    tr.querySelector('.del').addEventListener('click', () => { tr.remove(); refresh(); });
    refresh();
  }

  function refresh() {
    let q = 0, a = 0;
    tbody.querySelectorAll('tr').forEach((tr, n) => {
      tr.querySelector('.rowno').textContent = n + 1;
      const p = PRODUCTS.find(x => x.id == tr.querySelector('.prod').value);
      tr.querySelector('.unit').textContent = p ? p.unit : '';
      const qty = parseFloat(tr.querySelector('.qty').value) || 0, rate = parseFloat(tr.querySelector('.rate').value) || 0;
      tr.querySelector('.amt').textContent = fmt(qty * rate);
      q += qty; a += qty * rate;
    });
    document.getElementById('totQty').textContent = fmt(q, 3);
    document.getElementById('totAmt').textContent = fmt(a);
  }

  document.getElementById('addLine').addEventListener('click', () => addRow());
  (SEED.length ? SEED : [{}]).forEach(addRow);

  // ── Excel import ──
  let ready = [];
  document.getElementById('checkFile').addEventListener('click', async () => {
    const f = document.getElementById('importFile').files[0];
    const status = document.getElementById('importStatus'), out = document.getElementById('importResult'), use = document.getElementById('useRows');
    if (!f) { status.innerHTML = '<span class="text-danger">Choose a file first.</span>'; return; }
    status.textContent = 'Checking…'; out.innerHTML = ''; use.disabled = true; ready = [];
    const fd = new FormData(); fd.append('file', f); fd.append('_token', '{{ csrf_token() }}');
    try {
      const res = await fetch('{{ route('opening_stock.import_preview') }}', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
      const j = await res.json();
      if (!res.ok) { status.innerHTML = `<span class="text-danger">${esc(j.message || (j.errors ? Object.values(j.errors).flat().join(' ') : 'Could not read the file.'))}</span>`; return; }
      ready = j.rows.filter(r => !r.problems.length);
      status.innerHTML = `<span class="badge bg-success">${ready.length - j.warnings} ready</span> <span class="badge bg-warning text-dark">${j.warnings} warning</span> <span class="badge bg-danger">${j.errors} error</span>`;
      out.innerHTML = `<table class="table table-sm table-bordered small mb-0"><thead class="table-light"><tr><th>Row</th><th>Location</th><th>Product</th><th>Lot</th>
        <th class="text-end">Bags</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th>Supplier</th><th>Result</th></tr></thead><tbody>` +
        j.rows.map(r => `<tr class="${r.problems.length ? 'table-danger' : (r.warnings.length ? 'table-warning' : '')}"><td>${r.sheet_row}</td>
          <td>${esc(r.location_name || r.location_text)}</td><td>${esc(r.product_name || r.product_text)}</td><td>${esc(r.lot_no)}</td>
          <td class="text-end">${esc(r.bags)}</td><td class="text-end">${fmt(r.quantity, 3)} ${esc(r.unit || '')}</td><td class="text-end">${r.rate ? fmt(r.rate) : '—'}</td>
          <td>${esc(r.supplier_name)}</td><td>${r.problems.length ? '✕ ' + esc(r.problems.join('; ')) : (r.warnings.length ? '⚠ ' + esc(r.warnings.join('; ')) : '✓ Ready')}</td></tr>`).join('') + '</tbody></table>';
      use.disabled = !ready.length;
      use.textContent = `Add ${ready.length} ready row${ready.length === 1 ? '' : 's'} to the form`;
    } catch (e) { status.innerHTML = '<span class="text-danger">Could not read the file.</span>'; }
  });
  document.getElementById('useRows').addEventListener('click', () => {
    if (document.getElementById('replaceLines').checked) tbody.innerHTML = '';
    ready.forEach(r => addRow(r));
    refresh();
    bootstrap.Modal.getInstance(document.getElementById('importModal'))?.hide();
  });
})();
</script>
@endpush
