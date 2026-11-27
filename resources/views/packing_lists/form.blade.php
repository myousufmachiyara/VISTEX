@extends('layouts.app')
@section('title', ($pl ? 'Edit ' . $pl->packing_no : 'New Packing List') . ' — ' . $p->production_no)
@section('content')
@php
  $job = $p->job;
  $bolting = $layout === 'bolting';
  $f = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
  $lines = $packable->map(fn($g) => ['id' => $g['line']->id, 'sku' => $g['line']->sku, 'article' => $g['line']->article, 'putup' => $g['line']->put_up_label,
      'ypu' => $g['line']->put_up_yards, 'tp' => strtoupper((string) $g['line']->tp_allowed) !== 'N', 'consignee' => $g['line']->consignee,
      'to_pack' => $g['to_pack_yards'], 'cut' => $g['cut_yards'], 'packed' => $g['packed_yards'], 'po_qty' => $g['line']->total_yards])->values();
  $existing = old('rows', $pl ? $pl->rows->map(fn($r) => ['cutting_program_line_id' => $r->cutting_program_line_id, 'package_no' => $r->package_no,
      'pallet_no' => $r->pallet_no, 'yards_per_bolt' => $r->yards_per_bolt, 'bolts' => $r->bolts, 'yards' => $r->yards, 'is_tp' => $r->is_tp ? 1 : 0])->values()->all() : []);
  $cons = old('consumptions', $pl ? $pl->consumptions->map(fn($c) => ['product_id' => $c->product_id, 'quantity' => $c->quantity])->values()->all() : []);
