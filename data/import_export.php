<?php

declare(strict_types=1);

// Administration & Control: Data Import & Export (v14). Import: choose a list, drop a CSV (or paste from Excel), match
// the columns (guessed for you), check every row, then import all of them together. Export: any list as CSV, or all.

require_once __DIR__ . '/xfer_lib.php';

if (acc_page_start($pdo, 'import_export')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('import_export', 'Import &amp; <em>export</em>', 'Move data in and out with Excel.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $canImport = acc_allowed($pdo, 'data.import.run');
    $canExport = acc_allowed($pdo, 'data.export.run');
    $kinds = array_filter(xfer_import_kinds(), static fn ($k) => acc_allowed($pdo, $k[1]));
    $exports = array_filter(XFER_EXPORTS, static fn ($x) => acc_allowed($pdo, $x[1]));
    $warehouses = inv_warehouses($pdo, (int) $company['company_id'], true);
    $groups = array_values(array_map(static fn ($g) => $g['name'], acc_groups($pdo, (int) $company['company_id'])));
    $units = array_keys(array_change_key_case(array_flip(array_column(inv_uoms($pdo, (int) $company['company_id']), 'code')), CASE_UPPER));

    acc_hero('import_export', 'Import &amp; <em>export</em>',
        'Starting with NextPrime? Bring your customers, suppliers, ledgers and stock items in from Excel in one go. Need the data elsewhere? Take any list or all your documents out as files Excel opens.',
        $company, [], '');
    ?>
<style>
  .ix-drop{display:grid;place-items:center;gap:6px;padding:26px;border:2px dashed #c7cbff;border-radius:16px;background:#f8f9ff;text-align:center;cursor:pointer;transition:background .15s}
  .ix-drop.over{background:#eef0ff;border-color:#4338ca}.ix-drop i{font-size:26px;color:#4338ca}
  .ix-map{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:10px}
  .ix-map label{display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:3px}.ix-map label .req{color:#dc2626}
  .ix-map select{width:100%;height:34px;border:1px solid #e2e8f0;border-radius:9px;padding:0 6px;background:#fff}.ix-map small{color:#94a3b8;font-size:11px}
  .ix-map select.miss{border-color:#dc2626}
  .ix-prev{max-height:340px;overflow:auto;border:1px solid #eef0f6;border-radius:12px}.ix-prev table{border-collapse:collapse;width:100%;font-size:12px}
  .ix-prev th{position:sticky;top:0;background:#0d0f24;color:#fff;padding:6px 8px;text-align:left;white-space:nowrap}.ix-prev td{padding:5px 8px;border-bottom:1px solid #f1f5f9;white-space:nowrap}
  .ix-prev tr.bad td{background:#fef2f2}.ix-prev tr.bad td.msg{color:#b91c1c;font-weight:700;white-space:normal}
  .ix-steps{display:flex;gap:8px;margin-bottom:14px}.ix-steps span{padding:5px 12px;border-radius:999px;background:#f1f5f9;font-size:12px;font-weight:700;color:#64748b}.ix-steps span.on{background:#4338ca;color:#fff}
  .ix-ex{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:10px}
  .ix-ex a{display:flex;gap:10px;align-items:center;padding:12px;border-radius:14px;border:1px solid #e8eaf3;text-decoration:none;color:inherit;font-size:13px}.ix-ex a:hover{background:#f5f6ff}
  .ix-ex i{color:#10b981;font-size:18px}
  .dark .ix-drop{background:#12162b;border-color:#323a7a}.dark .ix-map select{background:#171b33;border-color:#232842;color:inherit}.dark .ix-ex a{border-color:#232842}
</style>

<?php if ($canImport && $kinds) : ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Import</h2><p>All rows are checked first and imported together: if one row is wrong, nothing is imported until it is fixed.</p></div></div>
  <div class="ix-steps" id="ixSteps"><span class="on">1 · Choose &amp; load</span><span>2 · Match columns</span><span>3 · Check &amp; import</span></div>
  <div class="npa-form" style="margin-bottom:12px">
    <div class="npa-field"><label>What are you importing?</label><select id="ixKind"><?php foreach ($kinds as $k => $d) : ?><option value="<?= e($k) ?>"><?= e($d[0]) ?></option><?php endforeach; ?></select></div>
    <div class="npa-field" id="ixWhBox" hidden><label>Opening stock goes into</label><select id="ixWh"><?= inv_warehouse_options($warehouses) ?></select></div>
    <div class="npa-field" style="display:flex;align-items:flex-end"><button class="npa-btn ghost sm" type="button" id="ixTemplate"><i class="fa-solid fa-file-arrow-down"></i> Download a template</button></div>
  </div>
  <div class="ix-drop" id="ixDrop" tabindex="0"><i class="fa-solid fa-file-csv"></i><b>Drop a CSV file here, or click to choose</b><span class="muted" style="font-size:12.5px">In Excel: File › Save As › CSV. Or copy the cells in Excel and paste them here (Ctrl+V).</span>
    <input type="file" id="ixFile" accept=".csv,.txt,text/csv" hidden></div>
  <div id="ixMapBox" hidden style="margin-top:16px">
    <h3 style="font-size:14px;margin:0 0 8px">Match your columns <span class="muted" style="font-weight:500;font-size:12.5px" id="ixInfo"></span></h3>
    <div class="ix-map" id="ixMap"></div>
    <h3 style="font-size:14px;margin:16px 0 8px">Preview</h3>
    <div class="ix-prev" id="ixPrev"></div>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:12px"><span id="ixState" style="font-size:13px"></span><span style="flex:1"></span>
      <button class="npa-btn ghost" type="button" id="ixCheck"><i class="fa-solid fa-list-check"></i> Check rows</button>
      <button class="npa-btn gold" type="button" id="ixGo" disabled><i class="fa-solid fa-file-import"></i> Import</button></div>
  </div>
</section>
<?php endif; ?>

<?php if ($canExport) : ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Export</h2><p>Files open in Excel. Documents are for the dates chosen; lists are as they are today.</p></div>
    <div class="npa-bar"><input type="date" id="exFrom" value="<?= e(acc_fy_start_for($company, date('Y-m-d'))) ?>"><input type="date" id="exTo" value="<?= e(date('Y-m-d')) ?>">
      <a class="npa-btn gold sm" id="exAll" href="#"><i class="fa-solid fa-file-zipper"></i> Everything (ZIP)</a></div></div>
  <div class="ix-ex"><?php foreach ($exports as $k => [$label, , $period]) : ?><a href="#" data-ex="<?= e($k) ?>"><i class="fa-solid fa-file-excel"></i><span><b><?= e($label) ?></b><?= $period ? '<br><small class="muted">for the dates above</small>' : '' ?></span></a><?php endforeach; ?></div>
</section>
<?php endif; ?>

<script>
(function () {
  var exUrl = 'data/export.php';
  function exLink(kind) { return exUrl + '?kind=' + kind + '&from=' + document.getElementById('exFrom').value + '&to=' + document.getElementById('exTo').value; }
  document.querySelectorAll('[data-ex]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); location.href = exLink(a.dataset.ex); }); });
  var all = document.getElementById('exAll'); if (all) all.addEventListener('click', function (e) { e.preventDefault(); location.href = exLink('all'); });

  var kindSel = document.getElementById('ixKind');
  if (!kindSel) return;
  var KINDS = <?= json_encode(array_map(static fn ($k) => ['label' => $k[0], 'fields' => array_map(static fn ($f) => ['label' => $f[0], 'req' => $f[1], 'help' => $f[2]], $k[2])], $kinds)) ?>;
  var GROUPS = <?= json_encode($groups) ?>, UNITS = <?= json_encode($units) ?>;
  // Other names people use for each column, so most sheets match by themselves.
  var SYN = {name: ['name', 'customer', 'customer name', 'supplier', 'supplier name', 'item', 'item name', 'ledger', 'ledger name', 'description', 'product'], contact_person: ['contact', 'contact name', 'contact person'], phone: ['phone', 'telephone', 'mobile', 'gsm', 'phone number'],
    email: ['email', 'e-mail', 'mail'], address: ['address', 'street'], city: ['city', 'town'], state: ['state', 'region'], tax_id: ['tin', 'tax id', 'tax number', 'vat number'], credit_limit: ['credit limit', 'limit'], credit_days: ['credit days', 'terms', 'days', 'payment terms'],
    opening_balance: ['opening', 'opening balance', 'balance', 'amount owed'], opening_type: ['dr/cr', 'dr cr', 'type', 'balance type'], bank_name: ['bank', 'bank name'], bank_account: ['account number', 'account no', 'nuban', 'account'], code: ['code', 'id', 'sku', 'item code', 'ledger code'],
    group: ['group', 'account group', 'under', 'type'], description: ['description', 'notes', 'remarks'], category: ['category', 'class', 'group'], unit: ['unit', 'uom', 'unit of measure'], purchase_price: ['purchase price', 'cost', 'cost price', 'buying price'], sale_price: ['sale price', 'price', 'selling price'],
    reorder_level: ['reorder', 'reorder level', 'min stock'], tracking: ['tracking', 'batch', 'serial'], opening_qty: ['opening qty', 'opening quantity', 'quantity', 'qty', 'stock']};
  var src = {head: [], rows: []}, map = {}, checked = false;
  function norm(s) { return String(s || '').toLowerCase().replace(/[^a-z0-9/]+/g, ' ').trim(); }
  // CSV / pasted Excel: detects tab, semicolon or comma; handles quotes and line breaks inside quotes.
  function parse(text) {
    text = text.replace(/^﻿/, '');
    var first = text.split(/\r?\n/)[0], d = first.indexOf('\t') > -1 ? '\t' : (first.split(';').length > first.split(',').length ? ';' : ',');
    var rows = [], row = [], cell = '', q = false;
    for (var i = 0; i < text.length; i++) {
      var c = text[i];
      if (q) { if (c === '"') { if (text[i + 1] === '"') { cell += '"'; i++; } else q = false; } else cell += c; continue; }
      if (c === '"' && cell === '') q = true; else if (c === d) { row.push(cell); cell = ''; } else if (c === '\n' || c === '\r') { if (c === '\r' && text[i + 1] === '\n') i++; row.push(cell); rows.push(row); row = []; cell = ''; } else cell += c;
    }
    if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
    rows = rows.filter(function (r) { return r.some(function (c) { return String(c).trim() !== ''; }); });
    return {head: (rows.shift() || []).map(function (h) { return String(h).trim(); }), rows: rows};
  }
  function step(n) { document.querySelectorAll('#ixSteps span').forEach(function (s, i) { s.classList.toggle('on', i === n - 1); }); }
  function fields() { return KINDS[kindSel.value].fields; }
  function guess() {
    map = {}; var used = {};
    Object.keys(fields()).forEach(function (k) {
      var want = [norm(fields()[k].label), norm(k.replace(/_/g, ' '))].concat((SYN[k] || []).map(norm));
      var hit = src.head.findIndex(function (h, i) { return !used[i] && want.indexOf(norm(h)) > -1; });
      if (hit > -1) { map[k] = hit; used[hit] = 1; }
    });
  }
  function mapped() {
    return src.rows.map(function (r) { var o = {}; Object.keys(fields()).forEach(function (k) { if (map[k] !== undefined && map[k] > -1) o[k] = (r[map[k]] || '').trim(); }); return o; });
  }
  function drawMap() {
    var f = fields();
    document.getElementById('ixMap').innerHTML = Object.keys(f).map(function (k) {
      return '<div><label>' + NPA.esc(f[k].label) + (f[k].req ? ' <span class="req">*</span>' : '') + '</label><select data-f="' + k + '" class="' + (f[k].req && !(map[k] > -1) ? 'miss' : '') + '"><option value="-1">(not in the file)</option>' +
        src.head.map(function (h, i) { return '<option value="' + i + '"' + (map[k] === i ? ' selected' : '') + '>' + NPA.esc(h || 'Column ' + (i + 1)) + '</option>'; }).join('') + '</select>' + (f[k].help ? '<small>' + NPA.esc(f[k].help) + '</small>' : '') + '</div>';
    }).join('');
    document.getElementById('ixInfo').textContent = '· ' + src.rows.length + ' row' + (src.rows.length === 1 ? '' : 's') + ', ' + src.head.length + ' columns found';
  }
  function drawPrev(errors) {
    var f = fields(), keys = Object.keys(f).filter(function (k) { return map[k] > -1; }), rows = mapped(), bad = {};
    (errors || []).forEach(function (e) { bad[e[0]] = (bad[e[0]] ? bad[e[0]] + '; ' : '') + e[1]; });
    var show = errors && errors.length ? rows.map(function (r, i) { return [r, i]; }).filter(function (x) { return bad[x[1] + 1]; }).concat(rows.slice(0, 30).map(function (r, i) { return [r, i]; }).filter(function (x) { return !bad[x[1] + 1]; })) : rows.slice(0, 50).map(function (r, i) { return [r, i]; });
    document.getElementById('ixPrev').innerHTML = '<table><thead><tr><th>Row</th>' + keys.map(function (k) { return '<th>' + NPA.esc(f[k].label) + '</th>'; }).join('') + (errors ? '<th>Check</th>' : '') + '</tr></thead><tbody>' +
      show.map(function (x) { var r = x[0], n = x[1] + 1; return '<tr class="' + (bad[n] ? 'bad' : '') + '"><td class="muted">' + n + '</td>' + keys.map(function (k) { return '<td>' + NPA.esc(r[k] || '') + '</td>'; }).join('') + (errors ? '<td class="msg">' + (bad[n] ? NPA.esc(bad[n]) : '<span style="color:#047857">OK</span>') + '</td>' : '') + '</tr>'; }).join('') + '</tbody></table>';
  }
  function load(text) {
    src = parse(text); checked = false; document.getElementById('ixGo').disabled = true;
    if (!src.head.length || !src.rows.length) return NPA.alert('warning', 'Nothing to import', 'The file needs a heading row and at least one row of data.');
    if (src.rows.length > 2000) return NPA.alert('warning', 'Too many rows', 'Import at most 2,000 rows at a time; split the file.');
    guess(); drawMap(); drawPrev(); document.getElementById('ixMapBox').hidden = false; step(2);
    document.getElementById('ixState').textContent = 'Check the matches above, then press Check rows.';
  }
  function req() { var miss = Object.keys(fields()).filter(function (k) { return fields()[k].req && !(map[k] > -1); }); return miss.map(function (k) { return fields()[k].label; }); }
  function send(dry) {
    var miss = req(); if (miss.length) return NPA.alert('warning', 'Match the required columns', 'Choose the column for: ' + miss.join(', ') + '.');
    var btn = document.getElementById(dry ? 'ixCheck' : 'ixGo'); btn.disabled = true;
    document.getElementById('ixState').innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> ' + (dry ? 'Checking ' : 'Importing ') + src.rows.length + ' rows…';
    NPA.post('xfer.import', {kind: kindSel.value, rows: JSON.stringify(mapped()), dry_run: dry ? '1' : '0', warehouse_id: document.getElementById('ixWh').value}).then(function (res) {
      btn.disabled = false;
      if (res.status !== 'success') { document.getElementById('ixState').textContent = ''; return NPA.alert('error', 'Not imported', res.message); }
      drawPrev(res.errors); step(3);
      document.getElementById('ixState').innerHTML = res.errors.length ? '<span style="color:#b91c1c"><i class="fa-solid fa-triangle-exclamation"></i> ' + NPA.esc(res.message) + ' Fix them in the file and load it again.</span>' : '<span style="color:#047857"><i class="fa-solid fa-circle-check"></i> ' + NPA.esc(res.message) + '</span>';
      checked = dry && !res.errors.length; document.getElementById('ixGo').disabled = !checked;
      if (!dry && !res.errors.length) { NPA.alert('success', 'Imported', res.message); NPA.chime && NPA.chime(); document.getElementById('ixMapBox').hidden = true; step(1); }
    });
  }
  function readFile(f) { if (!f) return; var r = new FileReader(); r.onload = function () { load(String(r.result)); }; r.readAsText(f); }
  var drop = document.getElementById('ixDrop'), file = document.getElementById('ixFile');
  drop.addEventListener('click', function () { file.click(); });
  file.addEventListener('change', function () { readFile(file.files[0]); file.value = ''; });
  ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
  drop.addEventListener('drop', function (e) { readFile(e.dataTransfer.files[0]); });
  document.addEventListener('paste', function (e) { if (!document.getElementById('ixDrop') || !document.getElementById('ixDrop').isConnected || (e.target && e.target.closest && e.target.closest('input,textarea,select'))) return; var t = (e.clipboardData || window.clipboardData).getData('text'); if (t && t.indexOf('\n') > -1) { e.preventDefault(); load(t); } });
  document.getElementById('ixMap').addEventListener('change', function (e) { var s = e.target.closest('[data-f]'); if (!s) return; map[s.dataset.f] = +s.value; s.classList.toggle('miss', fields()[s.dataset.f].req && +s.value < 0); checked = false; document.getElementById('ixGo').disabled = true; drawPrev(); step(2); });
  document.getElementById('ixCheck').addEventListener('click', function () { send(true); });
  document.getElementById('ixGo').addEventListener('click', function () { if (!checked) return; NPA.confirm('Import ' + src.rows.length + ' ' + KINDS[kindSel.value].label.toLowerCase() + '?', 'They are added all together and the import is written to the edit log.', 'Import').then(function (ok) { if (ok) send(false); }); });
  function kindUi() { document.getElementById('ixWhBox').hidden = kindSel.value !== 'items'; if (src.rows.length) { guess(); drawMap(); drawPrev(); checked = false; document.getElementById('ixGo').disabled = true; } }
  kindSel.addEventListener('change', kindUi);
  document.getElementById('ixTemplate').addEventListener('click', function () {
    var f = fields(), keys = Object.keys(f), ex = {customers: ['Musa Stores', '', 'Musa Bello', '08031234567', 'musa@example.com', '12 Bompai Road', 'Kano', 'Kano', '12345678-0001', '500000', '30', '25000', 'Dr'],
      suppliers: ['Dangote Foods', '', 'Sales desk', '08051234567', 'sales@example.com', 'Ikeja', 'Lagos', 'Lagos', '87654321-0001', 'GTBank', '0123456789', '30', '0', 'Cr'],
      ledgers: ['Generator Fuel', '', GROUPS.indexOf('Indirect Expenses') > -1 ? 'Indirect Expenses' : GROUPS[0], '0', 'Dr', 'Diesel for the office generator'], items: ['Rice 50kg', '', 'Food', UNITS[0] || 'NOS', '20000', '25000', '10', 'None', '40']}[kindSel.value] || [];
    var rows = [keys.map(function (k) { return f[k].label; }), ex];
    var csv = '﻿' + rows.map(function (r) { return r.map(function (c) { c = String(c == null ? '' : c); return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(','); }).join('\r\n');
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([csv], {type: 'text/csv'})); a.download = 'import-' + kindSel.value + '-template.csv'; a.click();
  });
  kindUi();
}());
</script>
    <?php
    acc_end();
}
