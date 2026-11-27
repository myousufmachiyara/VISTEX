@extends('layouts.app')
@section('title', $issuance ? 'Edit ' . $issuance->issue_no : 'New Issuance')
@section('content')
@php $editing = (bool) $issuance; @endphp
<div class="row"><div class="col">
  <section class="card">
    <header class="card-header"><h2 class="card-title">{{ $editing ? 'Edit ' . $issuance->issue_no : 'New Issuance' }}</h2></header>
    <div class="card-body">
      @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
      @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
      @endif

      {{-- Step 1: what is being issued --}}
      @unless($editing)
      <label class="d-block mb-2"><strong>What are you issuing?</strong></label>
      <div class="row mb-3">
        @foreach($types as $key => $t)
        <div class="col-md-3 mb-2">
          @if($t['active'])
            <a href="{{ route('issuances.create', ['type' => $key]) }}" class="card h-100 text-decoration-none {{ $type === $key ? 'border-primary border-2' : '' }}">
              <div class="card-body py-2">
                <strong class="{{ $type === $key ? 'text-primary' : 'text-dark' }}">{{ $t['label'] }}</strong>
                <div class="small text-muted">against {{ $t['against'] }}</div>
              </div>
            </a>
          @else
            <div class="card h-100 bg-light" title="{{ $t['help'] }}">
              <div class="card-body py-2">
                <strong class="text-muted">{{ $t['label'] }}</strong> <span class="badge bg-secondary">{{ !empty($t['retired']) ? 'Replaced' : 'Locked' }}</span>
                <div class="small text-muted">Pending client discussion</div>
              </div>
            </div>
          @endif
        </div>
        @endforeach
      </div>
      @endunless

      @if($type)
      <form action="{{ $editing ? route('issuances.update', $issuance->id) : route('issuances.store') }}" method="POST" enctype="multipart/form-data" onkeydown="return event.key != 'Enter';" id="issForm">
        @csrf
        @if($editing) @method('PUT') @endif
        <input type="hidden" name="issue_type" value="{{ $type }}">
        <div class="alert alert-light border small">{{ $types[$type]['help'] }}</div>

        @if($type === 'fabric_cutting')
        @php $selJob = old('job_id', $issuance->job_id ?? null); $selCust = old('customer_id', optional($jobs->firstWhere('id', $selJob))->customer_id); @endphp
        <div class="row">
          <div class="col-md-3 mb-3"><label>Customer <span class="text-danger">*</span></label>
            <select name="customer_id" id="cust_select" class="form-control" {{ $editing ? 'disabled' : '' }} required>
              <option value="">Select</option>
              @foreach($customers as $c)<option value="{{ $c->id }}" @selected($selCust == $c->id)>{{ $c->name }}</option>@endforeach
            </select>
            @if($editing)<input type="hidden" name="customer_id" value="{{ $selCust }}">@endif
            @if($customers->isEmpty())<small class="text-muted">No approved customer jobs are open.</small>@endif
          </div>
          <div class="col-md-3 mb-3"><label>Customer Job # <span class="text-danger">*</span> <small class="text-muted">(open jobs only)</small></label>
            <select name="job_id" id="job_select" class="form-control" {{ $editing ? 'disabled' : '' }} required>
              <option value="">Select the customer first</option>
              @foreach($jobs as $j)<option value="{{ $j->id }}" data-customer="{{ $j->customer_id }}" @selected($selJob == $j->id)>{{ $j->job_no }}{{ $j->customer_po_number ? ' — PO ' . $j->customer_po_number : '' }}</option>@endforeach
            </select>
            @if($editing)<input type="hidden" name="job_id" value="{{ $selJob }}">@endif
          </div>
          <div class="col-md-3 mb-3"><label>Issue From (Warehouse) <span class="text-danger">*</span></label>
            <select name="source_location_id" id="source_select" class="form-control" required>
              @foreach($warehouses as $w)<option value="{{ $w->id }}" @selected(old('source_location_id', $issuance->source_location_id ?? null) == $w->id)>{{ $w->name }}</option>@endforeach
            </select></div>
          <div class="col-md-2 mb-3"><label>Issue Date</label><input type="date" name="issue_date" class="form-control" value="{{ old('issue_date', $issuance?->issue_date?->format('Y-m-d') ?? date('Y-m-d')) }}" required></div>
        </div>
        @else
        <div class="row">
          <div class="col-md-5 mb-3">
            <label>{{ $types[$type]['against'] }} <span class="text-danger">*</span></label>
            <select name="purchase_order_id" id="po_select" class="form-control select2-js" {{ $editing ? 'disabled' : '' }} required>
              <option value="">Select</option>
              @foreach($orders as $o)
                <option value="{{ $o->id }}" @selected(old('purchase_order_id', $preselectPo) == $o->id)>{{ $o->order_no }} — {{ $o->vendor->name ?? '' }} ({{ $o->status_label }})</option>
              @endforeach
            </select>
            @if($editing)<input type="hidden" name="purchase_order_id" value="{{ $issuance->purchase_order_id }}">@endif
            @if($orders->isEmpty())<small class="text-muted">No approved {{ strtolower($types[$type]['against']) }}s are open.</small>@endif
          </div>
          <div class="col-md-3 mb-3">
            @if($type === 'greige_processing')
              <label>Issue From (Mill Location) <span class="text-danger">*</span></label>
              <select name="source_location_id" id="source_select" class="form-control" required data-selected="{{ old('source_location_id', $issuance->source_location_id ?? '') }}">
                <option value="">Select the PO first</option>
              </select>
            @else
              <label>Issue From (Warehouse) <span class="text-danger">*</span></label>
              <select name="source_location_id" id="source_select" class="form-control" required>
                @foreach($warehouses as $w)
                  <option value="{{ $w->id }}" @selected(old('source_location_id', $issuance->source_location_id ?? null) == $w->id)>{{ $w->name }}</option>
                @endforeach
              </select>
            @endif
          </div>
          <div class="col-md-2 mb-3"><label>Issue Date</label><input type="date" name="issue_date" class="form-control" value="{{ old('issue_date', $issuance?->issue_date?->format('Y-m-d') ?? date('Y-m-d')) }}" required></div>
        </div>
        @endif
        @if($type === 'greige_processing')<div class="alert alert-info py-2 small" id="millInfo" style="display:none"></div>@endif
        @if($type === 'fabric_cutting')<div class="alert alert-danger py-2 small" id="jobError" style="display:none"></div>@endif

        <div id="linesWrap" style="display:none">
          <table class="table table-bordered align-middle" id="linesTable">
            <thead id="linesHead"></thead>
            <tbody></tbody>
          </table>
          @if($type === 'greige_processing')
            <button type="button" class="btn btn-sm btn-outline-primary mb-3" id="addGreigeRow">Add Greige</button>
          @endif
          @if($type === 'fabric_cutting')
            <div class="small text-muted mb-3">Quantities are in <strong>yards</strong> (1 yd = 0.9144 m; stock is kept in meters).
              % = required ÷ issued × 100. Use <strong>+</strong> to issue a job line from more than one lot. ★ = fabric matching the job line's pattern.</div>
          @endif
        </div>

        @if($type === 'fabric_cutting')
        {{-- Internal handover to the cutting department in the same factory: no vehicle, driver or bags --}}
        <div class="row">
          <div class="col-md-4 mb-3"><label>Issued By <small class="text-muted">(warehouse)</small></label>
            <input type="text" name="prepared_by_name" class="form-control" maxlength="100" value="{{ old('prepared_by_name', $issuance->prepared_by_name ?? auth()->user()->name) }}"></div>
          <div class="col-md-4 mb-3"><label>Received By <small class="text-muted">(cutting department)</small></label>
            <input type="text" name="received_by_name" class="form-control" maxlength="100" value="{{ old('received_by_name', $issuance->received_by_name ?? '') }}"></div>
        </div>
        @else
        @include('challans._transport', ['challan' => $issuance ?? null])
        <div class="row">
          <div class="col-md-4 mb-3"><label>Total Bags <small class="text-muted">(sum of the lines)</small></label>
            <input type="text" class="form-control" id="bagsTotal" readonly value="0"></div>
          <div class="col-md-4 mb-3"><label>Prepared By</label>
            <input type="text" name="prepared_by_name" class="form-control" maxlength="100" value="{{ old('prepared_by_name', $issuance->prepared_by_name ?? auth()->user()->name) }}"></div>
          <div class="col-md-4 mb-3"><label>Received By <small class="text-muted">(mill representative)</small></label>
            <input type="text" name="received_by_name" class="form-control" maxlength="100" value="{{ old('received_by_name', $issuance->received_by_name ?? '') }}"></div>
        </div>
        @endif
        <div class="row">
          <div class="col-md-8 mb-3"><label>Remarks</label><textarea name="remarks" class="form-control" rows="1">{{ old('remarks', $issuance->remarks ?? '') }}</textarea></div>
          <div class="col-md-4 mb-3"><label>Attachments</label><input type="file" name="attachments[]" class="form-control" multiple></div>
        </div>

        <div class="text-end"><button type="submit" class="btn btn-success">{{ $editing ? 'Update Issuance' : 'Post Issuance' }}</button></div>
      </form>
      @endif
    </div>
  </section>