@endphp
<div class="row"><div class="col">
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  <form method="POST" action="{{ $pl ? route('job_production.packing.update', [$p->id, $pl->id]) : route('job_production.packing.store', $p->id) }}" id="plForm">
  @csrf @if($pl) @method('PUT') @endif
  <input type="hidden" name="layout" value="{{ $layout }}">

  <section class="card mb-3">
    <header class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h2 class="card-title mb-0">{{ $pl ? 'Edit ' . $pl->packing_no : 'New Packing List' }} — {{ $bolting ? 'Bolting' : 'Rolling' }}
        <small class="text-muted">{{ $p->production_no }} · {{ $job->customer->name ?? '' }} · PO {{ $job->customer_po_number }}</small></h2>
      @if(!$pl)
        <a href="{{ route('job_production.packing.create', [$p->id, 'layout' => $bolting ? 'rolling' : 'bolting']) }}" class="btn btn-sm btn-outline-secondary">Switch to {{ $bolting ? 'Rolling' : 'Bolting' }}</a>
      @endif
    </header>
    <div class="card-body">
      <div class="row g-2">
        <div class="col-md-2"><label class="small">Date</label><input type="date" name="packing_date" class="form-control form-control-sm" value="{{ old('packing_date', $pl?->packing_date?->format('Y-m-d') ?? date('Y-m-d')) }}" required></div>
        <div class="col-md-3"><label class="small">Packed at (warehouse)</label>
          <select name="location_id" class="form-control form-control-sm" required>
            @foreach($warehouses as $w)<option value="{{ $w->id }}" @selected(old('location_id', $pl->location_id ?? $defaultLocation) == $w->id)>{{ $w->name }}</option>@endforeach
          </select></div>
        <div class="col-md-3"><label class="small">Ship to</label><input name="ship_to" class="form-control form-control-sm" maxlength="255" value="{{ old('ship_to', $pl->ship_to ?? '') }}" placeholder="e.g. Hancock"></div>
        <div class="col-md-4"><label class="small">Collection</label><input name="collection" class="form-control form-control-sm" maxlength="255" value="{{ old('collection', $pl->collection ?? ($job->items->first()->collection ?? '')) }}"></div>
      </div>

      <h6 class="mt-3 mb-1 text-uppercase small text-muted">Ready to pack (cut, not yet on a final packing list)</h6>
      <div class="table-responsive">
      <table class="table table-sm table-bordered small mb-0 text-nowrap" id="readyTable">
        <thead><tr><th>SKU</th><th>Article</th><th class="text-end">Put-up</th><th>Consignee</th><th class="text-end">PO qty yd</th><th class="text-end">Cut yd</th><th class="text-end">Packed yd</th><th class="text-end">To pack yd</th><th class="text-end">On this list yd</th><th>T/P</th></tr></thead>
        <tbody>
        @foreach($lines as $l)
          <tr data-line="{{ $l['id'] }}"><td>{{ $l['sku'] }}</td><td>{{ $l['article'] }}</td><td class="text-end">{{ $l['putup'] }}</td><td>{{ $l['consignee'] ?: '—' }}</td>
            <td class="text-end">{{ number_format($l['po_qty'], 2) }}</td><td class="text-end">{{ number_format($l['cut'], 2) }}</td><td class="text-end">{{ number_format($l['packed'], 2) }}</td>
            <td class="text-end">{{ number_format($l['to_pack'], 2) }}</td><td class="text-end fw-bold on-list">0.00</td><td>{{ $l['tp'] ? 'Allowed' : 'Not allowed' }}</td></tr>
        @endforeach
        </tbody>
      </table>
      </div>
      @if($lines->isEmpty())<div class="small text-danger mt-1">No cutting program lines for PO {{ $job->customer_po_number }}.</div>@endif
    </div>
  </section>

  {{-- Generator --}}
  <section class="card mb-3">
    <header class="card-header"><h2 class="card-title">Add {{ $bolting ? 'cartons' : 'rolls' }}</h2></header>
    <div class="card-body">
      <div class="row g-2 align-items-end">
        <div class="col-md-4"><label class="small">SKU</label><select id="gLine" class="form-control form-control-sm">
          @foreach($lines as $l)<option value="{{ $l['id'] }}">{{ $l['sku'] }} · {{ $l['article'] }} {{ $l['putup'] }}{{ $l['consignee'] ? ' · ' . $l['consignee'] : '' }}</option>@endforeach</select></div>
        @if($bolting)
          <div class="col-4 col-md-1"><label class="small">Yd / bolt</label><input type="number" step="any" min="0" id="gPer" class="form-control form-control-sm"></div>
          <div class="col-4 col-md-1"><label class="small">Bolts / ctn</label><input type="number" step="any" min="0" id="gBolts" class="form-control form-control-sm" value="3"></div>
          <div class="col-4 col-md-1"><label class="small">Cartons</label><input type="number" min="1" id="gCount" class="form-control form-control-sm" value="1"></div>
          <div class="col-4 col-md-1"><label class="small d-block">T/P</label><input type="checkbox" id="gTp"></div>
        @else
          <div class="col-4 col-md-1"><label class="small">Yd / roll</label><input type="number" step="any" min="0" id="gPer" class="form-control form-control-sm"></div>
          <div class="col-4 col-md-1"><label class="small">Rolls</label><input type="number" min="1" id="gCount" class="form-control form-control-sm" value="1"></div>
        @endif
        <div class="col-4 col-md-1"><label class="small">Pallet #</label><input type="number" min="0" id="gPallet" class="form-control form-control-sm"></div>
        <div class="col-4 col-md-1"><label class="small">First #</label><input type="number" min="1" id="gStart" class="form-control form-control-sm"></div>
        <div class="col-md-2"><button type="button" class="btn btn-sm btn-outline-primary w-100" id="gAdd">Add {{ $bolting ? 'cartons' : 'rolls' }}</button></div>
      </div>
      <div class="small text-muted mt-1">Numbers continue from the last {{ $bolting ? 'carton' : 'roll' }}. Edit any row below — e.g. the last carton with fewer bolts, or T/P cartons.</div>
    </div>
  </section>

  {{-- Rows --}}
  <section class="card mb-3">
    <header class="card-header d-flex justify-content-between align-items-center"><h2 class="card-title mb-0">{{ $bolting ? 'Cartons' : 'Rolls' }}</h2>
      <div class="small fw-bold" id="rowTotals"></div></header>
    <div class="card-body">
      <div class="table-responsive" style="max-height:520px">
      <table class="table table-sm table-bordered small mb-0" id="rowsTable">
        <thead class="text-nowrap"><tr><th style="width:80px">{{ $bolting ? 'CTN #' : 'Roll #' }}</th><th>SKU</th>
          @if($bolting)<th style="width:100px">Yd / bolt</th><th style="width:90px">Bolts</th><th class="text-end" style="width:100px">Packed yd</th><th style="width:50px">T/P</th>
          @else<th style="width:110px">Yards</th>@endif
          <th style="width:90px">Pallet #</th><th style="width:40px"></th></tr></thead>
        <tbody></tbody>
      </table>
      </div>
      <button type="button" class="btn btn-sm btn-link px-0 mt-1" id="addBlank">+ add one {{ $bolting ? 'carton' : 'roll' }}</button>
    </div>
  </section>

  {{-- Packaging consumption --}}
  <section class="card mb-3">
    <header class="card-header"><h2 class="card-title">Packaging used <small class="text-muted">(deducted from packaging stock when the list is finalized)</small></h2></header>
    <div class="card-body">
      <table class="table table-sm table-bordered small mb-1" id="consTable">
        <thead><tr><th>Packaging item</th><th style="width:140px">Quantity</th><th style="width:100px">UOM</th><th style="width:40px"></th></tr></thead>
        <tbody></tbody>
      </table>
      <button type="button" class="btn btn-sm btn-link px-0" id="addCons">+ add item</button>
      @if($packaging->isEmpty())<div class="small text-muted">No packaging items found (Products in the Packaging category).</div>@endif
    </div>
  </section>

  <section class="card mb-4">
    <div class="card-body">
      <label class="small">Remarks</label><textarea name="remarks" class="form-control form-control-sm" rows="2">{{ old('remarks', $pl->remarks ?? '') }}</textarea>
    </div>
    <footer class="card-footer d-flex justify-content-between">
      <a href="{{ $pl ? route('job_production.packing.show', [$p->id, $pl->id]) : route('job_production.show', $p->id) . '#packing' }}" class="btn btn-default">Cancel</a>
      <button class="btn btn-primary">Save Draft</button>
    </footer>
  </section>
  </form>
