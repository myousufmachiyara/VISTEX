@php
  $pjSpec = old('fabric_specs', ($order ?? null)?->fabric_specs ?? []);
  $pjLines = old('items') ?? ($procSeed ?? []);
  $pjLab = $pjSpec['lab_requirements'] ?? [];
  $pjNotes = $pjSpec['notes'] ?? [];
  $pjPacks = $packagings->map(fn($p) => ['id' => $p->id, 'name' => $p->name])->values();
@endphp
<script>
(function () {
  const packs = @json($pjPacks);
  const seedLines = @json(array_values((array) $pjLines));
  const seedLab = @json(array_values((array) $pjLab));
  const seedNotes = @json(array_values((array) $pjNotes));
  const defaultLab = ['Strike-Off', 'Lab Dips', 'Shrinkage', 'Colour Fastness (Wash)', 'Colour Fastness (Rubbing)', 'Finish'];
  const editingId = @json(($order ?? null)?->id);
  let rowIdx = 0, labIdx = 0, noteIdx = 0, started = false;

  const num = v => parseFloat(String(v ?? '').replace(/,/g, '')) || 0;
  const fmt = (n, d = 2) => Number(n).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  const esc = s => $('<div>').text(s ?? '').html();

  function packOptions(sel) {
    return '<option value="">—</option>' + packs.map(p => `<option value="${p.id}" ${String(sel) === String(p.id) ? 'selected' : ''}>${esc(p.name)}</option>`).join('');
  }

  window.addProcRow = function (r) {
    r = r || {};
    const i = rowIdx++;
    const ordered = r.ordered !== undefined && r.ordered !== null && r.ordered !== '' ? num(r.ordered) : null;
    $('#procItemsBody').append(`
      <tr class="proc-item-row" data-ordered="${ordered ?? ''}">
        <td class="text-muted text-center proc-no"></td>
        <td><input name="items[${i}][collection]" class="form-control form-control-sm" value="${esc(r.collection)}"></td>
        <td><input name="items[${i}][pattern_code]" class="form-control form-control-sm font-monospace proc-pattern" value="${esc(r.pattern_code)}"></td>
        <td><input name="items[${i}][design]" class="form-control form-control-sm" value="${esc(r.design)}"></td>
        <td><input name="items[${i}][color_scheme]" class="form-control form-control-sm" value="${esc(r.color_scheme)}"></td>
        <td><select name="items[${i}][product_id]" class="form-control form-control-sm">${packOptions(r.product_id)}</select></td>
        <td class="text-end text-muted">${ordered === null ? '—' : fmt(ordered)}</td>
        <td><input type="number" name="items[${i}][quantity]" class="form-control form-control-sm text-end proc-qty" step="any" min="0" value="${r.quantity ?? 0}"></td>
        <td class="text-end proc-pct"></td>
        <td><input type="number" name="items[${i}][rate]" class="form-control form-control-sm text-end proc-rate" step="any" min="0" value="${r.rate ?? 0}"></td>
        <td class="text-end proc-amount-cell">0.00</td>
        <td class="text-center">
          <input type="hidden" name="items[${i}][job_item_id]" value="${r.job_item_id ?? ''}">
          <a href="#" class="text-danger remove-proc-row" title="Remove"><i class="fa fa-times"></i></a>
        </td>
      </tr>`);
  };

  window.recalcProcTotal = function () {
    let subtotal = 0, qtyT = 0, ordT = 0;
    $('#procItemsBody tr').each(function (n) {
      const t = $(this), q = num(t.find('.proc-qty').val()), rate = num(t.find('.proc-rate').val());
      const ord = t.data('ordered') === '' ? null : num(t.data('ordered'));
      const amt = Math.round(q * rate * 100) / 100;
      t.find('.proc-no').text(n + 1);
      t.find('.proc-amount-cell').text(fmt(amt));
      if (ord) {
        const pct = (q / ord - 1) * 100;
        t.find('.proc-pct').html(`<span class="${pct < 0 ? 'text-danger' : (pct > 25 ? 'text-warning' : 'text-success')}">${pct >= 0 ? '+' : ''}${fmt(pct, 0)}%</span>`);
        ordT += ord;
      } else t.find('.proc-pct').text('');
      subtotal += amt; qtyT += q;
    });
    const gstOn = $('#gst_applicable').val() === '1';
    const gstRate = gstOn ? (num($('#tax_select').find('option:selected').data('rate'))) : 0;
    const gst = subtotal * gstRate / 100;
    $('#procOrdered').text(ordT ? fmt(ordT) : ''); $('#procQty').text(fmt(qtyT));
    $('#procSubtotalDisplay').text(fmt(subtotal)); $('#procGstDisplay').text(fmt(gst)); $('#procTotalDisplay').text(fmt(subtotal + gst));
  };

  window.addLabReqRow = function (label, value) {
    const i = labIdx++;
    $('#labReqBody').append(`
      <tr class="lab-req-row">
        <td width="42%"><input name="fabric_specs[lab_requirements][${i}][label]" class="form-control form-control-sm fw-semibold" value="${esc(label)}" placeholder="Requirement"></td>
        <td><input name="fabric_specs[lab_requirements][${i}][value]" class="form-control form-control-sm" value="${esc(value)}" placeholder="Value"></td>
        <td width="1%"><a href="#" class="text-danger remove-lab-req-row"><i class="fa fa-times"></i></a></td>
      </tr>`);
  };

  function addNote(text) {
    const i = noteIdx++;
    $('#procNotesBody').append(`
      <tr class="proc-note-row">
        <td width="4%" class="text-muted pt-2 note-no"></td>
        <td><input name="fabric_specs[notes][${i}]" class="form-control form-control-sm" value="${esc(text)}"></td>
        <td width="1%"><a href="#" class="text-danger remove-note-row"><i class="fa fa-times"></i></a></td>
      </tr>`);
    renumberNotes();
  }
  const renumberNotes = () => $('#procNotesBody .note-no').each((i, td) => $(td).text((i + 1) + '.'));

  function loadJob(jobId, replace) {
    if (!jobId) { $('#jobHint').text('No customer order — enter the patterns to process for stock.'); return; }
    fetch(`{{ url('purchase-orders/job-items') }}/${jobId}` + (editingId ? `?exclude_po=${editingId}` : ''))
      .then(r => r.json()).then(data => {
        $('#jobHint').text(`${data.customer}${data.customer_po ? ' · PO ' + data.customer_po : ''}${data.delivery_date ? ' · delivery ' + data.delivery_date : ''}`);
        if (!replace) return;
        $('#procItemsBody').empty(); rowIdx = 0;
        (data.items || []).forEach(it => {
          const remaining = Math.max(0, it.ordered - it.planned);
          addProcRow({ ...it, job_item_id: it.id, quantity: Math.round(remaining * 1000) / 1000, rate: 0 });
        });
        if (!$('#procItemsBody tr').length) addProcRow();
        recalcProcTotal();
      });
  }

  // Called by the page when Processing is chosen (create) or on load (edit)
  window.procInit = function () {
    if (started) return;
    started = true;
    (seedLines.length ? seedLines : [{}]).forEach(addProcRow);
    (seedLab.length ? seedLab : defaultLab.map(l => ({ label: l, value: '' }))).forEach(r => addLabReqRow(r.label, r.value));
    seedNotes.forEach(addNote);
    if (!seedNotes.length) addNote('');
    recalcProcTotal();
    if ($('#job_select').val()) loadJob($('#job_select').val(), false);
  };

  window.procReset = function () {
    started = false; rowIdx = labIdx = noteIdx = 0;
    $('#procItemsBody, #labReqBody, #procNotesBody').empty();
  };

  $(document).on('change', '#job_select', function () {
    if ($('#po_type').val() !== 'processing' || !started) return;
    const hasLines = $('#procItemsBody .proc-pattern').filter((_, el) => el.value.trim() !== '').length > 0;
    if (hasLines && !confirm('Replace the lines with this customer order\'s lines?')) { loadJob($(this).val(), false); return; }
    loadJob($(this).val(), true);
  });
  $(document).on('click', '#addProcRowBtn', function () { addProcRow(); recalcProcTotal(); });
  $(document).on('click', '.remove-proc-row', function (e) {
    e.preventDefault();
    if ($('#procItemsBody tr').length > 1) $(this).closest('tr').remove();
    recalcProcTotal();
  });
  $(document).on('input change', '.proc-qty, .proc-rate, #gst_applicable, #tax_select', recalcProcTotal);
  $(document).on('click', '#procApplyAllow', function () {
    const pct = num($('#procAllow').val()), r10 = $('#procRound10').is(':checked');
    $('#procItemsBody tr').each(function () {
      const ord = $(this).data('ordered');
      if (ord === '' || !num(ord)) return;
      let q = num(ord) * (1 + pct / 100);
      q = r10 ? Math.ceil(q / 10) * 10 : Math.round(q * 100) / 100;
      $(this).find('.proc-qty').val(q);
    });
    recalcProcTotal();
  });
  $(document).on('click', '#addLabReqBtn', () => addLabReqRow('', ''));
  $(document).on('click', '.remove-lab-req-row', function (e) { e.preventDefault(); $(this).closest('tr').remove(); });
  $(document).on('click', '#addProcNoteBtn', () => addNote(''));
  $(document).on('click', '.remove-note-row', function (e) { e.preventDefault(); $(this).closest('tr').remove(); renumberNotes(); });

  // ── Fill from a Mill (Processing) PO PDF ───────────────────────
  // Read in the browser with pdf.js; nothing is saved until the form is saved.
  // Turns pdf.js text items (grouped into lines of cells) into the PO's fields, lines, notes and lab requirements.
  function millPoParse(pages) {
    // pages: [[{str,x,y,w}]] -> lines of cells (geo keeps each cell's x range, to read table columns)
    const lines = [], geo = [];
    pages.forEach(items => {
      const rows = [];
      items.filter(i => i.str.trim() !== '').sort((a, b) => b.y - a.y || a.x - b.x).forEach(i => {
        let r = rows.find(r => Math.abs(r.y - i.y) < 3);
        if (!r) rows.push(r = { y: i.y, items: [] });
        r.items.push(i);
      });
      rows.sort((a, b) => b.y - a.y).forEach(r => {
        const cells = [];
        r.items.sort((a, b) => a.x - b.x).forEach(i => {
          const last = cells[cells.length - 1];
          if (last && i.x - last.end < 6) { last.text += (i.x - last.end > 1 ? ' ' : '') + i.str; last.end = i.x + i.w; }
          else cells.push({ text: i.str, x: i.x, end: i.x + i.w });
        });
        const kept = cells.map(c => ({ ...c, text: c.text.replace(/\s+/g, ' ').trim() })).filter(c => c.text);
        lines.push(kept.map(c => c.text));
        geo.push(kept);
      });
    });
    const flat = l => l.join(' ');
    const num = s => parseFloat(String(s).replace(/[^0-9.\-]/g, ''));
    const isNum = s => /^-?[\d,]+(\.\d+)?$/.test(String(s).replace(/^Rs\.?\s*/i, '').trim());
    const out = { fields: {}, items: [], notes: [], lab: [] };
    const LABELS = ['PO Number', 'PO Date', 'Mill', 'Delivery Date', 'Program', 'PO Type', 'Fabric Quality', 'Process', 'Greige Width',
                    'Finished Width', 'Finished GSM', 'Dyestuff', 'Finish', 'Customer PO', 'Customer'];
    let section = '', cols = null;
    for (let li = 0; li < lines.length; li++) {
      const l = lines[li], t = flat(l), up = t.toUpperCase();
      if (/^LINE ITEMS/.test(up)) { section = 'items'; continue; }
      if (/^NOTES/.test(up)) { section = 'notes'; continue; }
      if (/^LAB REQUIREMENTS/.test(up)) { section = 'lab'; continue; }
      if (/^APPROVED BY|^PURCHASE ORDER DETAILS|^FABRIC DETAILS/.test(up)) { section = up.startsWith('APPROVED') ? 'end' : ''; continue; }
      if (/Page \d+\s*$/.test(t) && l.length <= 3) continue;
      if (section === 'items') {
        // header row: remember where each column sits, so blank cells (e.g. no rate yet) don't shift the values
        if (/^S\.?\s?No/i.test(l[0])) {
          cols = geo[li].map(c => ({ key: /^S\.?\s?No/i.test(c.text) ? 'sno' : /collection/i.test(c.text) ? 'collection' : /pattern/i.test(c.text) ? 'pattern'
            : /qty|quantity/i.test(c.text) ? 'qty' : /rate/i.test(c.text) ? 'rate' : /amount/i.test(c.text) ? 'amount' : 'description', mid: (c.x + c.end) / 2 }));
          continue;
        }
        if (/^TOTAL/i.test(l[0]) || /TOTAL/.test(up) && !/^\d+$/.test(l[0])) { section = ''; continue; }
        if (!/^\d+$/.test(l[0])) continue;
        if (cols) {
          const v = { sno: [], collection: [], pattern: [], description: [], qty: [], rate: [], amount: [] };
          geo[li].forEach(c => {
            const mid = (c.x + c.end) / 2;
            const col = cols.reduce((a, b) => Math.abs(b.mid - mid) < Math.abs(a.mid - mid) ? b : a);
            v[col.key].push(c.text);
          });
          const txt = k => v[k].join(' ').replace(/^[—–\-]+$/, '').trim();
          const n = k => txt(k) === '' ? 0 : (num(txt(k)) || 0);
          if (n('qty') > 0) out.items.push({ collection: txt('collection'), pattern_code: txt('pattern'), description: v.description.join(' - ').replace(/^[—–\-]+$/, '').trim(),
            quantity: n('qty'), rate: n('rate'), amount: n('amount') });
        } else if (l.length >= 6) {
          const c = l.slice();
          const amount = num(c.pop()), rate = num(c.pop()), qty = num(c.pop());
          const [sno, collection, pattern, ...rest] = c;
          out.items.push({ collection, pattern_code: pattern, description: rest.join(' - '), quantity: qty, rate, amount });
        }
        continue;
      }
      // a revision note under the table ("REVISION 1 - 15 Dec 2026: ...") goes to the notes
      if (section === '' && /^REVISION\s+\d+/.test(up)) { out.notes.push(t); continue; }
      if (section === 'notes') {
        const m = t.match(/^(\d+)[.)]\s*(.*)$/);
        if (m) out.notes.push(m[2]); else if (out.notes.length) out.notes[out.notes.length - 1] += ' ' + t;
        continue;
      }
      if (section === 'lab') {
        for (let i = 0; i + 1 < l.length; i += 2) out.lab.push({ label: l[i], value: l[i + 1] });
        continue;
      }
      if (section === 'end') continue;
      for (let i = 0; i + 1 < l.length; i++) {
        const lab = LABELS.find(x => x.toLowerCase() === l[i].toLowerCase());
        if (lab && out.fields[lab] === undefined) { out.fields[lab] = l[i + 1]; i++; }
      }
    }
    return out;
  }

  const PDFJS = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/';
  function loadPdfJs() {
    if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
    return new Promise((ok, fail) => {
      const s = document.createElement('script');
      s.src = PDFJS + 'pdf.min.js';
      s.onload = () => { window.pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS + 'pdf.worker.min.js'; ok(window.pdfjsLib); };
      s.onerror = () => fail(new Error('Could not load the PDF reader — check the internet connection.'));
      document.head.appendChild(s);
    });
  }
  async function readPdf(file) {
    const lib = await loadPdfJs();
    const doc = await lib.getDocument({ data: new Uint8Array(await file.arrayBuffer()) }).promise;
    const pages = [];
    for (let p = 1; p <= doc.numPages; p++) {
      const tc = await (await doc.getPage(p)).getTextContent();
      pages.push(tc.items.map(i => ({ str: i.str, x: i.transform[4], y: i.transform[5], w: i.width })));
    }
    return millPoParse(pages);
  }

  const norm = s => String(s ?? '').toLowerCase().replace(/combed/g, 'cmd').replace(/[^a-z0-9]/g, '');
  const words = s => String(s ?? '').toLowerCase().replace(/combed/g, 'cmd').split(/[^a-z0-9]+/).filter(w => w.length > 1);

  // best option of a <select> for a text: exact name, then contains, then most words in common
  function pickOption(sel, text) {
    const opts = $(sel).find('option').filter((_, o) => o.value !== '').toArray();
    const t = norm(text);
    if (!t) return null;
    let hit = opts.filter(o => norm(o.text) === t);
    if (hit.length === 1) return { value: hit[0].value, label: hit[0].text, sure: true };
    hit = opts.filter(o => norm(o.text).includes(t) || t.includes(norm(o.text)));
    if (hit.length === 1) return { value: hit[0].value, label: hit[0].text, sure: true };
    const tw = words(text);
    let best = null, bestScore = 0, tie = false;
    (hit.length ? hit : opts).forEach(o => {
      const ow = words(o.text), score = tw.filter(w => ow.includes(w)).length / Math.max(tw.length, ow.length);
      if (score > bestScore) { best = o; bestScore = score; tie = false; } else if (score === bestScore && score > 0) tie = true;
    });
    return best && bestScore >= 0.4 ? { value: best.value, label: best.text, sure: !tie && bestScore >= 0.75 } : null;
  }

  // greige: the construction (e.g. 20x20/60x60) must match; then width and words like CMD / Ring decide
  function pickGreige(sel, quality, width) {
    const cons = (String(quality).match(/\d+\s*x\s*\d+\s*\/\s*\d+\s*x\s*\d+/i) || [''])[0].replace(/\s/g, '').toLowerCase();
    const w = (String(width).match(/\d+/) || [''])[0];
    const opts = $(sel).find('option').filter((_, o) => o.value !== '' && (!cons || o.text.replace(/\s/g, '').toLowerCase().includes(cons))).toArray();
    if (!opts.length) return null;
    const qw = words(quality.replace(cons, ''));
    const scored = opts.map(o => {
      const ow = words(o.text);
      // words in common count most; the width adds; extra words (e.g. "organic") count slightly against
      let sc = qw.filter(x => ow.includes(x)).length * 10 - ow.filter(x => !qw.includes(x) && !/^(greige|ct|\d+)$/.test(x)).length;
      if (w && new RegExp('(^|[^0-9])' + w + '\\s*"').test(o.text)) sc += 20;
      return { o, sc };
    }).sort((a, b) => b.sc - a.sc);
    const top = scored[0], tie = scored.length > 1 && scored[1].sc === top.sc;
    return { value: top.o.value, label: top.o.text, sure: !tie };
  }

  function toDate(s) {
    const m = String(s ?? '').match(/(\d{1,2})[\s\-\/]+([A-Za-z]{3,})[\s\-\/,]+(\d{4})/);
    if (!m) return '';
    const mon = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'].indexOf(m[2].slice(0, 3).toLowerCase());
    return mon < 0 ? '' : `${m[3]}-${String(mon + 1).padStart(2, '0')}-${m[1].padStart(2, '0')}`;
  }
  const setSelect = (sel, v) => $(sel).val(v).trigger('change');

  async function fillFromPdf(file) {
    const box = $('#millPoPdfResult').show().html('<span class="text-muted">Reading the PDF…</span>');
    let d;
    try { d = await readPdf(file); }
    catch (e) { box.html(`<span class="text-danger">${esc(e.message || 'Could not read this PDF.')}</span>`); return; }
    if (!d.items.length) { box.html('<span class="text-danger">No line items found — is this a Mill Purchase Order PDF?</span>'); return; }

    const hasLines = $('#procItemsBody .proc-pattern').filter((_, el) => el.value.trim() !== '').length > 0;
    if (hasLines && !confirm('Replace the lines, notes and lab requirements on the form with the PDF\'s?')) { box.hide(); return; }

    const f = d.fields, ok = [], warn = [];
    const report = (label, r, text) => r ? (r.sure ? ok : warn).push(`${label}: <b>${esc(r.label)}</b>${r.sure ? '' : ` (closest match for “${esc(text)}” — please check)`}`)
                                       : text ? warn.push(`${label}: “${esc(text)}” not found — pick it by hand`) : null;

    // header
    if (f['Mill']) { const r = pickOption('#vendor_select', f['Mill']); if (r) setSelect('#vendor_select', r.value); report('Mill', r, f['Mill']); }
    const pod = toDate(f['PO Date']), dd = toDate(f['Delivery Date']);
    if (pod) { $('input[name="order_date"]').val(pod); ok.push(`PO date: <b>${pod}</b>`); }
    if (dd) { $('input[name="expected_date"]').val(dd); ok.push(`Delivery date: <b>${dd}</b>`); }
    const sec = $('#processingSection');
    if (f['Program']) sec.find('input[name="program"]').val(f['Program']);
    if (f['PO Type']) { const r = pickOption(sec.find('select[name="fabric_specs[po_kind]"]'), f['PO Type']); if (r) sec.find('select[name="fabric_specs[po_kind]"]').val(r.value); }
    if (f['Fabric Quality']) {
      const g = sec.find('select[name="greige_product_id"]'), r = pickGreige(g, f['Fabric Quality'], f['Greige Width'] || '');
      if (r) setSelect(g, r.value); report('Greige quality', r, f['Fabric Quality'] + (f['Greige Width'] ? ' ' + f['Greige Width'] : ''));
    }
    if (f['Process']) { const s = sec.find('select[name="service_type_id"]'), r = pickOption(s, f['Process']); if (r) setSelect(s, r.value); report('Process', r, f['Process']); }
    [['Greige Width', 'greige_width'], ['Finished Width', 'finished_width'], ['Finished GSM', 'finished_gsm'], ['Dyestuff', 'dyestuff'], ['Finish', 'finish']]
      .forEach(([k, n]) => { if (f[k]) sec.find(`input[name="fabric_specs[${n}]"]`).val(f[k]); });

    // lines — linked to the selected customer order's lines by Pattern #
    let jobLines = [];
    const jobId = $('#job_select').val();
    if (jobId) {
      try { jobLines = (await (await fetch(`{{ url('purchase-orders/job-items') }}/${jobId}` + (editingId ? `?exclude_po=${editingId}` : ''))).json()).items || []; } catch (e) {}
    }
    $('#procItemsBody').empty(); rowIdx = 0;
    let linked = 0;
    d.items.forEach(it => {
      const j = jobLines.find(x => norm(x.pattern_code) && norm(x.pattern_code) === norm(it.pattern_code));
      if (j) linked++;
      addProcRow({ collection: it.collection, pattern_code: it.pattern_code, color_scheme: it.description, design: j ? j.design : '',
        product_id: j ? j.product_id : '', quantity: it.quantity, rate: it.rate || '', job_item_id: j ? j.id : '', ordered: j ? j.ordered : '' });
    });
    recalcProcTotal();
    const qty = d.items.reduce((a, b) => a + b.quantity, 0), amt = d.items.reduce((a, b) => a + (b.amount || b.quantity * (b.rate || 0)), 0);
    ok.push(`Lines: <b>${d.items.length}</b> · ${fmt(qty, 0)} m · Rs ${fmt(amt, 0)}`);
    if (jobId) (linked === d.items.length ? ok : warn).push(`Linked to the customer order: <b>${linked} of ${d.items.length}</b> lines (by Pattern #)`);
    const noRate = d.items.filter(it => !it.rate).length;
    if (noRate) warn.push(`${noRate} line(s) have no rate in the PDF — enter the rate on the form`);
    const mism = d.items.filter(it => it.amount && it.rate && Math.abs(it.quantity * it.rate - it.amount) > 1).length;
    if (mism) warn.push(`${mism} line(s) in the PDF have Qty × Rate different from their Amount — the form uses Qty × Rate`);

    if (d.lab.length) { $('#labReqBody').empty(); labIdx = 0; d.lab.forEach(r => addLabReqRow(r.label, r.value)); ok.push(`Lab requirements: <b>${d.lab.length}</b>`); }
    if (d.notes.length) { $('#procNotesBody').empty(); noteIdx = 0; d.notes.forEach(addNote); ok.push(`Notes: <b>${d.notes.length}</b>`); }

    // keep the mill's PO number as a reference, and attach the PDF
    if (f['PO Number']) {
      const rm = $('textarea[name="remarks"]'), ref = 'Mill PO ref: ' + f['PO Number'];
      if (!rm.val().includes(ref)) rm.val((rm.val() ? rm.val() + '\n' : '') + ref);
      ok.push(`Mill PO number <b>${esc(f['PO Number'])}</b> added to Remarks`);
    }
    const att = document.querySelector('input[name="attachments[]"]');
    if (att && window.DataTransfer) {
      const dt = new DataTransfer();
      Array.from(att.files).filter(x => x.name !== file.name).forEach(x => dt.items.add(x));
      dt.items.add(file); att.files = dt.files;
      ok.push('PDF added to Attachments');
    }

    box.html(`<div class="text-success">${ok.map(x => '✓ ' + x).join('<br>')}</div>` +
      (warn.length ? `<div class="text-warning-emphasis mt-1">${warn.map(x => '⚠ ' + x).join('<br>')}</div>` : '') +
      '<div class="text-muted mt-1">Check the form, then save.</div>');
  }

  $(document).on('click', '#millPoPdfBtn', function () {
    const file = document.getElementById('millPoPdf').files[0];
    if (!file) { $('#millPoPdfResult').show().html('<span class="text-danger">Choose the PDF first.</span>'); return; }
    if (!started) procInit();
    fillFromPdf(file);
  });
})();
</script>