</div></div>

@if($type)
@php
  $existingItems = $editing
      ? $issuance->items->map(fn($i) => ['product_id' => $i->product_id, 'quantity' => (float) $i->quantity, 'quantity_yd' => $i->quantity_yd, 'bags' => $i->bags !== null ? (float) $i->bags : null, 'lot_no' => $i->lot_no, 'grade' => $i->grade, 'job_item_id' => $i->job_item_id, 'purchase_order_item_id' => $i->purchase_order_item_id])->values()
      : [];
@endphp
<script>
$(function () {
  $('.select2-js').select2({ width: '100%' });
  const TYPE = @json($type);
  const EXCLUDE = @json($issuance->id ?? null);
  const EXISTING = @json($existingItems);
  const OLD = @json(old('items', []));
  let greige = null, rowIdx = 0;

  function lotOptions(lots, selected) {
    let h = '<option value="">Any lot</option>';
    Object.entries(lots || {}).forEach(([lot, q]) => h += `<option value="${lot}" ${lot === selected ? 'selected' : ''}>${lot} (${(+q).toFixed(3)})</option>`);
    return h;
  }

  function load() {
    const po = $('#po_select').val(), src = $('#source_select').val() || $('#source_select').data('selected');
    if (!po) { $('#linesWrap').hide(); return; }
    const q = new URLSearchParams({ source_location_id: src || '' }); if (EXCLUDE) q.set('exclude', EXCLUDE);
    fetch(`{{ url('issuances/po-details') }}/${po}?` + q).then(r => r.json()).then(d => {
      const body = $('#linesTable tbody').empty();
      const prefill = OLD.length ? OLD : EXISTING;
      if (d.type === 'weaving') {
        $('#linesHead').html('<tr><th>Yarn</th><th class="text-end">Required</th><th class="text-end">Issued</th><th class="text-end">Remaining</th><th class="text-end">In Warehouse</th><th width="16%">Lot</th><th width="14%">Issue Qty</th><th width="10%">Bags</th></tr>');
        d.lines.forEach((l, i) => {
          const pre = prefill.find(p => +p.product_id === +l.product_id) || {};
          body.append(`<tr>
            <td>${l.product_name} <small class="text-muted">(${l.role})</small><input type="hidden" name="items[${i}][product_id]" value="${l.product_id}"></td>
            <td class="text-end">${l.required.toFixed(3)}</td><td class="text-end">${l.issued.toFixed(3)}</td>
            <td class="text-end"><strong>${l.remaining.toFixed(3)}</strong></td>
            <td class="text-end ${l.available < l.remaining ? 'text-danger' : ''}">${l.available.toFixed(3)}</td>
            <td><select name="items[${i}][lot_no]" class="form-control">${lotOptions(l.lots, pre.lot_no)}</select></td>
            <td><input type="number" name="items[${i}][quantity]" class="form-control" step="any" min="0" max="${Math.max(l.remaining, 0)}" value="${pre.quantity ?? ''}" placeholder="max ${Math.max(l.remaining,0).toFixed(3)}"></td>
            <td><input type="number" name="items[${i}][bags]" class="form-control bags" step="any" min="0" value="${pre.bags ?? ''}"></td>
          </tr>`);
        });
        if (!d.lines.length) body.append('<tr><td colspan="8" class="text-muted">This PO has no warp/weft yarn set.</td></tr>');
      } else {
        greige = d;
        const srcSel = $('#source_select');
        srcSel.html(d.sources.length ? d.sources.map(l => `<option value="${l.id}" ${+l.id === +d.source_id ? 'selected' : ''}>${l.name}</option>`).join('') : '<option value="">No location set up for this mill</option>');
        srcSel.data('selected', d.source_id);
        const here = d.sources.find(l => +l.id === +d.source_id);
        const left = Math.max(0, d.po_total - d.issued);
        $('#millInfo').show().html(`<strong>${d.vendor}</strong> — PO lines ${d.po_total.toLocaleString()} m · greige issued so far ${d.issued.toLocaleString()} m · about ${left.toLocaleString()} m still to issue.`
          + (here && !here.can_issue ? '<br><span class="text-danger">Only this location\'s in-charge (or a superadmin) can issue here.</span>' : '')
          + (!d.stock.length ? '<br><span class="text-danger">No greige at this mill location yet — send it by Stock Movement first.</span>' : ''));
        $('#linesHead').html('<tr><th>Greige</th><th class="text-end">At Mill</th><th width="20%">Mill Lot #</th><th width="22%">For PO Line</th><th width="13%">Qty</th><th width="10%">Bags</th><th></th></tr>');
        rowIdx = 0;
        (prefill.length ? prefill : [{}]).forEach(p => addGreigeRow(p));
      }
      $('#linesWrap').show();
      bagsTotal();
    });
  }

  function addGreigeRow(pre = {}) {
    if (!greige) return;
    const i = rowIdx++;
    const prodOpts = '<option value="">Select greige</option>' + greige.stock.map(s => `<option value="${s.product_id}" ${+s.product_id === +pre.product_id ? 'selected' : ''}>${s.product_name}</option>`).join('');
    const poOpts = '<option value="">—</option>' + greige.po_items.map(p => `<option value="${p.id}" ${+p.id === +pre.purchase_order_item_id ? 'selected' : ''}>${p.label} (${p.quantity})</option>`).join('');
    const row = $(`<tr>
      <td><select name="items[${i}][product_id]" class="form-control g-prod">${prodOpts}</select></td>
      <td class="text-end g-avail">—</td>
      <td><select name="items[${i}][lot_no]" class="form-control g-lot"><option value="">Any lot</option></select></td>
      <td><select name="items[${i}][purchase_order_item_id]" class="form-control">${poOpts}</select></td>
      <td><input type="number" name="items[${i}][quantity]" class="form-control" step="any" min="0" value="${pre.quantity ?? ''}"></td>
      <td><input type="number" name="items[${i}][bags]" class="form-control bags" step="any" min="0" value="${pre.bags ?? ''}"></td>
      <td><button type="button" class="btn btn-sm btn-outline-danger g-remove">&times;</button></td>
    </tr>`);
    $('#linesTable tbody').append(row);
    row.find('.g-prod').on('change', function () {
      const s = greige.stock.find(x => +x.product_id === +this.value);
      row.find('.g-avail').text(s ? s.available.toFixed(3) : '—');
      row.find('.g-lot').html(lotOptions(s ? s.lots : {}, pre.lot_no));
    }).trigger('change');
  }

  function bagsTotal() {
    let t = 0; $('#linesTable .bags').each(function () { t += parseFloat(this.value) || 0; });
    $('#bagsTotal').val(Math.round(t * 100) / 100);
  }
  $(document).on('input', '#linesTable .bags', bagsTotal);
  $(document).on('click', '.g-remove', () => setTimeout(bagsTotal));

  // ── Processed fabric for cutting (against a customer job, in yards) ──
  let cut = null;
  const r3 = v => Math.round(v * 1000) / 1000, num = v => parseFloat(v) || 0;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const stockKey = s => `${s.product_id}|${s.lot_no ?? ''}|${s.grade ?? ''}`;

  function filterJobs() {
    const c = $('#cust_select').val();
    $('#job_select option[data-customer]').each(function () { const ok = !c || this.dataset.customer === c; $(this).toggle(ok).prop('disabled', !ok); });
    const cur = $('#job_select option:selected');
    if (cur.data('customer') && String(cur.data('customer')) !== c) $('#job_select').val('');
    $('#job_select option:first').text(c ? 'Select job' : 'Select the customer first');
  }

  function fabricOptions(line, pre) {
    const pat = String(line.pattern_code || '').toLowerCase();
    const isMatch = s => !!pat && String(s.pattern || '').toLowerCase() === pat;
    const list = cut.stock.filter(s => !s.qc_pending).sort((a, b) => isMatch(b) - isMatch(a));
    const sel = pre && pre.product_id ? `${pre.product_id}|${pre.lot_no ?? ''}|${pre.grade ?? ''}` : '';
    return '<option value="">Select fabric</option>' + list.map(s =>
      `<option value="${esc(stockKey(s))}" ${stockKey(s) === sel ? 'selected' : ''}>${isMatch(s) ? '★ ' : ''}${esc(s.product)} · lot ${esc(s.lot_no ?? '—')} · ${esc(s.grade ?? '—')} — ${s.qty_yd.toFixed(2)} yd${s.held_m > 0 ? ' (+' + (s.held_m / 0.9144).toFixed(2) + ' yd in QC)' : ''}</option>`).join('');
  }

  function addCutRow(line, pre = {}, after = null) {
    const i = rowIdx++;
    const tr = $(`<tr data-line="${line.id}">
      <td>${esc(line.collection ?? '—')}</td><td>${esc(line.design ?? '—')}</td><td>${esc(line.color ?? '—')}</td>
      <td class="text-end">${line.required_yd.toFixed(2)}</td><td class="text-end">${line.issued_yd.toFixed(2)}</td>
      <td><select class="form-control form-control-sm c-fab">${fabricOptions(line, pre)}</select>
        <input type="hidden" name="items[${i}][job_item_id]" value="${line.id}">
        <input type="hidden" name="items[${i}][product_id]" class="c-pid"><input type="hidden" name="items[${i}][lot_no]" class="c-lot"><input type="hidden" name="items[${i}][grade]" class="c-grade"></td>
      <td><input type="number" name="items[${i}][quantity_yd]" class="form-control form-control-sm text-end c-yd" step="any" min="0" value="${pre.quantity_yd ?? ''}"><div class="small text-muted text-end c-m"></div></td>
      <td class="text-end c-pct"></td>
      <td class="text-nowrap"><button type="button" class="btn btn-sm btn-outline-secondary c-split" title="Issue this job line from another lot too">+</button>
        ${after ? '<button type="button" class="btn btn-sm btn-outline-danger c-del">&times;</button>' : ''}</td>
    </tr>`);
    tr[0].line = line;
    after ? $(after).after(tr) : $('#linesTable tbody').append(tr);
    syncFabric(tr);
  }

  function syncFabric(tr) {
    const key = tr.find('.c-fab').val() || '';
    const s = cut.stock.find(x => stockKey(x) === key);
    tr.find('.c-pid').val(s ? s.product_id : ''); tr.find('.c-lot').val(s ? (s.lot_no ?? '') : ''); tr.find('.c-grade').val(s ? (s.grade ?? '') : '');
    refreshCut();
  }

  // Per job line: % = required ÷ (issued before + issuing now) × 100. Per stock bucket: flag over-issue.
  function refreshCut() {
    const byLine = {}, byStock = {};
    $('#linesTable tbody tr[data-line]').each(function () {
      const yd = num($(this).find('.c-yd').val()), key = $(this).find('.c-fab').val();
      byLine[this.dataset.line] = (byLine[this.dataset.line] || 0) + yd;
      if (key) byStock[key] = (byStock[key] || 0) + yd;
      $(this).find('.c-m').text(yd ? (yd * 0.9144).toFixed(2) + ' m' : '');
    });
    $('#linesTable tbody tr[data-line]').each(function () {
      const line = this.line, total = line.issued_yd + (byLine[line.id] || 0);
      const pct = total > 0 ? (line.required_yd / total * 100) : null;
      $(this).find('.c-pct').html(pct === null ? '—' : `<strong class="${pct > 100.05 ? 'text-warning' : 'text-success'}">${pct.toFixed(1)}%</strong>`)
        .attr('title', `Required ${line.required_yd.toFixed(2)} yd ÷ issued ${total.toFixed(2)} yd × 100`);
      const key = $(this).find('.c-fab').val(), s = cut.stock.find(x => stockKey(x) === key);
      $(this).find('.c-yd').toggleClass('is-invalid', !!s && (byStock[key] || 0) > s.qty_yd + 0.001)
        .attr('title', s ? `In stock ${s.qty_yd.toFixed(2)} yd` : '');
    });
  }

  function loadJob() {
    const job = $('#job_select').val();
    if (!job) { $('#linesWrap').hide(); return; }
    const q = new URLSearchParams({ source_location_id: $('#source_select').val() || '' }); if (EXCLUDE) q.set('exclude', EXCLUDE);
    $('#jobError').hide();
    fetch(`{{ url('issuances/job-details') }}/${job}?` + q, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    .then(async r => {
      if (r.ok) return r.json();
      let msg = ''; try { msg = (await r.json()).message || ''; } catch (_) {}
      throw new Error('HTTP ' + r.status + (msg ? ': ' + msg : ''));
    })
    .then(d => {
      cut = d; rowIdx = 0;
      const prefill = OLD.length ? OLD : EXISTING;
      $('#linesHead').html('<tr><th>Collection</th><th>Design</th><th>Color</th><th class="text-end">Required (yd)</th><th class="text-end">Issued before (yd)</th><th width="30%">Processed Fabric · Lot · Grade</th><th width="11%">Issuing (yd)</th><th class="text-end">%</th><th></th></tr>');
      $('#linesTable tbody').empty();
      d.lines.forEach(line => {
        const mine = prefill.filter(p => +p.job_item_id === +line.id);
        if (!mine.length) addCutRow(line);
        mine.forEach((p, k) => addCutRow(line, p, k ? $('#linesTable tbody tr[data-line="' + line.id + '"]').last() : null));
      });
      if (!d.lines.length) $('#linesTable tbody').append('<tr><td colspan="9" class="text-muted">This job has no lines.</td></tr>');
      if (!d.stock.filter(s => !s.qc_pending).length) $('#linesTable tbody').append(`<tr><td colspan="9" class="text-danger">${esc(d.hint || 'No QC-passed processed fabric in this warehouse.')}</td></tr>`);
      $('#linesWrap').show(); refreshCut(); bagsTotal();
    })
    .catch(e => {
      $('#linesWrap').hide();
      $('#jobError').show().text('Could not load the job lines (' + e.message + '). '
        + (e.message.startsWith('HTTP 404') ? 'Clear the route cache on the server (php artisan optimize:clear) and reload this page.' : 'Send this message to support if it keeps happening.'));
    });
  }

  if (TYPE === 'fabric_cutting') {
    // Nothing to post until the job lines are loaded and at least one has yards
    $('#issForm').on('submit', function (e) {
      if (!$('#linesTable tbody tr[data-line]').length) {
        e.preventDefault(); $('#jobError').show().text('Select the customer job and wait for its lines to load before posting.'); return;
      }
      const filled = $('#linesTable tbody tr[data-line]').filter(function () { return num($(this).find('.c-yd').val()) > 0; });
      if (!filled.length) { e.preventDefault(); $('#jobError').show().text('Enter the yards issued for at least one job line.'); return; }
      const noFabric = filled.filter(function () { return !$(this).find('.c-fab').val(); });
      if (noFabric.length) { e.preventDefault(); $('#jobError').show().text('Select the processed fabric (lot / grade) for every line you are issuing.'); }
    });
    $('#cust_select').on('change', () => { filterJobs(); loadJob(); });
    $('#job_select, #source_select').on('change', loadJob);
    $(document).on('change', '#linesTable .c-fab', function () { syncFabric($(this).closest('tr')); });
    $(document).on('input', '#linesTable .c-yd', refreshCut);
    $(document).on('input change', '#linesTable .c-yd, #linesTable .c-fab', () => $('#jobError').hide());
    $(document).on('click', '#linesTable .c-split', function () { const tr = $(this).closest('tr'); addCutRow(tr[0].line, {}, tr); });
    $(document).on('click', '#linesTable .c-del', function () { $(this).closest('tr').remove(); refreshCut(); bagsTotal(); });
    filterJobs();
    if ($('#job_select').val()) loadJob();
    return;
  }

  $('#po_select, #source_select').on('change', load);
  $(document).on('click', '#addGreigeRow', () => addGreigeRow());
  $(document).on('click', '.g-remove', function () { $(this).closest('tr').remove(); });
  if ($('#po_select').val()) load();
});
</script>
@endif
@endsection