</div></div>
@endsection

@push('scripts')
<script>
(function () {
  const BOLTING = @json($bolting), LINES = @json($lines), EXISTING = @json(array_values($existing)), CONS = @json(array_values($cons));
  const PACKAGING = @json($packaging->map(fn($x) => ['id' => $x->id, 'name' => $x->name . ($x->sku ? ' (' . $x->sku . ')' : ''), 'uom' => $x->measurementUnit->name ?? '']));
  let nextNo = @json($nextNo), idx = 0, cIdx = 0;
  const n = v => parseFloat(v) || 0, byId = id => LINES.find(l => +l.id === +id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const tbody = document.querySelector('#rowsTable tbody');
  const lineOpts = sel => LINES.map(l => `<option value="${l.id}" ${+sel === +l.id ? 'selected' : ''}>${esc(l.sku)} · ${esc(l.article)} ${esc(l.putup)}${l.consignee ? ' · ' + esc(l.consignee) : ''}</option>`).join('');

  function addRow(r = {}) {
    const i = idx++, no = r.package_no ?? nextNo;
    nextNo = Math.max(nextNo, +no + 1);
    const tr = document.createElement('tr');
    tr.innerHTML = `<td><input type="number" min="1" name="rows[${i}][package_no]" class="form-control form-control-sm r-no" value="${esc(no)}"></td>
      <td><select name="rows[${i}][cutting_program_line_id]" class="form-control form-control-sm r-line">${lineOpts(r.cutting_program_line_id)}</select></td>` +
      (BOLTING
        ? `<td><input type="number" step="any" min="0" name="rows[${i}][yards_per_bolt]" class="form-control form-control-sm r-per" value="${esc(r.yards_per_bolt ?? '')}"></td>
           <td><input type="number" step="any" min="0" name="rows[${i}][bolts]" class="form-control form-control-sm r-bolts" value="${esc(r.bolts ?? '')}"></td>
           <td class="text-end r-yd"></td>
           <td class="text-center"><input type="hidden" name="rows[${i}][is_tp]" value="0"><input type="checkbox" name="rows[${i}][is_tp]" value="1" class="r-tp" ${+r.is_tp ? 'checked' : ''}></td>`
        : `<td><input type="number" step="any" min="0" name="rows[${i}][yards]" class="form-control form-control-sm r-yards" value="${esc(r.yards ?? '')}"></td>`) +
      `<td><input type="number" min="0" name="rows[${i}][pallet_no]" class="form-control form-control-sm" value="${esc(r.pallet_no ?? '')}"></td>
       <td><button type="button" class="btn btn-link btn-sm text-danger p-0 r-del" title="Remove">&times;</button></td>`;
    tbody.appendChild(tr);
  }

  function refresh() {
    const per = {}; let pk = 0, bolts = 0, yd = 0;
    tbody.querySelectorAll('tr').forEach(tr => {
      const line = byId(tr.querySelector('.r-line').value);
      let y;
      if (BOLTING) {
        y = n(tr.querySelector('.r-per').value) * n(tr.querySelector('.r-bolts').value);
        tr.querySelector('.r-yd').textContent = y ? y.toFixed(2) : '';
        bolts += n(tr.querySelector('.r-bolts').value);
        const tp = tr.querySelector('.r-tp');
        tp.disabled = !!line && !line.tp; if (tp.disabled) tp.checked = false;
      } else y = n(tr.querySelector('.r-yards').value);
      pk++; yd += y;
      if (line) per[line.id] = (per[line.id] || 0) + y;
    });
    document.querySelectorAll('#readyTable tr[data-line]').forEach(tr => {
      const l = byId(tr.dataset.line), v = per[l.id] || 0, cell = tr.querySelector('.on-list');
      cell.textContent = v.toFixed(2);
      cell.className = 'text-end fw-bold on-list ' + (v > l.to_pack + 0.001 ? 'text-danger' : (v > 0 ? 'text-success' : ''));
      cell.title = v > l.to_pack + 0.001 ? `More than the ${l.to_pack.toFixed(2)} yd cut and not yet packed` : '';
    });
    document.getElementById('rowTotals').textContent = `${pk} ${BOLTING ? 'cartons' : 'rolls'}` + (BOLTING ? ` · ${bolts} bolts` : '') + ` · ${yd.toFixed(2)} yd`;
  }

  function addCons(c = {}) {
    const i = cIdx++, tr = document.createElement('tr');
    tr.innerHTML = `<td><select name="consumptions[${i}][product_id]" class="form-control form-control-sm c-prod"><option value="">Select</option>${PACKAGING.map(x => `<option value="${x.id}" data-uom="${esc(x.uom)}" ${+c.product_id === +x.id ? 'selected' : ''}>${esc(x.name)}</option>`).join('')}</select></td>
      <td><input type="number" step="any" min="0" name="consumptions[${i}][quantity]" class="form-control form-control-sm" value="${esc(c.quantity ?? '')}"></td>
      <td class="c-uom"></td><td><button type="button" class="btn btn-link btn-sm text-danger p-0 c-del">&times;</button></td>`;
    document.querySelector('#consTable tbody').appendChild(tr);
    const s = tr.querySelector('.c-prod'), u = () => tr.querySelector('.c-uom').textContent = s.selectedOptions[0]?.dataset.uom || '';
    s.addEventListener('change', u); u();
  }

  // Generator
  const gLine = document.getElementById('gLine'), gPer = document.getElementById('gPer');
  const setPer = () => { const l = byId(gLine.value); if (l && l.ypu) gPer.value = l.ypu; const tp = document.getElementById('gTp'); if (tp) { tp.disabled = l && !l.tp; if (tp.disabled) tp.checked = false; } };
  gLine && gLine.addEventListener('change', setPer);
  document.getElementById('gAdd').addEventListener('click', () => {
    const count = Math.max(1, parseInt(document.getElementById('gCount').value) || 1), start = parseInt(document.getElementById('gStart').value) || nextNo;
    const pallet = document.getElementById('gPallet').value;
    for (let k = 0; k < count; k++) {
      addRow(BOLTING
        ? { package_no: start + k, cutting_program_line_id: gLine.value, yards_per_bolt: gPer.value, bolts: document.getElementById('gBolts').value, is_tp: document.getElementById('gTp').checked ? 1 : 0, pallet_no: pallet }
        : { package_no: start + k, cutting_program_line_id: gLine.value, yards: gPer.value, pallet_no: pallet });
    }
    document.getElementById('gStart').value = '';
    refresh();
  });
  document.getElementById('addBlank').addEventListener('click', () => { addRow({ cutting_program_line_id: gLine?.value }); refresh(); });
  document.getElementById('addCons').addEventListener('click', () => addCons());
  tbody.addEventListener('input', refresh); tbody.addEventListener('change', refresh);
  tbody.addEventListener('click', e => { if (e.target.classList.contains('r-del')) { e.target.closest('tr').remove(); refresh(); } });
  document.querySelector('#consTable').addEventListener('click', e => { if (e.target.classList.contains('c-del')) e.target.closest('tr').remove(); });

  EXISTING.forEach(r => addRow(r));
  (CONS.length ? CONS : [{}]).forEach(c => addCons(c));
  setPer(); refresh();
})();
</script>
@endpush
