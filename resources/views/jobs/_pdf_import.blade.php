{{--
  Fill the Customer Order form from the customer's PO or our proforma invoice / sales contract (PDF).
  Reads the PDF in the browser (pdf.js) — nothing is saved until the form is saved; the PDF is attached to the order.
  Quantities in yards are converted to meters (the order is kept in meters), with the rate per meter so amounts stay the same.
--}}
<div class="co-sec" id="poPdfBox">
  <div class="co-head"><h6><i class="fa fa-file-pdf text-danger me-1"></i> Fill from Customer PO / Proforma PDF</h6><small>Optional — checks every field after reading</small></div>
  <div class="co-body pb-3">
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <input type="file" id="poPdf" accept="application/pdf,.pdf" class="form-control" style="max-width:420px">
      <button type="button" class="btn btn-outline-primary" id="poPdfBtn"><i class="fa fa-magic"></i> Read PDF &amp; fill the form</button>
    </div>
    <div id="poPdfResult" class="small mt-2"></div>
  </div>
</div>

<script>
$(function () {
  const PDFJS = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/';
  const YD = 0.9144;
  const loadPdfJs = () => window.pdfjsLib ? Promise.resolve(window.pdfjsLib) : new Promise((ok, fail) => {
    const s = document.createElement('script');
    s.src = PDFJS + 'pdf.min.js';
    s.onload = () => { window.pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS + 'pdf.worker.min.js'; ok(window.pdfjsLib); };
    s.onerror = () => fail(new Error('Could not load the PDF reader — check the internet connection.'));
    document.head.appendChild(s);
  });

  // PDF → lines of cells, each cell with its x range (to read table columns)
  async function readLines(file) {
    const lib = await loadPdfJs();
    const doc = await lib.getDocument({ data: new Uint8Array(await file.arrayBuffer()) }).promise;
    const lines = [];
    for (let p = 1; p <= doc.numPages; p++) {
      const items = (await (await doc.getPage(p)).getTextContent()).items
        .filter(i => i.str.trim() !== '').map(i => ({ str: i.str, x: i.transform[4], y: i.transform[5], w: i.width }));
      const rows = [];
      items.sort((a, b) => b.y - a.y || a.x - b.x).forEach(i => {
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
        lines.push(cells.map(c => ({ ...c, text: c.text.replace(/\s+/g, ' ').trim() })).filter(c => c.text));
      });
    }
    return lines;
  }

  const squash = s => String(s ?? '').toLowerCase().replace(/[^a-z0-9]/g, '');
  const num = s => { const n = parseFloat(String(s ?? '').replace(/[^0-9.\-]/g, '')); return isNaN(n) ? 0 : n; };
  const MONTHS = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12 };
  function toDate(s) {
    s = String(s ?? '').trim();
    let m;
    const pad = n => String(n).padStart(2, '0');
    if ((m = s.match(/(\d{4})-(\d{1,2})-(\d{1,2})/))) return `${m[1]}-${pad(m[2])}-${pad(m[3])}`;
    if ((m = s.match(/(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})/))) return `${m[3]}-${pad(m[2])}-${pad(m[1])}`;       // dd/mm/yyyy
    if ((m = s.match(/(\d{1,2})[\s\-]+([A-Za-z]{3})[A-Za-z]*[\s\-,]+(\d{4})/)) && MONTHS[m[2].toLowerCase()]) return `${m[3]}-${pad(MONTHS[m[2].toLowerCase()])}-${pad(m[1])}`;
    if ((m = s.match(/([A-Za-z]{3})[A-Za-z]*\s+(\d{1,2}),?\s+(\d{4})/)) && MONTHS[m[1].toLowerCase()]) return `${m[3]}-${pad(MONTHS[m[1].toLowerCase()])}-${pad(m[2])}`;
    return null;
  }

  function parse(lines) {
    const out = { fields: {}, terms: [], items: [], unit: 'm', shipTo: null };
    // label → value: the cell right after a known label on the same line
    const LABELS = [
      ['po', /^(customer\s*)?(p\.?\s?o\.?|purchase\s*order)\s*(no\.?|number|#)?$/i],
      ['ref', /^(sales|proforma)\s*(invoice|contract)\s*(no\.?|#)?$|^(pi|contract)\s*(no\.?|#)$/i],
      ['date', /^(po\s*|order\s*|invoice\s*)?date$/i],
      ['currency', /^currency$/i],
      ['expected', /expected\s*date|delivery\s*date|shipment\s*date|date\s*of\s*(departure|shipment|delivery)|ship\s*date|etd/i],
      ['tolerance', /tolerance/i],
      ['payment', /^payment\s*(terms?)?$/i],
      ['buyer', /^(buyer|attention|attn|contact)$/i],
      ['term', /^(shipment\s*terms?|incoterms?|port\s*of\s*(loading|discharge)|country\s*of\s*origin|h\.?\s?s\.?\s*code|partial\s*shipment|trans-?\s?shipment|freight.*|mode\s*of\s*shipment)$/i],
    ];
    let cols = null, inItems = false;
    lines.forEach((cells, li) => {
      const texts = cells.map(c => c.text), flat = texts.join(' ');
      // ship-to / consignee block: the lines below the heading, in the same column
      const head = cells.find(c => /^(shipto|consignee|deliverto|billto|buyer|customer)$/.test(squash(c.text)) && c.text.length > 4);
      if (head && !out.shipTo) {
        const below = [];
        for (let k = li + 1; k < lines.length && below.length < 4; k++) {
          const c = lines[k].find(c => Math.abs(c.x - head.x) < 8);
          if (!c || /^([A-Z] ){2,}/.test(c.text)) break;          // next spaced heading
          below.push(c.text);
        }
        if (below.length) out.shipTo = { name: below[0].replace(/\s+[—–-]\s+same as.*$/i, ''), address: below.slice(1).join('\n') };
      }
      // table header
      if (cells.some(c => /^s\.?\s?no\.?$|^sr\.?\s?(no\.?)?$|^#$/i.test(c.text)) && cells.some(c => /qty|quantity/i.test(c.text))) {
        cols = cells.map(c => {
          const t = c.text;
          const key = /^s\.?\s?no|^sr|^#$/i.test(t) ? 'sno' : /colou?r/i.test(t) ? 'color' : /collection/i.test(t) ? 'collection'
            : /put.?up|pack/i.test(t) ? 'putup' : /sku|item\s*(no|#|code)/i.test(t) ? 'sku' : /pattern|article|style|code/i.test(t) ? 'pattern' : /qty|quantity/i.test(t) ? 'qty'
            : /rate|price/i.test(t) ? 'rate' : /amount|value|total/i.test(t) ? 'amount' : /disc/i.test(t) ? 'disc' : 'design';
          if (key === 'qty' && /\b(yd|yds|yard)/i.test(t)) out.unit = 'yd';
          return { key, mid: (c.x + c.end) / 2 };
        });
        inItems = true;
        return;
      }
      if (inItems) {
        if (/total/i.test(flat) && !/^\d+$/.test(texts[0])) { inItems = false; return; }
        if (!/^\d+$/.test(texts[0])) return;
        const v = {};
        cells.forEach(c => {
          const mid = (c.x + c.end) / 2;
          const col = cols.reduce((a, b) => Math.abs(b.mid - mid) < Math.abs(a.mid - mid) ? b : a);
          (v[col.key] ??= []).push(c.text);
        });
        const txt = k => (v[k] || []).join(' ').trim();
        if (num(txt('qty')) > 0) out.items.push({ design: txt('design'), pattern: txt('pattern'), sku: txt('sku'), putup: txt('putup'), color: txt('color'),
          collection: txt('collection'), qty: num(txt('qty')), rate: num(txt('rate')), amount: num(txt('amount')), disc: num(txt('disc')) });
        return;
      }
      cells.forEach((c, k) => {
        const next = cells[k + 1];
        if (!next) return;
        const hit = LABELS.find(([, re]) => re.test(c.text.replace(/[:]+$/, '').trim()));
        if (!hit) return;
        if (hit[0] === 'term') out.terms.push(c.text.replace(/[:]+$/, '') + ': ' + next.text);
        else if (!out.fields[hit[0]]) out.fields[hit[0]] = next.text;
      });
    });
    return out;
  }

  // packaging SKU for a put-up such as "D/R 15yd", "15 yd D/R", "60 yd ROT", "Flat Fold 1yd"
  function pickPack(putup) {
    const packs = window.coForm.packs, t = squash(putup);
    if (!t) return null;
    let hit = packs.find(p => squash(p.label) === t);
    if (hit) return hit;
    const m = String(putup).match(/([\d.]+)\s*(yd|yds|yards?|m|mtrs?|meters?)\b/i);
    const len = m ? num(m[1]) * (/^y/i.test(m[2]) ? YD : 1) : null;
    const type = squash(String(putup).replace(/([\d.]+)\s*(yd|yds|yards?|m|mtrs?|meters?)\b/i, ''));
    const cand = packs.filter(p => (!len || Math.abs(p.mpp - len) < 0.01) && (!type || squash(p.label).includes(type)));
    return cand.length === 1 ? cand[0] : (cand.length > 1 && len ? cand.sort((a, b) => a.label.length - b.label.length)[0] : null);
  }

  function pickCustomer(name) {
    const opts = $('#customer_select option').filter((_, o) => o.value !== '').toArray();
    const t = squash(name);
    if (!t) return null;
    return opts.find(o => squash(o.text) === t) || opts.find(o => squash(o.text).includes(t) || t.includes(squash(o.text)))
      || opts.find(o => { const w = String(name).toLowerCase().split(/\W+/).filter(x => x.length > 2); return w.length && w.every(x => o.text.toLowerCase().includes(x)); });
  }

  $('#poPdfBtn').on('click', async function () {
    const file = $('#poPdf')[0].files[0], box = $('#poPdfResult');
    if (!file) return box.html('<span class="text-danger">Choose the PDF first.</span>');
    box.html('<span class="text-muted"><i class="fa fa-spinner fa-spin"></i> Reading…</span>');
    let d;
    try { d = parse(await readLines(file)); } catch (e) { return box.html('<span class="text-danger">' + $('<i>').text(e.message).html() + '</span>'); }
    if (!d.items.length) return box.html('<span class="text-danger">No item lines found — is this a customer PO / proforma invoice with a table of items (S.No … Quantity … Rate)?</span>');

    const done = [], check = [];
    const set = (name, val, label) => { if (val === null || val === undefined || val === '') return; $(`[name="${name}"]`).val(val).trigger('change'); done.push(label); };
    const f = d.fields;

    // 1. customer & references
    const who = d.shipTo?.name || f.buyer;
    const cust = pickCustomer(who);
    if (cust) { $('#customer_select').val(cust.value).trigger('change'); done.push('customer: ' + cust.text); }
    else check.push(`Customer <strong>${$('<i>').text(who || '?').html()}</strong> not found — select it (or add it under Customers first).`);
    set('customer_po_number', f.po, 'Customer PO #');
    if (f.ref) set('customer_reference', 'PI ' + f.ref, 'order reference');
    if (f.buyer) set('buyer_name', f.buyer, 'buyer');
    const od = toDate(f.date), ed = toDate(f.expected);
    set('order_date', od, 'order date');
    if (ed && (!od || ed >= od)) set('expected_date', ed, 'delivery date');
    const tol = parseFloat((String(f.tolerance || '').match(/\d+(\.\d+)?/) || [])[0]);
    if (tol > 0 && tol <= 50) set('dispatch_tolerance_pct', tol, 'tolerance ' + tol + '%');
    if (d.shipTo) { set('consignee_name', d.shipTo.name, 'consignee'); set('shipping_address', d.shipTo.address, 'shipping address'); }

    // 2. currency
    const cur = String(f.currency || '').trim().toUpperCase() || (d.items.some(i => /\$/.test(String(i.rate))) ? 'USD' : '');
    if (cur && $('#currency option').filter((_, o) => o.value === cur).length) {
      $('#currency').val(cur); window.coForm.toggleCurrency(); done.push('currency ' + cur);
      if (cur !== 'PKR') check.push(`Enter the <strong>exchange rate</strong> (PKR per ${cur}).`);
    }
    if (!f.payment) check.push('Choose the <strong>payment term</strong> — the PDF does not give one.');
    else check.push('Payment term in the PDF: <strong>' + $('<i>').text(f.payment).html() + '</strong> — choose it above.');

    // 3. lines (yards → meters, rate per meter so the amount stays the same)
    const hasLines = $('#itemsBody tr').toArray().some(tr => !window.coForm.isBlank(tr));
    if (hasLines && !confirm('Replace the lines already in the grid with the ' + d.items.length + ' lines from the PDF?')) {
      $('#itemsBody tr').filter((_, tr) => window.coForm.isBlank(tr)).remove();
    } else {
      $('#itemsBody').empty();
    }
    let noPack = 0, pdfTotal = 0;
    d.items.forEach(i => {
      const pack = pickPack(i.putup);
      if (i.putup && !pack) noPack++;
      const q = d.unit === 'yd' ? +(i.qty * YD).toFixed(4) : i.qty;
      const r = d.unit === 'yd' ? +(i.rate / YD).toFixed(4) : i.rate;   // rates are kept to 4 decimals
      pdfTotal += i.amount || i.qty * i.rate;
      window.coForm.addRow({ collection: i.collection, pattern_code: i.pattern, sku: i.sku, design: i.design, color_scheme: i.color,
        product_id: pack ? pack.id : '', quantity: q, unit_price: r, discount_pct: i.disc || 0 });
    });
    window.coForm.recalc();
    done.push(d.items.length + ' item lines');
    if (d.unit === 'yd') check.push(`Quantities were in <strong>yards</strong> — converted to meters (× 0.9144) and rates to per meter, so the amounts match the PDF (total ${cur} ${pdfTotal.toLocaleString('en-US', { minimumFractionDigits: 2 })}).`);
    if (noPack) check.push(`${noPack} line(s): packaging "${$('<i>').text(d.items.find(i => i.putup && !pickPack(i.putup)).putup).html()}" not found — pick it in the Packaging column.`);

    // 4. shipment terms into remarks, PDF attached to the order
    if (d.terms.length) {
      const rem = $('[name="remarks"]'), add = d.terms.join('\n');
      if (!rem.val().includes(d.terms[0])) { rem.val((rem.val() ? rem.val() + '\n' : '') + add); done.push('shipment terms in remarks'); }
    }
    try {
      const inp = $('input[name="attachments[]"]')[0], dt = new DataTransfer();
      Array.from(inp.files).forEach(x => dt.items.add(x));
      if (!Array.from(inp.files).some(x => x.name === file.name && x.size === file.size)) dt.items.add(file);
      inp.files = dt.files; done.push('PDF attached');
    } catch (e) { check.push('Attach the PDF under Attachments.'); }

    box.html('<div class="alert alert-success py-2 mb-1"><strong>Filled:</strong> ' + done.map(x => $('<i>').text(x).html()).join(' · ') + '</div>'
      + (check.length ? '<div class="alert alert-warning py-2 mb-0"><strong>Check the form:</strong><ul class="mb-0">' + check.map(x => '<li>' + x + '</li>').join('') + '</ul></div>' : ''));
  });
});
</script>
