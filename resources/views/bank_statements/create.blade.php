@extends('layouts.app')
@section('title', 'Import Bank Statement')
@section('content')
<style>
  #bsGrid td, #bsGrid th { font-size:12.5px; vertical-align:middle; padding:3px 5px; }
  #bsGrid .form-control, #bsGrid .form-select { height:30px; padding:2px 6px; font-size:12.5px; }
  #bsGrid tr.dup td { background:#fff3cd; }
  #bsGrid tr.skip td { opacity:.5; }
  #bsGrid .desc { min-width:220px; white-space:normal; }
  .bs-step { border:1px solid #e3e6ea; border-radius:8px; padding:12px 14px; margin-bottom:14px; background:#fff; }
  .bs-step h6 { font-weight:600; }
</style>
<div class="row"><div class="col">
  <section class="card">
    <header class="card-header d-flex justify-content-between align-items-center">
      <h2 class="card-title">Import Bank Statement</h2>
      <a href="{{ route('bank_statements.index') }}" class="btn btn-sm btn-outline-secondary">Past imports</a>
    </header>
    <div class="card-body">
      <div class="bs-step">
        <h6>1. Bank account and file</h6>
        <div class="row g-2 align-items-end">
          <div class="col-md-4"><label class="small">Bank / cash account *</label>
            <select id="bsBank" class="form-control select2-js">
              <option value="">Select…</option>
              @foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->account_code }} — {{ $b->name }}</option>@endforeach
            </select></div>
          <div class="col-md-4"><label class="small">Statement file (Excel .xlsx / .xls, CSV or PDF)</label>
            <input type="file" id="bsFile" class="form-control" accept=".csv,.xlsx,.xls,.pdf,text/csv,application/pdf"></div>
          <div class="col-md-2"><label class="small">Dates are written as</label>
            <select id="bsDmy" class="form-control"><option value="dmy">Day / Month / Year</option><option value="mdy">Month / Day / Year</option></select></div>
          <div class="col-md-2"><button type="button" class="btn btn-primary w-100" id="bsRead"><i class="fa fa-file-import"></i> Read file</button></div>
        </div>
        <div id="bsMsg" class="small mt-2"></div>
      </div>

      <div class="bs-step" id="bsMapBox" style="display:none">
        <h6>2. Which column is which <small class="text-muted fw-normal">— found automatically; change if needed</small></h6>
        <div class="row g-2" id="bsMap"></div>
      </div>

      <div class="bs-step" id="bsGridBox" style="display:none">
        <h6 class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <span>3. Check each line and choose the other account</span>
          <span class="small fw-normal" id="bsTotals"></span>
        </h6>
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2 small">
          <span>Set for ticked lines with no account:</span>
          <select id="bsBulkAcc" class="form-control form-control-sm" style="width:300px"><option value="">— account —</option>
            @foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->account_code }} — {{ $a->name }}</option>@endforeach</select>
          <select id="bsBulkDir" class="form-control form-control-sm" style="width:150px"><option value="">money in &amp; out</option><option value="in">money in only</option><option value="out">money out only</option></select>
          <button type="button" class="btn btn-sm btn-outline-primary" id="bsBulkGo">Apply</button>
          <span class="text-muted ms-2">Yellow = already imported (skipped). Accounts used before for the same description are filled in.</span>
        </div>
        <div class="table-responsive" style="max-height:65vh">
          <table class="table table-bordered table-sm" id="bsGrid">
            <thead class="table-light" style="position:sticky;top:0;z-index:2"><tr>
              <th><input type="checkbox" id="bsAll" checked></th><th>Date</th><th>Description</th><th>Ref / cheque</th>
              <th class="text-end">Money in</th><th class="text-end">Money out</th><th class="text-end">Balance</th>
              <th style="min-width:230px">Other account *</th><th style="min-width:190px">Party (optional)</th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
        <div class="d-flex justify-content-between align-items-center mt-2">
          <small class="text-muted">Money in → receipt voucher (Dr bank, Cr other account). Money out → payment voucher (Dr other account, Cr bank).</small>
          <button type="button" class="btn btn-success" id="bsPost"><i class="fa fa-check"></i> Post ticked lines</button>
        </div>
      </div>
    </div>
  </section>
