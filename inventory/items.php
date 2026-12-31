<?php

declare(strict_types=1);

// Inventory step 1: Stock Items. Items with their unit, prices, reorder level and opening stock per warehouse.
// Item, unit and opening-stock forms open in SweetAlert modals (NPA.modal). Edits need inventory.items.manage.

require_once __DIR__ . '/inv_lib.php';
require_once __DIR__ . '/inv_ui.php';

if (acc_page_start($pdo, 'items')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('items', 'Stock <em>items</em>', 'The goods you buy, keep and sell.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canManage = acc_allowed($pdo, 'inventory.items.manage');
    $items = inv_items($pdo, $cid);
    $uoms = inv_uoms($pdo, $cid);
    $warehouses = inv_warehouses($pdo, $cid, true);
    $matrix = inv_qty_matrix($pdo, $cid);
    $openingRows = $pdo->prepare("SELECT item_id, warehouse_id, SUM(qty) q, MAX(rate) r FROM np_stock_move WHERE company_id = ? AND source_type = 'Opening' GROUP BY item_id, warehouse_id");
    $openingRows->execute([$cid]);
    $opening = [];
    foreach ($openingRows->fetchAll() as $o) {
        $opening[(int) $o['item_id']][(int) $o['warehouse_id']] = ['qty' => (float) $o['q'], 'rate' => (float) $o['r'], 'lots' => []];
    }
    // Batch / serial numbers of the opening stock (v11), so editing it starts from what was entered.
    $openingLots = $pdo->prepare("SELECT m.item_id, m.warehouse_id, l.lot_no, l.mfg_date, l.expiry_date, ml.qty FROM np_stock_move m JOIN np_stock_move_lot ml ON ml.move_id = m.move_id JOIN np_lot l ON l.lot_id = ml.lot_id WHERE m.company_id = ? AND m.source_type = 'Opening' ORDER BY ml.id");
    $openingLots->execute([$cid]);
    foreach ($openingLots->fetchAll() as $o) {
        $opening[(int) $o['item_id']][(int) $o['warehouse_id']]['lots'][] = ['no' => $o['lot_no'], 'mfg' => $o['mfg_date'], 'exp' => $o['expiry_date'], 'q' => (float) $o['qty']];
    }
    $tracked = count(array_filter($items, static fn ($i) => $i['tracking'] !== 'None'));
    $value = array_sum(array_column($items, 'value'));
    $low = count(array_filter($items, static fn ($i) => (int) $i['is_active'] === 1 && $i['below_reorder']));
    $categories = array_values(array_unique(array_filter(array_column($items, 'category'))));
    sort($categories);

    inv_assets();
    acc_hero('items', 'Stock <em>items</em>',
        'Every product you buy, keep and sell: its unit, prices and reorder level. Opening stock is entered per warehouse; after that, goods receipts, sales, transfers and counts move it.',
        $company,
        [
            ['icon' => 'fa-boxes-stacked', 'label' => 'Items', 'value' => (string) count($items), 'note' => count(array_filter($items, static fn ($i) => (int) $i['is_active'] === 1)) . ' active'],
            ['icon' => 'fa-coins', 'label' => 'Stock value', 'value' => acc_money($value, $sym), 'note' => 'At weighted average cost'],
            ['icon' => 'fa-triangle-exclamation', 'label' => 'Below reorder level', 'value' => (string) $low, 'tone' => $low ? 'bad' : 'good'],
            ['icon' => 'fa-barcode', 'label' => 'Batch / serial tracked', 'value' => (string) $tracked, 'note' => count($uoms) . ' units: ' . implode(', ', array_slice(array_column($uoms, 'code'), 0, 4))],
        ],
        $canManage ? '<button class="npa-btn ghost" type="button" id="invBulkNew" title="Type or paste many items at once"><i class="fa-solid fa-table-cells"></i> Add many</button> <button class="npa-btn gold" type="button" data-item-new><i class="fa-solid fa-plus"></i> New item</button>' : ''
    );
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Stock items</h2><p>On hand is across all warehouses. Value = quantity x weighted average cost.</p></div>
    <div class="npa-bar"><div class="npa-toolbar"><input type="search" id="invItemSearch" placeholder="Search code, name, category...">
      <?php if ($categories) : ?><select id="invItemCat"><option value="">All categories</option><?php foreach ($categories as $cat) : ?><option><?= e($cat) ?></option><?php endforeach; ?></select><?php endif; ?></div>
      <?php if ($canManage) : ?><button class="npa-btn ghost sm" type="button" id="invUomNew"><i class="fa-solid fa-ruler"></i> Units</button><?php endif; ?></div></div>
  <?php if (!$items) : ?>
    <div class="npa-empty"><i class="fa-solid fa-boxes-stacked"></i><b>No stock items yet</b><span>Add the goods you buy and sell. Example: "Cement 50kg", counted in bags (NOS).</span>
      <?php if ($canManage) : ?><span class="muted" style="margin-top:4px">Use the <b>New item</b> button at the top of the page.</span><?php endif; ?></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="invItemTable">
    <thead><tr><th>Item</th><th>Unit</th><th class="r">On hand</th><th class="r">Avg cost</th><th class="r">Value</th><th class="r">Sale price</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $i) :
        $active = (int) $i['is_active'] === 1;
        $chip = $i['qty'] <= 0 ? 'out' : ($i['below_reorder'] ? 'low' : 'ok');
        $payload = e(json_encode(array_intersect_key($i, array_flip(['item_id', 'code', 'name', 'description', 'category', 'uom_id', 'sale_price', 'purchase_price', 'reorder_level', 'tracking', 'track_expiry', 'expiry_warn_days']))));
        $open = e(json_encode(['item_id' => (int) $i['item_id'], 'name' => $i['name'], 'uom' => $i['uom_code'], 'dec' => (int) $i['decimals'], 'cost' => (float) $i['purchase_price'], 'track' => $i['tracking'], 'exp' => (int) $i['track_expiry'], 'opening' => $opening[(int) $i['item_id']] ?? (object) []])); ?>
      <tr data-cat="<?= e((string) $i['category']) ?>"<?= $active ? '' : ' style="opacity:.55"' ?>>
        <td><span class="npa-code"><?= e($i['code']) ?></span> <b><?= e($i['name']) ?></b><?= $i['tracking'] !== 'None' ? ' <span class="npa-badge info" title="' . e(INV_TRACKING[$i['tracking']] . ((int) $i['track_expiry'] ? ', with expiry dates' : '')) . '"><i class="fa-solid ' . ($i['tracking'] === 'Serial' ? 'fa-barcode' : 'fa-layer-group') . '"></i> ' . e($i['tracking']) . ((int) $i['track_expiry'] ? ' · expiry' : '') . '</span>' : '' ?><?= $active ? '' : ' <span class="npa-badge warn">Inactive</span>' ?>
          <div class="muted" style="font-size:12px"><?= e((string) ($i['category'] ?: 'No category')) ?><?php
            $parts = [];
            foreach ($matrix[(int) $i['item_id']] ?? [] as $whId => $q) {
                if (abs($q) > 0.0005 && isset($warehouses[$whId])) $parts[] = e($warehouses[$whId]['name']) . ' ' . inv_qty($q);
            }
            echo $parts ? ' · ' . implode(', ', $parts) : ''; ?></div></td>
        <td><?= e($i['uom_code']) ?></td>
        <td class="r num"><span class="inv-chip <?= $chip ?>"><?= inv_qty($i['qty']) ?></span><?= (float) $i['reorder_level'] > 0 ? '<div class="muted" style="font-size:11.5px">Reorder at ' . inv_qty($i['reorder_level']) . '</div>' : '' ?></td>
        <td class="r num"><?= e(acc_money($i['avg_cost'], $sym)) ?></td>
        <td class="r num strong"><?= e(acc_money($i['value'], $sym)) ?></td>
        <td class="r num"><?= e(acc_money($i['sale_price'], $sym)) ?></td>
        <td><div class="npa-row-actions">
          <button class="npa-btn ghost sm icon" type="button" title="Stock movements" data-ledger="<?= (int) $i['item_id'] ?>"><i class="fa-solid fa-list-ul"></i></button>
          <?php if ($i['tracking'] !== 'None') : ?><button class="npa-btn ghost sm icon" type="button" title="Batches &amp; serial numbers" data-lots-of="<?= (int) $i['item_id'] ?>"><i class="fa-solid fa-barcode"></i></button><?php endif; ?>
          <?php if ($canManage) : ?>
          <button class="npa-btn ghost sm icon" type="button" title="Opening stock" data-opening="<?= $open ?>"><i class="fa-solid fa-box-open"></i></button>
          <button class="npa-btn ghost sm icon" type="button" title="Edit" data-edit="<?= $payload ?>"><i class="fa-solid fa-pen"></i></button>
          <button class="npa-btn ghost sm icon" type="button" title="<?= $active ? 'Deactivate' : 'Activate' ?>" data-toggle="<?= (int) $i['item_id'] ?>"><i class="fa-solid <?= $active ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php if ($canManage) : ?>
<div id="invItemWrap" hidden>
  <p class="npa-modal-sub" id="invItemSub">Leave the code blank and the next number (IT-00001...) is given.</p>
  <form id="invItemForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="item_id" value="0">
    <div class="npa-field full"><label>Item name <span class="req">*</span></label><input name="name" maxlength="150" required placeholder="e.g. Cement 50kg"></div>
    <div class="npa-field"><label>Code</label><input name="code" maxlength="30" placeholder="Automatic"></div>
    <div class="npa-field"><label>Category</label><select name="category" id="invCatSel"><option value="">No category</option><?php foreach ($categories as $cat) : ?><option value="<?= e($cat) ?>"><?= e($cat) ?></option><?php endforeach; ?><option value="__new">+ New category…</option></select>
      <input name="category_new" id="invCatNew" maxlength="80" placeholder="Type the new category, e.g. Paints" style="margin-top:8px" hidden></div>
    <div class="npa-field"><label>Unit <span class="req">*</span></label><select name="uom_id" required><?php foreach ($uoms as $u) : ?><option value="<?= (int) $u['uom_id'] ?>"<?= $u['code'] === 'NOS' ? ' selected' : '' ?>><?= e($u['code'] . ' · ' . $u['name']) ?></option><?php endforeach; ?></select><small>How it is counted. Cannot change after stock moves.</small></div>
    <div class="npa-field"><label>Reorder level</label><input name="reorder_level" class="right" inputmode="decimal" value="0"><small>Flag the item when stock falls below this.</small></div>
    <div class="npa-field"><label>Purchase price</label><input name="purchase_price" data-money class="right" inputmode="decimal" value="0.00"><small>Default on purchase orders.</small></div>
    <div class="npa-field"><label>Sale price</label><input name="sale_price" data-money class="right" inputmode="decimal" value="0.00"><small>Default on sales invoices.</small></div>
    <div class="npa-field full"><label>Description</label><input name="description" maxlength="255"></div>
    <div class="npa-field"><label>Batch / serial tracking</label><select name="tracking" id="invTrack"><?php foreach (INV_TRACKING as $k => $label) : ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?></select><small id="invTrackHelp">Batch: medicines, food, paint, cement lots. Serial: phones, machines, anything with its own number.</small></div>
    <div class="npa-field" id="invExpBox" hidden><label>Expiry dates</label><label class="npa-check" style="display:flex;align-items:center;gap:8px;font-weight:600"><input type="checkbox" name="track_expiry" value="1" style="width:auto"> Record an expiry date for every batch</label>
      <div style="display:flex;align-items:center;gap:8px;margin-top:8px"><span class="muted" style="font-size:12.5px">Warn</span><input name="expiry_warn_days" class="right" inputmode="numeric" value="30" style="width:80px"><span class="muted" style="font-size:12.5px">days before expiry</span></div></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-plus"></i> Add item</button></div>
  </form>
</div>

<div id="invBulkWrap" hidden>
  <p class="npa-modal-sub">Type the items below, or copy rows from Excel (Name, Code, Category, Unit, Purchase price, Sale price, Reorder level, Opening qty, Tracking) and paste into the first cell. Leave the code blank for the next number. Tracking is None, Batch or Serial; batch items' opening stock goes into a batch called OPENING, and serial items get their opening stock (with the serial numbers) from the item afterwards.</p>
  <form id="invBulkForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-table-wrap" style="max-height:52vh;overflow:auto"><table class="npa-table npa-lines" id="invBulkTable"><thead><tr><th>#</th><th style="min-width:200px">Name *</th><th style="width:110px">Code</th><th style="width:150px">Category</th><th style="width:100px">Unit *</th><th class="r" style="width:120px">Purchase price</th><th class="r" style="width:120px">Sale price</th><th class="r" style="width:90px">Reorder</th><th class="r" style="width:100px">Opening qty</th><th style="width:105px">Tracking</th><th style="width:36px"></th></tr></thead><tbody></tbody></table></div>
    <datalist id="invBulkCats"><?php foreach ($categories as $cat) : ?><option value="<?= e($cat) ?>"><?php endforeach; ?></datalist>
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:10px">
      <button class="npa-btn ghost sm" type="button" id="invBulkAdd"><i class="fa-solid fa-plus"></i> 5 more rows</button>
      <span class="muted" style="font-size:12.5px">Opening stock goes into</span>
      <select name="warehouse_id" style="width:auto;height:36px"><?= inv_warehouse_options($warehouses) ?></select>
      <span style="flex:1"></span><span id="invBulkState" style="font-size:13px"></span>
      <button class="npa-btn gold" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save all</button>
    </div>
  </form>
</div>

<div id="invOpenWrap" hidden>
  <p class="npa-modal-sub" id="invOpenSub">Stock you already had on the day the books begin (<?= e(acc_date($company['books_begin'])) ?>).</p>
  <form id="invOpenForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="item_id" value="0">
    <div class="npa-field full"><label>Warehouse <span class="req">*</span></label><select name="warehouse_id" required><?= inv_warehouse_options($warehouses) ?></select></div>
    <div class="npa-field"><label>Quantity <span class="req">*</span></label><input name="qty" class="right" inputmode="decimal" required><small id="invOpenUom">&nbsp;</small></div>
    <div class="npa-field"><label>Cost per unit <span class="req">*</span></label><input name="rate" data-money class="right" inputmode="decimal" required></div>
    <div class="full" id="invOpenLotsBox" hidden><label style="font-size:12.5px;font-weight:700">Batch / serial numbers</label><table style="width:100%"><tbody id="invOpenLots"><tr><td></td></tr></tbody></table></div>
    <div class="full npa-note"><i class="fa-solid fa-circle-info"></i><span>Saving replaces the opening stock of this item in this warehouse. Enter 0 to remove it.</span></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-box-open"></i> Save opening stock</button></div>
  </form>
</div>

<div id="invUomWrap" hidden>
  <p class="npa-modal-sub">Units the company counts stock in. Decimals: 0 for whole units (bags, pieces), up to 3 for weights.</p>
  <div class="npa-table-wrap" style="margin-bottom:14px"><table class="npa-table"><thead><tr><th>Code</th><th>Name</th><th class="r">Decimals</th></tr></thead><tbody>
    <?php foreach ($uoms as $u) : ?><tr><td><span class="npa-code"><?= e($u['code']) ?></span></td><td><?= e($u['name']) ?></td><td class="r"><?= (int) $u['decimals'] ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <form id="invUomForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-field"><label>Code <span class="req">*</span></label><input name="code" maxlength="15" required placeholder="e.g. CTN"></div>
    <div class="npa-field"><label>Name <span class="req">*</span></label><input name="name" maxlength="60" required placeholder="e.g. Cartons"></div>
    <div class="npa-field"><label>Decimals</label><select name="decimals"><option>0</option><option>1</option><option>2</option><option>3</option></select></div>
    <div class="npa-field" style="display:flex;align-items:flex-end;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-plus"></i> Add unit</button></div>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  var page = 'inventory/items.php';
  var table = document.getElementById('invItemTable');
  if (table) {
    var search = document.getElementById('invItemSearch'), cat = document.getElementById('invItemCat');
    var apply = function () {
      var q = search.value.trim().toLowerCase(), c = cat ? cat.value : '';
      table.querySelectorAll('tbody tr').forEach(function (tr) { tr.style.display = (!q || tr.textContent.toLowerCase().indexOf(q) > -1) && (!c || tr.dataset.cat === c) ? '' : 'none'; });
    };
    search.addEventListener('input', apply); if (cat) cat.addEventListener('change', apply);
  }
  document.querySelectorAll('[data-ledger]').forEach(function (b) { b.addEventListener('click', function () { INV.ledger(b.dataset.ledger); }); });
  document.querySelectorAll('[data-lots-of]').forEach(function (b) { b.addEventListener('click', function () { NPA.reload('inventory/lots.php', {item: b.dataset.lotsOf}); }); });

  var form = document.getElementById('invItemForm');
  if (!form) return;
  var submit = form.querySelector('[type=submit]');
  // Category: a dropdown of the categories in use; "+ New category…" opens a box for a new one.
  var catSel = document.getElementById('invCatSel'), catNew = document.getElementById('invCatNew');
  catSel.addEventListener('change', function () { catNew.hidden = catSel.value !== '__new'; if (!catNew.hidden) catNew.focus(); });
  // Tracking (v11): expiry options only for batch / serial items; a serial item needs a whole-number unit.
  var trackSel = document.getElementById('invTrack'), expBox = document.getElementById('invExpBox'), uomDec = <?= json_encode((object) array_map(static fn ($u) => (int) $u['decimals'], $uoms)) ?>;
  function trackUi() { expBox.hidden = trackSel.value === 'None'; }
  trackSel.addEventListener('change', trackUi);
  NPA.bindForm(form, 'inv.item.save', page, {
    sound: function () { return Number(form.item_id.value) === 0; },
    validate: function () {
      if (catSel.value === '__new' && !catNew.value.trim()) return 'Type the new category, or choose one from the list.';
      if (trackSel.value === 'Serial' && uomDec[form.uom_id.value] > 0) return 'An item tracked by serial number is counted in whole units: choose a unit without decimals (e.g. NOS).';
    },
    extend: function (d) { if (catSel.value === '__new') d.set('category', catNew.value.trim()); d.delete('category_new'); }
  });
  function setCategory(v) {
    if (v && !Array.from(catSel.options).some(function (o) { return o.value === v; })) { var o = document.createElement('option'); o.value = o.textContent = v; catSel.insertBefore(o, catSel.lastElementChild); }
    catSel.value = v || ''; catNew.hidden = true; catNew.value = '';
  }
  function resetForm() {
    form.reset(); form.item_id.value = 0; setCategory(''); trackUi();
    document.getElementById('invItemSub').textContent = 'Leave the code blank and the next number (IT-00001...) is given.';
    submit.innerHTML = '<i class="fa-solid fa-plus"></i> Add item';
  }
  document.querySelectorAll('[data-item-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('invItemWrap', {title: 'New stock item', width: 720, onClose: resetForm}); }); });
  document.querySelectorAll('[data-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = JSON.parse(b.dataset.edit); resetForm();
      Object.keys(i).forEach(function (k) { if (form[k] && k !== 'category' && k !== 'track_expiry') form[k].value = i[k] == null ? '' : i[k]; });
      form.track_expiry.checked = Number(i.track_expiry) === 1; trackUi();
      setCategory(i.category || '');
      form.sale_price.value = NPA.moneyText(Number(i.sale_price).toFixed(2), true); form.purchase_price.value = NPA.moneyText(Number(i.purchase_price).toFixed(2), true);
      form.reorder_level.value = INV.qty(i.reorder_level);
      document.getElementById('invItemSub').textContent = 'Changes apply to new documents; posted ones keep their prices.';
      submit.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save item';
      NPA.modal('invItemWrap', {title: 'Edit ' + i.name, width: 720, onClose: resetForm});
    });
  });
  document.querySelectorAll('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.act('inv.item.toggle', {item_id: b.dataset.toggle}, {title: 'Change this item?', text: 'Inactive items stay in reports but cannot be used on new documents.', button: 'Yes, change', page: page, sound: false, doneTitle: 'Updated'}); });
  });

  // Add many items: a sheet you can type into or paste Excel rows into; rows are checked as you type.
  var bulkForm = document.getElementById('invBulkForm'), bulkBody = bulkForm.querySelector('tbody'), cols = ['b_name', 'b_code', 'b_category', 'b_uom', 'b_cost', 'b_sale', 'b_reorder', 'b_qty', 'b_track'];
  var uomOpts = <?= json_encode(array_values(array_map(static fn ($u) => [(int) $u['uom_id'], $u['code']], $uoms))) ?>, known = <?= json_encode(array_values(array_map(static fn ($i) => mb_strtolower($i['name']), $items))) ?>;
  function bulkRow() {
    var tr = document.createElement('tr'), n = bulkBody.children.length + 1;
    tr.innerHTML = '<td class="muted num">' + n + '</td><td><input name="b_name[]" maxlength="150"></td><td><input name="b_code[]" maxlength="30" placeholder="Auto"></td><td><input name="b_category[]" maxlength="80" list="invBulkCats"></td>' +
      '<td><select name="b_uom[]">' + uomOpts.map(function (u) { return '<option value="' + u[1] + '"' + (u[1] === 'NOS' ? ' selected' : '') + '>' + u[1] + '</option>'; }).join('') + '</select></td>' +
      '<td><input name="b_cost[]" data-money class="right" inputmode="decimal"></td><td><input name="b_sale[]" data-money class="right" inputmode="decimal"></td><td><input name="b_reorder[]" class="right" inputmode="decimal"></td><td><input name="b_qty[]" class="right" inputmode="decimal"></td>' +
      '<td><select name="b_track[]"><option value="None">None</option><option value="Batch">Batch</option><option value="Serial">Serial</option></select></td>' +
      '<td><button type="button" class="rm" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>';
    tr.querySelector('.rm').addEventListener('click', function () { tr.remove(); renumber(); check(); });
    bulkBody.appendChild(tr); return tr;
  }
  function renumber() { Array.from(bulkBody.children).forEach(function (tr, i) { tr.firstElementChild.textContent = i + 1; }); }
  function check() {
    var names = {}, filled = 0, bad = 0;
    Array.from(bulkBody.children).forEach(function (tr) {
      var nm = tr.querySelector('[name="b_name[]"]'), v = nm.value.trim().toLowerCase(), qty = Number((tr.querySelector('[name="b_qty[]"]').value || '').replace(/,/g, '')), cost = Number((tr.querySelector('[name="b_cost[]"]').value || '').replace(/,/g, ''));
      var err = '';
      if (!v) { if (Array.from(tr.querySelectorAll('input')).some(function (i) { return i.value.trim(); })) err = 'Enter the name'; }
      else if (known.indexOf(v) > -1) err = 'Already exists';
      else if (names[v]) err = 'Twice on the sheet';
      else if (qty > 0 && !(cost > 0)) err = 'Opening stock needs a purchase price';
      else if (qty > 0 && tr.querySelector('[name="b_track[]"]').value === 'Serial') err = 'Serial items: add their opening stock (with the serial numbers) from the item afterwards';
      if (v) { names[v] = true; filled++; }
      nm.style.borderColor = err ? '#dc2626' : ''; nm.title = err; if (err) bad++;
    });
    document.getElementById('invBulkState').innerHTML = bad ? '<span style="color:#dc2626"><i class="fa-solid fa-triangle-exclamation"></i> ' + bad + ' row' + (bad === 1 ? '' : 's') + ' to fix (hover the red names)</span>' : (filled ? '<span style="color:#047857"><i class="fa-solid fa-circle-check"></i> ' + filled + ' item' + (filled === 1 ? '' : 's') + ' ready</span>' : '');
    return {bad: bad, filled: filled};
  }
  bulkForm.addEventListener('input', check); bulkForm.addEventListener('change', check);
  // Paste from Excel: tab-separated rows fill the sheet from the cell you paste into.
  bulkBody.addEventListener('paste', function (e) {
    var text = (e.clipboardData || window.clipboardData).getData('text');
    if (!text || (text.indexOf('\t') < 0 && text.indexOf('\n') < 0)) return;
    e.preventDefault();
    var startTr = e.target.closest('tr'), startCol = Array.from(startTr.querySelectorAll('input,select')).indexOf(e.target), trs = Array.from(bulkBody.children), r = trs.indexOf(startTr);
    text.replace(/\r/g, '').split('\n').filter(function (l) { return l.trim() !== ''; }).forEach(function (line) {
      var tr = bulkBody.children[r] || bulkRow(), fields = tr.querySelectorAll('input,select');
      line.split('\t').forEach(function (val, c) {
        var el = fields[startCol + c]; if (!el) return; val = val.trim();
        if (el.tagName === 'SELECT') { var m = Array.from(el.options).find(function (o) { return o.value.toUpperCase() === val.toUpperCase(); }); if (m) el.value = m.value; } else el.value = val;
      });
      r++;
    });
    renumber(); NPA.formatMoneyIn(bulkBody); check();
  });
  document.getElementById('invBulkAdd').addEventListener('click', function () { for (var i = 0; i < 5; i++) bulkRow(); });
  NPA.bindForm(bulkForm, 'inv.item.bulk', page, {sound: true, successTitle: 'Items added', validate: function () { var c = check(); if (c.bad) return 'Fix the rows marked in red first.'; if (!c.filled) return 'Fill in at least one row.'; }});
  document.getElementById('invBulkNew').addEventListener('click', function () { bulkBody.innerHTML = ''; for (var i = 0; i < 8; i++) bulkRow(); check(); NPA.modal('invBulkWrap', {title: 'Add many stock items', width: 1180}); });

  var of = document.getElementById('invOpenForm'), current = null, openBody = document.getElementById('invOpenLots');
  // Opening stock of a batch / serial item carries its numbers (v11).
  var openLots = INV.lots(openBody, {field: 'lots', mode: 'in', anchor: function (tr) { return tr.firstElementChild; }, qty: function () { return of.qty.value; },
    item: function () { return current && current.track !== 'None' ? {id: current.item_id, track: current.track, exp: Number(current.exp) === 1, name: current.name} : null; },
    initial: function () { var o = current && current.opening[of.warehouse_id.value]; return o && o.lots ? o.lots : null; }});
  NPA.bindForm(of, 'inv.item.opening', page, {successTitle: 'Opening stock saved', validate: function () { return INV.num(of.qty.value) > 0 ? openLots.check() : undefined; }});
  of.qty.addEventListener('input', function () { openLots.refresh(); });
  function fillOpening() {
    var o = current.opening[of.warehouse_id.value];
    of.qty.value = o ? INV.qty(o.qty) : ''; of.rate.value = o ? NPA.moneyText(Number(o.rate).toFixed(2), true) : (current.cost ? NPA.moneyText(Number(current.cost).toFixed(2), true) : '');
    document.getElementById('invOpenLotsBox').hidden = current.track === 'None';
    openLots.reset();
    var ed = openBody.querySelector('.inv-lots-ed'), btn = openBody.querySelector('.inv-lots-btn'); if (ed && btn) btn.click();
  }
  of.warehouse_id.addEventListener('change', fillOpening);
  document.querySelectorAll('[data-opening]').forEach(function (b) {
    b.addEventListener('click', function () {
      current = JSON.parse(b.dataset.opening); of.item_id.value = current.item_id;
      document.getElementById('invOpenUom').textContent = 'In ' + current.uom + (current.dec ? ' (up to ' + current.dec + ' decimals)' : ' (whole numbers)');
      fillOpening();
      NPA.modal('invOpenWrap', {title: 'Opening stock · ' + current.name, width: 620});
    });
  });

  var uf = document.getElementById('invUomForm');
  NPA.bindForm(uf, 'inv.uom.save', page, {successTitle: 'Unit added'});
  document.getElementById('invUomNew').addEventListener('click', function () { uf.reset(); NPA.modal('invUomWrap', {title: 'Units of measure', width: 620}); });
}());
</script>
    <?php
    acc_end();
}
