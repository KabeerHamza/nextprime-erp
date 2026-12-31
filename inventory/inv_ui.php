<?php

declare(strict_types=1);

/*
 * Shared client helpers for the Inventory and Procurement pages (2026-10-17): window.INV
 *   INV.ledger(itemId)          stock movement dialog (opening, each move with running quantity, closing)
 *   INV.lines(table, template)  simple line editor: add / remove rows, recalculates through onChange
 *   INV.qty(v)                  quantity without trailing zeros
 *   INV.lots(container, opts)   batch / serial panel on every line of a tracked item (v11). Goods in: batch numbers with
 *                               dates, or serial numbers (typed, pasted, scanned or generated). Goods out: choose
 *                               batches / serials in stock, or leave it empty for "earliest expiry first". Writes JSON
 *                               into a hidden input per line (opts.field, default lots[]). Returns {refresh, check}.
 *   INV.trace(lotId)            history of one batch / serial number
 */

function inv_assets(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    acc_assets();
    ?>
<style>
.inv-chip{display:inline-flex;align-items:center;gap:6px;padding:3px 9px;border-radius:999px;background:#f1f5f9;color:#475569;font-size:11.5px;font-weight:700}
.inv-chip.low{background:#fff7ed;color:#c2410c}.inv-chip.out{background:#fef2f2;color:#b91c1c}.inv-chip.ok{background:#ecfdf5;color:#047857}
.inv-total{display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:10px 22px;margin-top:14px;padding:12px 16px;border-radius:14px;background:#f5f6ff;border:1px solid #e3e5fb}
.inv-total div{text-align:right}.inv-total small{display:block;color:#64748b;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
.inv-total b{font-family:"Plus Jakarta Sans",sans-serif;font-size:18px;font-variant-numeric:tabular-nums}
.inv-flow{display:flex;flex-wrap:wrap;gap:6px;margin:4px 0 14px}.inv-flow span{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:10px;background:#f6f7fb;color:#475569;font-size:12px;font-weight:600}
.inv-flow span.on{background:#eef0ff;color:#4338ca}.inv-flow i.sep{align-self:center;color:#cbd5e1;font-size:10px}
.dark .inv-total{background:#171b33;border-color:#232842}
.inv-lots{margin-top:7px}.inv-lots[hidden]{display:none}
.inv-lots-bar{display:flex;flex-wrap:wrap;align-items:center;gap:6px}
.inv-lots-btn{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;border:1px dashed #a5b4fc;background:#f5f6ff;color:#4338ca;font-size:11.5px;font-weight:700;cursor:pointer}
.inv-lots-btn.bad{border-color:#fca5a5;background:#fef2f2;color:#b91c1c}.inv-lots-btn.ok{border-style:solid;border-color:#a7f3d0;background:#ecfdf5;color:#047857}
.inv-lots-sum{font-size:11.5px;color:#64748b;max-width:420px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.inv-lots-ed{margin-top:8px;padding:10px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;min-width:300px}
.inv-lots-ed .lg{display:grid;grid-template-columns:minmax(90px,1.4fr) minmax(110px,1fr) minmax(110px,1fr) 74px 18px;gap:6px;align-items:center;margin-bottom:5px}
.inv-lots-ed .lg.out{grid-template-columns:minmax(90px,1.3fr) minmax(90px,1fr) 80px 84px}
.inv-lots-ed .lh{font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;color:#64748b;font-weight:700}.inv-lots-ed .r{text-align:right}
.inv-lots-ed .lg a[data-del]{color:#b91c1c;font-weight:800;cursor:pointer;text-align:center}.inv-lots-ed input{width:100%;min-width:0;padding:5px 7px;border:1px solid #cbd5e1;border-radius:8px;font-size:12.5px;background:#fff}
.inv-lots-ed textarea{width:100%;min-height:84px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:8px;font:12.5px ui-monospace,Consolas,monospace;background:#fff}
.inv-lots-ed .tools{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:7px;font-size:11.5px;color:#64748b}
.inv-lots-ed .tools a{color:#4338ca;font-weight:700;cursor:pointer}
.inv-lots-ed .sn-list{max-height:170px;overflow:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:4px;margin-top:6px}
.inv-lots-ed .sn-list label{display:flex;align-items:center;gap:6px;padding:4px 7px;border-radius:8px;background:#fff;border:1px solid #e2e8f0;font-size:12px;cursor:pointer}
.inv-lots-ed .sn-list input{width:auto}.inv-lots-ed .exp-bad{color:#b91c1c;font-weight:700}.inv-lots-ed .exp-warn{color:#c2410c;font-weight:700}
.dark .inv-lots-ed{background:#12162b;border-color:#232842}.dark .inv-lots-ed input,.dark .inv-lots-ed textarea,.dark .inv-lots-ed .sn-list label{background:#0f1325;border-color:#2b3150;color:inherit}
</style>
<script>
window.INV = (function () {
  function qty(v) { var n = Math.round(Number(v || 0) * 1000) / 1000; return n.toLocaleString('en-US', {maximumFractionDigits: 3}); }
  function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(/,/g, '')); return isFinite(n) ? n : 0; }
  function ledger(itemId, from, to) {
    var data = {item_id: itemId}; if (from) data.from = from; if (to) data.to = to;
    NPA.post('inv.item.ledger', data).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      var it = res.item, lg = res.ledger, s = res.symbol, h = '';
      h += '<form class="npa-toolbar inv-lg-filter" style="margin-bottom:14px"><input type="date" name="from" value="' + NPA.esc(res.from) + '"><input type="date" name="to" value="' + NPA.esc(res.to) + '"><button class="npa-btn sm" type="submit"><i class="fa-solid fa-filter"></i> Apply</button></form>';
      h += '<div class="npa-kv"><div><small>Opening</small><b class="num">' + qty(lg.opening_qty) + ' ' + NPA.esc(it.uom_code) + '</b></div><div><small>Movements</small><b>' + lg.entries.length + '</b></div><div><small>Closing</small><b class="num">' + qty(lg.closing_qty) + ' ' + NPA.esc(it.uom_code) + '</b></div></div>';
      if (!lg.entries.length) h += '<div class="npa-empty"><i class="fa-solid fa-boxes-stacked"></i><b>No movements in this period</b></div>';
      else {
        h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Date</th><th>Document</th><th>Warehouse</th><th class="r">In</th><th class="r">Out</th><th class="r">Cost / unit</th><th class="r">Balance</th></tr></thead><tbody>';
        lg.entries.forEach(function (e) {
          var q = Number(e.qty);
          h += '<tr><td class="num">' + NPA.date(e.move_date) + '</td><td><span class="npa-code">' + NPA.esc(e.source_no || e.source_label) + '</span><div class="muted" style="font-size:11.5px">' + NPA.esc(e.source_label) + (e.note ? ' · ' + NPA.esc(e.note) : '') + '</div></td><td>' + NPA.esc(e.warehouse_name) + '</td>' +
            '<td class="r num">' + (q > 0 ? qty(q) : '') + '</td><td class="r num">' + (q < 0 ? qty(-q) : '') + '</td><td class="r num">' + NPA.money(e.rate, s) + '</td><td class="r num strong">' + qty(e.balance) + '</td></tr>';
        });
        h += '</tbody></table></div>';
      }
      var d = NPA.openDialog('Stock item · ' + it.uom_code, it.code + ' · ' + it.name, NPA.date(res.from) + ' to ' + NPA.date(res.to), h);
      d.querySelector('.inv-lg-filter').addEventListener('submit', function (e) { e.preventDefault(); ledger(itemId, this.from.value, this.to.value); });
    });
  }
  // Line editor: tbody rows cloned from a <template>; a remove button needs [data-rm]; onChange runs after every edit.
  function lines(tbody, template, addBtn, onChange) {
    function add() { tbody.appendChild(template.content.cloneNode(true)); if (onChange) onChange(); return tbody.lastElementChild; }
    if (addBtn) addBtn.addEventListener('click', function () { var r = add(); var f = r && r.querySelector('select,input'); if (f) f.focus(); });
    tbody.addEventListener('click', function (e) { var b = e.target.closest('[data-rm]'); if (!b) return; if (tbody.children.length > 1) b.closest('tr').remove(); else b.closest('tr').querySelectorAll('input,select').forEach(function (f) { f.value = ''; }); if (onChange) onChange(); });
    tbody.addEventListener('input', function () { if (onChange) onChange(); });
    tbody.addEventListener('change', function () { if (onChange) onChange(); });
    return {add: add, clear: function () { tbody.innerHTML = ''; }};
  }
  // ---------------------------------------------------------------- batch / serial panels (v11)
  var lotCache = {};
  function today() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function expClass(exp, warn) { if (!exp) return ''; var t = today(); if (exp < t) return 'exp-bad'; var w = new Date(); w.setDate(w.getDate() + (warn || 30)); return exp <= w.toISOString().slice(0, 10) ? 'exp-warn' : ''; }
  function available(itemId, whId) {
    var k = itemId + '|' + (whId || 0);
    if (!lotCache[k]) lotCache[k] = NPA.post('inv.lots.available', {item_id: itemId, warehouse_id: whId || ''}).then(function (r) { if (r.status !== 'success') { delete lotCache[k]; } return r; });
    return lotCache[k];
  }
  function lots(container, o) {
    o = o || {};
    var field = o.field || 'lots[]';
    function rows() { return o.rows ? o.rows() : Array.prototype.slice.call(container.querySelectorAll(':scope > tr')); }
    function itemOf(tr) {
      var it = o.item ? o.item(tr) : null;
      if (it && it.tagName) { var op = it.tagName === 'OPTION' ? it : (it.selectedOptions && it.selectedOptions[0]); it = op && op.value ? {id: op.value, track: op.dataset.track || 'None', exp: op.dataset.exp === '1', name: op.dataset.name || op.textContent, uom: op.dataset.uom || ''} : null; }
      return it && it.id && it.track && it.track !== 'None' ? it : null;
    }
    function modeOf(tr) { return typeof o.mode === 'function' ? o.mode(tr) : (o.mode || 'in'); }
    function qtyOf(tr) { return Math.abs(num(o.qty ? o.qty(tr) : (tr.querySelector('[name="qty[]"]') || {}).value)); }
    function whOf(tr) { return o.warehouse ? o.warehouse(tr) : ''; }
    function ensure(tr) {
      var cell = o.anchor ? o.anchor(tr) : tr.querySelector('td');
      var inp = tr.querySelector('input[data-lots-input]');
      if (!inp) { inp = document.createElement('input'); inp.type = 'hidden'; inp.name = field; inp.setAttribute('data-lots-input', ''); cell.appendChild(inp); }
      var p = tr.querySelector('[data-lots-panel]');
      if (!p) { p = document.createElement('div'); p.className = 'inv-lots'; p.setAttribute('data-lots-panel', ''); p.hidden = true; cell.appendChild(p); }
      return {inp: inp, panel: p};
    }
    function write(tr) {
      var st = tr._lots, el = ensure(tr), q = qtyOf(tr), out = [], label = '', cls = '', sum = '';
      if (!st) { el.inp.value = ''; return; }
      if (st.mode === 'in' && st.it.track === 'Batch') {
        st.rows.forEach(function (r) { if (r.no.trim() || (st.rows.length > 1 && num(r.q))) out.push({no: r.no.trim(), mfg: r.mfg, exp: r.exp, q: num(r.q)}); });
        var tot = out.reduce(function (a, r) { return a + r.q; }, 0), miss = out.some(function (r) { return !r.no || (st.it.exp && !r.exp); });
        label = out.length ? out.length + ' batch' + (out.length === 1 ? '' : 'es') : 'Batch no.'; cls = !out.length ? (st.it.exp ? 'bad' : '') : (miss || Math.abs(tot - q) > .0005 ? 'bad' : 'ok');
        sum = out.map(function (r) { return r.no + (r.exp ? ' (exp ' + NPA.date(r.exp) + ')' : '') + ' × ' + qty(r.q); }).join('; ') || (st.it.exp ? 'Batch number and expiry date needed' : 'Leave empty to use the document number as the batch');
      } else if (st.mode === 'in') {
        var list = st.text.split(/[\r\n,;\t]+/).map(function (x) { return x.trim(); }).filter(Boolean);
        out = list.map(function (n) { return {no: n, exp: st.exp || ''}; });
        label = list.length + ' of ' + qty(q) + ' serials'; cls = list.length === q && (!st.it.exp || st.exp) ? 'ok' : 'bad'; sum = list.slice(0, 8).join(', ') + (list.length > 8 ? ' …' : '');
      } else {
        Object.keys(st.pick).forEach(function (id) { if (num(st.pick[id]) > 0) out.push(st.it.track === 'Serial' ? {lot_id: +id} : {lot_id: +id, q: num(st.pick[id])}); });
        var t2 = out.reduce(function (a, r) { return a + (r.q || 1); }, 0);
        label = out.length ? (st.it.track === 'Serial' ? t2 + ' of ' + qty(q) + ' serials' : out.length + ' batch' + (out.length === 1 ? '' : 'es')) : 'Auto pick';
        cls = out.length ? (Math.abs(t2 - q) > .0005 ? 'bad' : 'ok') : '';
        sum = out.length ? out.map(function (r) { var l = (st.avail || []).find(function (x) { return +x.lot_id === r.lot_id; }); return (l ? l.lot_no : '#' + r.lot_id) + (r.q ? ' × ' + qty(r.q) : ''); }).join(', ') : (o.autoText || (st.it.track === 'Serial' ? 'Serials picked automatically' : 'Earliest expiry first'));
      }
      el.inp.value = out.length ? JSON.stringify(out) : '';
      var btn = el.panel.querySelector('.inv-lots-btn'), sp = el.panel.querySelector('.inv-lots-sum');
      if (btn) { btn.className = 'inv-lots-btn ' + cls; btn.querySelector('span').textContent = label; }
      if (sp) sp.textContent = sum;
    }
    function editor(tr) {
      var st = tr._lots, ed = tr.querySelector('.inv-lots-ed'), q = qtyOf(tr), h = '';
      if (!ed) return;
      if (st.mode === 'in' && st.it.track === 'Batch') {
        if (st.rows.length === 1 && !st.touched) st.rows[0].q = q ? String(q) : '';
        h = '<div class="lg lh"><span>Batch no.</span><span>Made</span><span>Expires' + (st.it.exp ? ' *' : '') + '</span><span>Qty</span><span></span></div>';
        st.rows.forEach(function (r, i) { h += '<div class="lg" data-i="' + i + '"><input data-k="no" value="' + NPA.esc(r.no) + '" list="inv-known-' + st.it.id + '" placeholder="e.g. B2410"><input type="date" data-k="mfg" value="' + NPA.esc(r.mfg) + '"><input type="date" data-k="exp" value="' + NPA.esc(r.exp) + '"><input data-k="q" inputmode="decimal" value="' + NPA.esc(r.q) + '">' + (st.rows.length > 1 ? '<a data-del="' + i + '" title="Remove">×</a>' : '<span></span>') + '</div>'; });
        h += '<datalist id="inv-known-' + st.it.id + '">' + (st.known || []).map(function (k) { return '<option value="' + NPA.esc(k.lot_no) + '">' + (k.expiry_date ? 'exp ' + NPA.esc(k.expiry_date) : '') + '</option>'; }).join('') + '</datalist>';
        h += '<div class="tools"><a data-add>+ Another batch</a><span>A known batch number fills its dates.</span></div>';
      } else if (st.mode === 'in') {
        h = '<textarea data-sn placeholder="One serial number per line. Paste from Excel or scan them one after another.">' + NPA.esc(st.text) + '</textarea>';
        if (st.it.exp) h += '<div class="tools"><span>Expiry date *</span><input type="date" data-snexp value="' + NPA.esc(st.exp) + '" style="width:auto"></div>';
        h += '<div class="tools"><span>Number them:</span><input data-pre placeholder="Prefix, e.g. IMEI-" style="width:130px"><input data-start inputmode="numeric" placeholder="Start, e.g. 1001" style="width:110px"><a data-gen>Fill ' + qty(q) + '</a></div>';
      } else {
        if (!st.avail) { ed.innerHTML = '<div class="tools"><i class="fa-solid fa-circle-notch fa-spin"></i> Loading what is in stock…</div>'; return; }
        if (!st.avail.length) { ed.innerHTML = '<div class="tools exp-bad">' + (o.emptyText || 'Nothing of this item with a batch / serial number is in stock here.') + '</div>'; return; }
        if (st.it.track === 'Serial') {
          h = '<div class="tools"><input data-find placeholder="Find or scan a serial…" style="width:200px"><a data-auto>Pick ' + qty(q) + ' automatically</a><a data-clear>Clear</a></div><div class="sn-list">';
          st.avail.forEach(function (l) { h += '<label data-no="' + NPA.esc(String(l.lot_no).toLowerCase()) + '"><input type="checkbox" data-lot="' + l.lot_id + '"' + (st.pick[l.lot_id] ? ' checked' : '') + '><span class="' + expClass(l.expiry_date, st.warn) + '">' + NPA.esc(l.lot_no) + '</span></label>'; });
          h += '</div>';
        } else {
          h = '<div class="lg out lh"><span>Batch</span><span>Expires</span><span class="r">' + (o.availLabel || 'In stock') + '</span><span>' + (o.takeLabel || 'Take') + '</span></div>';
          st.avail.forEach(function (l) { var c = expClass(l.expiry_date, st.warn); h += '<div class="lg out" data-batch="' + NPA.esc(l.lot_no) + '"><b>' + NPA.esc(l.lot_no) + '</b><span class="' + c + '">' + (l.expiry_date ? NPA.date(l.expiry_date) + (c === 'exp-bad' ? ' · expired' : '') : '—') + '</span><span class="r">' + qty(l.qty) + '</span><input data-take="' + l.lot_id + '" inputmode="decimal" value="' + NPA.esc(st.pick[l.lot_id] || '') + '" placeholder="0"></div>'; });
          h += '<div class="tools"><a data-auto>Earliest expiry first</a><a data-clear>Clear (pick automatically)</a></div>';
        }
      }
      ed.innerHTML = h;
    }
    function autoPick(st, q) {
      st.pick = {}; var left = q, t = today();
      st.avail.forEach(function (l) { if (left <= 0 || (l.expiry_date && l.expiry_date < t && o.allowExpired !== true)) return; var take = st.it.track === 'Serial' ? 1 : Math.min(left, Number(l.qty)); st.pick[l.lot_id] = st.it.track === 'Serial' ? 1 : String(Math.round(take * 1000) / 1000); left -= take; });
    }
    function setup(tr) {
      var it = itemOf(tr), mode = it ? modeOf(tr) : null, wh = whOf(tr), el = ensure(tr);
      var key = it && mode ? it.id + '|' + mode + '|' + (mode === 'out' ? wh : '') : '';
      if (!key) { tr._lots = null; el.panel.hidden = true; el.panel.innerHTML = ''; el.inp.value = ''; return; }
      if (tr._lots && tr._lots.key === key) { write(tr); if (tr.querySelector('.inv-lots-ed') && !tr.querySelector('.inv-lots-ed').hidden && tr._lots.mode === 'in' && tr._lots.it.track === 'Batch' && !tr._lots.touched) editor(tr); return; }
      var st = tr._lots = {key: key, it: it, mode: mode, rows: [{no: '', mfg: '', exp: '', q: ''}], text: '', exp: '', pick: {}, avail: null, known: null, warn: 30, touched: false};
      var init = o.initial ? o.initial(tr) : null;
      if (init && init.length && mode === 'in') {
        if (it.track === 'Batch') { st.rows = init.map(function (x) { return {no: x.no || '', mfg: x.mfg || '', exp: x.exp || '', q: String(x.q || '')}; }); st.touched = true; }
        else { st.text = init.map(function (x) { return x.no; }).join('\n'); st.exp = init[0].exp || ''; }
      }
      el.panel.hidden = false;
      el.panel.innerHTML = '<div class="inv-lots-bar"><button type="button" class="inv-lots-btn"><i class="fa-solid ' + (it.track === 'Serial' ? 'fa-barcode' : 'fa-layer-group') + '"></i><span></span></button><span class="inv-lots-sum"></span></div><div class="inv-lots-ed" hidden></div>';
      write(tr);
      (o.source ? o.source(tr, it) : available(it.id, mode === 'out' ? wh : '')).then(function (r) {
        if (tr._lots !== st || r.status !== 'success') return;
        st.known = r.known || []; st.avail = r.lots || [];
        if (mode === 'out' && !wh && !o.source) st.avail = null;
        editor(tr); write(tr);
      });
    }
    function refresh() { rows().forEach(setup); }
    container.addEventListener('click', function (e) {
      var tr = e.target.closest('tr'); while (tr && !tr._lots && tr.parentElement) tr = tr.parentElement.closest('tr');
      if (!tr || !tr._lots) return;
      var st = tr._lots, ed = tr.querySelector('.inv-lots-ed'), t = e.target;
      if (t.closest('.inv-lots-btn')) { ed.hidden = !ed.hidden; if (!ed.hidden) editor(tr); return; }
      if (t.matches('[data-add]')) { st.touched = true; st.rows.push({no: '', mfg: '', exp: '', q: ''}); editor(tr); }
      else if (t.matches('[data-del]')) { st.touched = true; st.rows.splice(+t.dataset.del, 1); editor(tr); }
      else if (t.matches('[data-gen]')) { var pre = ed.querySelector('[data-pre]').value, start = ed.querySelector('[data-start]').value || '1', w = start.length, n = parseInt(start, 10) || 1, out = []; for (var i = 0; i < qtyOf(tr); i++) out.push(pre + String(n + i).padStart(w, '0')); st.text = out.join('\n'); editor(tr); }
      else if (t.matches('[data-auto]')) { autoPick(st, qtyOf(tr)); editor(tr); }
      else if (t.matches('[data-clear]')) { st.pick = {}; editor(tr); }
      else return;
      write(tr);
    });
    function onEdit(e) {
      var t = e.target, tr = t.closest('tr'); while (tr && !tr._lots && tr.parentElement) tr = tr.parentElement.closest('tr');
      if (!t.closest('.inv-lots-ed')) { if (e.type === 'change' || /qty|counted/.test(t.name || '')) setTimeout(refresh, 0); return; }
      if (!tr || !tr._lots) return;
      var st = tr._lots;
      e.stopPropagation();
      if (t.dataset.k) { var r = st.rows[+t.closest('[data-i]').dataset.i]; r[t.dataset.k] = t.value; if (t.dataset.k === 'q') st.touched = true;
        if (t.dataset.k === 'no' && st.known) { var k = st.known.find(function (x) { return x.lot_no.toLowerCase() === t.value.trim().toLowerCase(); }); if (k) { r.exp = r.exp || k.expiry_date || ''; r.mfg = r.mfg || k.mfg_date || ''; var row = t.closest('[data-i]'); row.querySelector('[data-k=exp]').value = r.exp; row.querySelector('[data-k=mfg]').value = r.mfg; } } }
      else if (t.matches('[data-sn]')) st.text = t.value;
      else if (t.matches('[data-snexp]')) st.exp = t.value;
      else if (t.dataset.take) st.pick[t.dataset.take] = t.value;
      else if (t.dataset.lot) { if (t.checked) st.pick[t.dataset.lot] = 1; else delete st.pick[t.dataset.lot]; }
      else if (t.matches('[data-find]')) { var v = t.value.trim().toLowerCase(); tr.querySelectorAll('.sn-list label').forEach(function (l) { l.hidden = v && l.dataset.no.indexOf(v) < 0; });
        if (e.type === 'change' && v) { var hit = tr.querySelector('.sn-list label[data-no="' + v.replace(/"/g, '') + '"] input'); if (hit && !hit.checked) { hit.checked = true; st.pick[hit.dataset.lot] = 1; t.value = ''; tr.querySelectorAll('.sn-list label').forEach(function (l) { l.hidden = false; }); } } }
      write(tr);
    }
    container.addEventListener('input', onEdit, true);
    container.addEventListener('change', onEdit, true);
    container.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.closest('.inv-lots-ed') && !e.target.matches('textarea')) { e.preventDefault(); e.target.dispatchEvent(new Event('change', {bubbles: true})); } });
    function check() {
      var msg;
      rows().some(function (tr) {
        var st = tr._lots, q = qtyOf(tr);
        if (!st || !q) return false;
        var v = (tr.querySelector('input[data-lots-input]') || {}).value, list = v ? JSON.parse(v) : [], name = st.it.name;
        if (st.mode === 'in' && st.it.track === 'Serial') { if (list.length !== q) msg = name + ': enter ' + qty(q) + ' serial numbers (' + list.length + ' entered).'; else if (st.it.exp && !st.exp) msg = name + ': enter the expiry date.'; else { var seen = {}; list.some(function (x) { if (seen[x.no.toLowerCase()]) { msg = name + ': serial ' + x.no + ' is entered twice.'; return true; } seen[x.no.toLowerCase()] = 1; return false; }); } }
        else if (st.mode === 'in') { if (!list.length) { if (st.it.exp) msg = name + ': enter the batch number and expiry date.'; } else if (list.some(function (x) { return !x.no; })) msg = name + ': enter a batch number on every batch row.'; else if (st.it.exp && list.some(function (x) { return !x.exp; })) msg = name + ': enter the expiry date of every batch.'; else { var tq = list.reduce(function (a, x) { return a + x.q; }, 0); if (Math.abs(tq - q) > .0005) msg = name + ': the batches add up to ' + qty(tq) + ', not ' + qty(q) + '.'; } }
        else if (list.length) { var to = list.reduce(function (a, x) { return a + (x.q || 1); }, 0); if (Math.abs(to - q) > .0005) msg = name + ': ' + (st.it.track === 'Serial' ? 'choose ' + qty(q) + ' serials (' + to + ' chosen)' : 'the batches chosen add up to ' + qty(to) + ', not ' + qty(q)) + ', or clear them to pick automatically.'; }
        if (st.mode === 'in' && st.it.track === 'Serial' && !list.length && !msg) msg = name + ': enter the serial numbers.';
        if (msg) { var b = tr.querySelector('.inv-lots-btn'); if (b) { var ed = tr.querySelector('.inv-lots-ed'); ed.hidden = false; editor(tr); } }
        return !!msg;
      });
      return msg;
    }
    refresh();
    return {refresh: refresh, check: check, reset: function () { lotCache = {}; rows().forEach(function (tr) { tr._lots = null; }); refresh(); }};
  }
  function trace(lotId) {
    NPA.post('inv.lot.trace', {lot_id: lotId}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      var l = res.lot, serial = l.tracking === 'Serial', h = '<div class="npa-kv"><div><small>Item</small><b>' + NPA.esc(l.code + ' · ' + l.name) + '</b></div>' + (l.mfg_date ? '<div><small>Made</small><b>' + NPA.date(l.mfg_date) + '</b></div>' : '') + '<div><small>Expires</small><b class="' + (l.expiry_date && l.expiry_date < res.today ? 'bad' : '') + '">' + (l.expiry_date ? NPA.date(l.expiry_date) : '—') + '</b></div>' +
        '<div><small>Now</small><b>' + (res.where.length ? res.where.map(function (w) { return NPA.esc(w.name) + (serial ? '' : ' ' + qty(w.q) + ' ' + NPA.esc(l.uom)); }).join(', ') : 'Not in stock') + '</b></div></div>';
      h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Date</th><th>Document</th><th>Customer / supplier</th><th>Warehouse</th><th class="r">In</th><th class="r">Out</th>' + (serial ? '' : '<th class="r">Balance</th>') + '</tr></thead><tbody>';
      res.moves.forEach(function (m) { var q = Number(m.qty); h += '<tr><td class="num">' + NPA.date(m.move_date) + '</td><td><span class="npa-code">' + NPA.esc(m.source_no || '') + '</span><div class="muted" style="font-size:11.5px">' + NPA.esc(m.source_label) + '</div></td><td>' + NPA.esc(m.party || '') + '</td><td>' + NPA.esc(m.warehouse_name) + '</td><td class="r num">' + (q > 0 ? qty(q) : '') + '</td><td class="r num">' + (q < 0 ? qty(-q) : '') + '</td>' + (serial ? '' : '<td class="r num strong">' + qty(m.balance) + '</td>') + '</tr>'; });
      h += '</tbody></table></div>';
      NPA.openDialog(serial ? 'Serial number' : 'Batch', l.lot_no, res.moves.length + ' movement' + (res.moves.length === 1 ? '' : 's'), h);
    });
  }
  return {ledger: ledger, lines: lines, qty: qty, num: num, lots: lots, trace: trace, lotsText: function (t) { return t ? '<div class="muted" style="font-size:11.5px"><i class="fa-solid fa-barcode"></i> ' + NPA.esc(t) + '</div>' : ''; }};
}());
</script>
    <?php
}