</div></div>

<template id="bsAccOpts"><option value="">— choose —</option>@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->account_code }} — {{ $a->name }}</option>@endforeach</template>
<template id="bsPartyOpts"><option value="">— none —</option>@foreach($parties as $p)<option value="{{ $p['id'] }}">{{ $p['name'] }}</option>@endforeach</template>

<script>
$(function () {
  const CDN = 'https://cdnjs.cloudflare.com/ajax/libs/';
  const load = (src, test) => test() ? Promise.resolve() : new Promise((ok, fail) => {
    const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = () => fail(new Error('Could not load the file reader — check the internet connection.')); document.head.appendChild(s);
  });
  const esc = s => $('<i>').text(s ?? '').html();
  const msg = (html, cls = 'text-muted') => $('#bsMsg').html(`<span class="${cls}">${html}</span>`);
  let table = [], header = -1, cols = {}, rows = [], fileName = '';

  // ── reading the file into a table of text cells ──
  async function readSheet(file) {
    await load(CDN + 'xlsx/0.18.5/xlsx.full.min.js', () => window.XLSX);
    // CSV / text: keep the cells as written (otherwise 10/12/2026 would be read the American way)
    const text = /\.(csv|txt)$/i.test(file.name);
    const wb = XLSX.read(await file.arrayBuffer(), { type: 'array', cellDates: !text, raw: text });
    const ws = wb.Sheets[wb.SheetNames[0]];
    return XLSX.utils.sheet_to_json(ws, { header: 1, raw: true, defval: '' }).map(r => r.map(c => c instanceof Date ? c : String(c ?? '').trim()));
  }
  async function readPdf(file) {
    await load(CDN + 'pdf.js/3.11.174/pdf.min.js', () => window.pdfjsLib);
    pdfjsLib.GlobalWorkerOptions.workerSrc = CDN + 'pdf.js/3.11.174/pdf.worker.min.js';
    const doc = await pdfjsLib.getDocument({ data: new Uint8Array(await file.arrayBuffer()) }).promise;
    const lines = [];
    for (let p = 1; p <= doc.numPages; p++) {
      const items = (await (await doc.getPage(p)).getTextContent()).items.filter(i => i.str.trim()).map(i => ({ s: i.str, x: i.transform[4], y: i.transform[5], w: i.width }));
      const byY = [];
      items.sort((a, b) => b.y - a.y || a.x - b.x).forEach(i => { let r = byY.find(r => Math.abs(r.y - i.y) < 3); if (!r) byY.push(r = { y: i.y, c: [] }); r.c.push(i); });
      byY.sort((a, b) => b.y - a.y).forEach(r => {
        const cells = [];
        r.c.sort((a, b) => a.x - b.x).forEach(i => { const l = cells[cells.length - 1]; if (l && i.x - l.end < 4) { l.text += (i.x - l.end > 1 ? ' ' : '') + i.s; l.end = i.x + i.w; } else cells.push({ text: i.s, x: i.x, end: i.x + i.w }); });
        lines.push(cells);
      });
    }
    // find the header line, then put every cell under the nearest header column
    const hi = lines.findIndex(c => headerScore(c.map(x => x.text)) >= 3);
    if (hi < 0) throw new Error('Could not find the column headings (Date, Description, Debit / Credit …) in the PDF.');
    const heads = lines[hi], mids = heads.map(h => (h.x + h.end) / 2);
    const out = [heads.map(h => h.text)];
    for (let k = hi + 1; k < lines.length; k++) {
      if (headerScore(lines[k].map(x => x.text)) >= 3) continue;      // repeated header on the next page
      const row = heads.map(() => '');
      lines[k].forEach(c => {
        const m = (c.x + c.end) / 2;
        let best = 0; mids.forEach((v, j) => { if (Math.abs(v - m) < Math.abs(mids[best] - m)) best = j; });
        row[best] = (row[best] ? row[best] + ' ' : '') + c.text;
      });
      out.push(row);
    }
    return out;
  }

  // ── column detection ──
  const KEYS = {
    date: /^(txn\.?\s*|transaction\s*|value\s*|posting\s*|tran\s*|book\s*)?date$|^date\b/i,
    description: /description|particular|narration|details|remarks|transaction$|memo/i,
    ref: /cheque|chq|ref|instrument|doc\s*no|voucher/i,
    out: /debit|withdraw|paid\s*out|payments?$|^dr\.?$|dr\s*amount/i,
    in: /credit|deposit|paid\s*in|receipts?$|^cr\.?$|cr\s*amount/i,
    amount: /^amount|transaction\s*amount/i,
    balance: /balance/i,
  };
  const LABELS = { date: 'Date', description: 'Description', ref: 'Ref / cheque no.', in: 'Money in (credit / deposit)', out: 'Money out (debit / withdrawal)', amount: 'Single amount column (+ in / − out)', balance: 'Balance' };
  function headerScore(cells) { const t = cells.map(c => String(c)); return Object.values(KEYS).filter(re => t.some(x => re.test(x.trim()))).length; }
  function detect() {
    header = -1;
    for (let i = 0; i < Math.min(table.length, 60); i++) if (headerScore(table[i]) >= 3) { header = i; break; }
    cols = {};
    if (header < 0) return;
    const h = table[header].map(x => String(x).trim());
    for (const k of ['balance', 'date', 'ref', 'out', 'in', 'amount', 'description']) {
      const j = h.findIndex((x, j) => KEYS[k].test(x) && !Object.values(cols).includes(j));
      if (j >= 0) cols[k] = j;
    }
    if (cols.in !== undefined || cols.out !== undefined) delete cols.amount;
  }
  function showMap() {
    const heads = header >= 0 ? table[header] : (table[0] || []).map((_, j) => 'Column ' + (j + 1));
    const opts = '<option value="">—</option>' + heads.map((h, j) => `<option value="${j}">${esc(String(h || 'Column ' + (j + 1)))}</option>`).join('');
    $('#bsMap').html(Object.entries(LABELS).map(([k, l]) => `<div class="col-6 col-md-3 col-xl"><label class="small">${l}</label><select class="form-control form-control-sm bs-col" data-k="${k}">${opts}</select></div>`).join(''));
    $('.bs-col').each(function () { const k = $(this).data('k'); if (cols[k] !== undefined) $(this).val(cols[k]); });
    $('#bsMapBox').show();
  }

  // ── values ──
  const MON = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12 };
  const pad = n => String(n).padStart(2, '0');
  function toDate(v) {
    if (v instanceof Date && !isNaN(v)) return `${v.getFullYear()}-${pad(v.getMonth() + 1)}-${pad(v.getDate())}`;
    const s = String(v ?? '').trim(); let m;
    if (/^\d{5}(\.\d+)?$/.test(s)) { const d = new Date(Math.round((parseFloat(s) - 25569) * 864e5)); return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`; }
    const y4 = y => (y.length === 2 ? '20' + y : y);
    if ((m = s.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/))) return `${m[1]}-${pad(m[2])}-${pad(m[3])}`;
    if ((m = s.match(/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})\b/))) {
      const [a, b] = $('#bsDmy').val() === 'mdy' ? [m[2], m[1]] : [m[1], m[2]];
      if (+b > 12 || +a > 31) return null;
      return `${y4(m[3])}-${pad(b)}-${pad(a)}`;
    }
    if ((m = s.match(/^(\d{1,2})[-\s\/.]?([A-Za-z]{3})[A-Za-z]*[-\s\/.,]*(\d{2,4})\b/)) && MON[m[2].toLowerCase()]) return `${y4(m[3])}-${pad(MON[m[2].toLowerCase()])}-${pad(m[1])}`;
    if ((m = s.match(/^([A-Za-z]{3})[A-Za-z]*[\s\-]+(\d{1,2}),?[\s\-]+(\d{2,4})\b/)) && MON[m[1].toLowerCase()]) return `${y4(m[3])}-${pad(MON[m[1].toLowerCase()])}-${pad(m[2])}`;
    return null;
  }
  function toNum(v) {
    if (typeof v === 'number') return v;
    let s = String(v ?? '').trim(); if (!s || s === '-') return 0;
    const neg = /^\(.*\)$/.test(s) || /^-/.test(s) || /\bdr\.?$/i.test(s);
    s = s.replace(/[^0-9.]/g, '');
    const n = parseFloat(s); return isNaN(n) ? 0 : (neg ? -n : n);
  }
  function buildRows() {
    $('.bs-col').each(function () { const v = $(this).val(); if (v === '') delete cols[$(this).data('k')]; else cols[$(this).data('k')] = +v; });
    rows = [];
    const start = header >= 0 ? header + 1 : 0;
    for (let i = start; i < table.length; i++) {
      const r = table[i], g = k => cols[k] !== undefined ? r[cols[k]] : '';
      const d = toDate(g('date'));
      let inn = 0, out = 0;
      if (cols.amount !== undefined) { const a = toNum(g('amount')); if (a > 0) inn = a; else out = -a; }
      else { inn = Math.abs(toNum(g('in'))); out = Math.abs(toNum(g('out'))); }
      const desc = String(g('description') ?? '').replace(/\s+/g, ' ').trim();
      if (!d) {                                   // a description running onto the next line
        const more = desc || r.filter(c => c !== '' && !(c instanceof Date)).join(' ').trim();
        if (rows.length && more && !inn && !out && !/total|closing\s*balance|page\s*\d/i.test(more)) rows[rows.length - 1].description += ' ' + more;
        continue;
      }
      if (!inn && !out) continue;                 // opening balance, totals …
      if (/opening\s*balance|brought\s*forward|b\/f/i.test(desc)) continue;
      const bal = g('balance'); rows.push({ date: d, description: desc, ref_no: String(g('ref') ?? '').trim(), money_in: +inn.toFixed(2), money_out: +out.toFixed(2),
        balance: bal === '' ? null : toNum(bal), account_id: '', party: '', skip: false, dup: null });
    }
  }

  function renderGrid() {
    const acc = $('#bsAccOpts').html(), par = $('#bsPartyOpts').html();
    $('#bsGrid tbody').html(rows.map((r, i) => `
      <tr data-i="${i}" class="${r.dup ? 'dup skip' : ''}">
        <td><input type="checkbox" class="bs-on" ${r.dup ? '' : 'checked'}></td>
        <td class="text-nowrap">${r.date}</td><td class="desc">${esc(r.description)}${r.dup ? `<br><small class="text-danger">already imported (${esc(r.dup)})</small>` : ''}</td>
        <td>${esc(r.ref_no)}</td>
        <td class="text-end text-success">${r.money_in ? r.money_in.toLocaleString('en-US', { minimumFractionDigits: 2 }) : ''}</td>
        <td class="text-end text-danger">${r.money_out ? r.money_out.toLocaleString('en-US', { minimumFractionDigits: 2 }) : ''}</td>
        <td class="text-end text-muted">${r.balance !== null ? r.balance.toLocaleString('en-US', { minimumFractionDigits: 2 }) : ''}</td>
        <td><select class="form-control bs-acc">${acc}</select></td>
        <td><select class="form-control bs-party">${par}</select></td>
      </tr>`).join(''));
    $('#bsGrid tbody tr').each(function () { const r = rows[$(this).data('i')]; $(this).find('.bs-acc').val(r.account_id || ''); $(this).find('.bs-party').val(r.party || ''); });
    $('#bsGridBox').show(); totals();
  }
  function totals() {
    let n = 0, tin = 0, tout = 0, miss = 0;
    $('#bsGrid tbody tr').each(function () { const r = rows[$(this).data('i')]; if (!$(this).find('.bs-on').prop('checked')) return; n++; tin += r.money_in; tout += r.money_out; if (!$(this).find('.bs-acc').val()) miss++; });
    const f = v => v.toLocaleString('en-US', { minimumFractionDigits: 2 });
    $('#bsTotals').html(`${n} of ${rows.length} lines ticked · in <strong class="text-success">${f(tin)}</strong> · out <strong class="text-danger">${f(tout)}</strong>` + (miss ? ` · <span class="text-danger">${miss} without account</span>` : ''));
  }

  async function prepare() {
    const bank = $('#bsBank').val();
    if (!bank || !rows.length) return renderGrid();
    try {
      const res = await fetch('{{ route('bank_statements.prepare') }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ bank_account_id: bank, rows: rows.map(r => ({ date: r.date, description: r.description, ref_no: r.ref_no, money_in: r.money_in, money_out: r.money_out })) }) });
      const d = await res.json();
      (d.rows ? Object.values(d.rows) : []).forEach((x, i) => { if (!rows[i]) return; rows[i].dup = x.duplicate; if (x.account_id) rows[i].account_id = String(x.account_id); if (x.party) rows[i].party = x.party; });
    } catch (e) { /* suggestions are optional */ }
    renderGrid();
  }

  $('#bsRead').on('click', async function () {
    const f = $('#bsFile')[0].files[0];
    if (!$('#bsBank').val()) return msg('Choose the bank account first.', 'text-danger');
    if (!f) return msg('Choose the statement file.', 'text-danger');
    fileName = f.name; msg('<i class="fa fa-spinner fa-spin"></i> Reading…');
    try {
      table = /\.pdf$/i.test(f.name) ? await readPdf(f) : await readSheet(f);
      detect(); showMap(); buildRows();
      if (!rows.length) return msg('No transaction lines were found. Check the column choices in step 2, then press "Read file" again.', 'text-danger');
      msg(`${rows.length} transaction line(s) read from ${esc(f.name)}.`, 'text-success');
      await prepare();
    } catch (e) { msg(esc(e.message), 'text-danger'); }
  });
  $(document).on('change', '.bs-col', async () => { buildRows(); msg(`${rows.length} transaction line(s).`, 'text-success'); await prepare(); });
  $('#bsDmy').on('change', async () => { if (table.length) { buildRows(); await prepare(); } });

  $('#bsGrid').on('focus mouseenter', '.bs-acc:not(.select2-hidden-accessible), .bs-party:not(.select2-hidden-accessible)', function () {
    $(this).select2({ width: '100%', dropdownParent: $('#bsGridBox') });
  });
  $('#bsGrid').on('change', '.bs-on', function () { $(this).closest('tr').toggleClass('skip', !this.checked); totals(); });
  $('#bsGrid').on('change', '.bs-acc', totals);
  $('#bsAll').on('change', function () { $('#bsGrid .bs-on').prop('checked', this.checked).trigger('change'); });
  $('#bsBulkGo').on('click', function () {
    const a = $('#bsBulkAcc').val(), dir = $('#bsBulkDir').val(); if (!a) return;
    $('#bsGrid tbody tr').each(function () {
      const r = rows[$(this).data('i')];
      if (!$(this).find('.bs-on').prop('checked') || $(this).find('.bs-acc').val()) return;
      if (dir === 'in' && !r.money_in) return; if (dir === 'out' && !r.money_out) return;
      $(this).find('.bs-acc').val(a).trigger('change');
    });
    totals();
  });

  $('#bsPost').on('click', async function () {
    const send = [];
    $('#bsGrid tbody tr').each(function () {
      const r = rows[$(this).data('i')];
      send.push({ date: r.date, description: r.description, ref_no: r.ref_no, money_in: r.money_in, money_out: r.money_out, balance: r.balance,
        account_id: $(this).find('.bs-acc').val(), party: $(this).find('.bs-party').val(), skip: !$(this).find('.bs-on').prop('checked') });
    });
    const n = send.filter(x => !x.skip).length;
    if (!n) return alert('Tick at least one line.');
    if (!confirm(`Post ${n} line(s) as vouchers on this bank account?`)) return;
    $(this).prop('disabled', true);
    try {
      const res = await fetch('{{ route('bank_statements.store') }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ bank_account_id: $('#bsBank').val(), file_name: fileName, rows: send }) });
      const d = await res.json();
      if (d.ok) { location.href = d.url; return; }
      alert(d.message || 'Could not post.');
    } catch (e) { alert(e.message); }
    $(this).prop('disabled', false);
  });
});
</script>
@endsection
