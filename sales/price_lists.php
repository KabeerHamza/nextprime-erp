<?php

declare(strict_types=1);

// Setup & Master Data: Price Lists (detailed workflow step 1, "Customer & Pricing Setup", tally 2.png).
// A price list holds special prices per stock item (e.g. Wholesale, Distributors). Customers on the list get those
// prices on new invoices; items with no price on the list keep their standard sale price.
// The whole grid is edited in the browser (search, bulk % tools, live difference, unsaved-changes guard) and saved once.

require_once __DIR__ . '/../inventory/inv_lib.php';

if (acc_page_start($pdo, 'price_lists')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('price_lists', 'Price <em>lists</em>', 'Special prices for groups of customers.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canManage = acc_allowed($pdo, 'sales.price_lists.manage');
    $items = array_values(array_filter(inv_items($pdo, $cid), static fn ($i) => (int) $i['is_active'] === 1));
    $lists = $pdo->prepare('SELECT p.*, (SELECT COUNT(*) FROM np_customer c WHERE c.price_list_id = p.price_list_id) AS customers, (SELECT COUNT(*) FROM np_price_list_item i WHERE i.price_list_id = p.price_list_id) AS prices
        FROM np_price_list p WHERE p.company_id = ? ORDER BY p.is_active DESC, p.name');
    $lists->execute([$cid]);
    $lists = $lists->fetchAll();
    $prices = [];
    $st = $pdo->prepare('SELECT i.price_list_id, i.item_id, i.rate FROM np_price_list_item i JOIN np_price_list p ON p.price_list_id = i.price_list_id WHERE p.company_id = ?');
    $st->execute([$cid]);
    foreach ($st->fetchAll() as $r) {
        $prices[(int) $r['price_list_id']][(int) $r['item_id']] = (float) $r['rate'];
    }
    $custNames = [];
    $cs = $pdo->prepare('SELECT price_list_id, GROUP_CONCAT(name ORDER BY name SEPARATOR ", ") n FROM np_customer WHERE company_id = ? AND price_list_id IS NOT NULL GROUP BY price_list_id');
    $cs->execute([$cid]);
    foreach ($cs->fetchAll() as $r) {
        $custNames[(int) $r['price_list_id']] = $r['n'];
    }
    $selected = (int) ($_GET['pl'] ?? ($lists[0]['price_list_id'] ?? 0));

    acc_hero('price_lists', 'Price <em>lists</em>',
        'Give groups of customers their own prices, e.g. a Wholesale list for traders. A customer on a list gets its prices on every new invoice; anything not on the list sells at the standard price.',
        $company,
        [
            ['icon' => 'fa-tags', 'label' => 'Price lists', 'value' => (string) count($lists), 'note' => count(array_filter($lists, static fn ($l) => (int) $l['is_active'] === 1)) . ' active'],
            ['icon' => 'fa-user-group', 'label' => 'Customers on a list', 'value' => (string) array_sum(array_column($lists, 'customers'))],
            ['icon' => 'fa-boxes-stacked', 'label' => 'Stock items', 'value' => (string) count($items), 'note' => 'Each can have a price per list'],
        ],
        $canManage && $items ? '<button class="npa-btn gold" type="button" data-pl-new><i class="fa-solid fa-plus"></i> New price list</button>' : ''
    );

    if (!$items) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-boxes-stacked"></i><b>Add stock items first</b><span>Price lists set special prices for your stock items.</span>
  <a class="npa-btn" href="#" data-load-page="inventory/items.php" style="margin-top:8px"><i class="fa-solid fa-arrow-right"></i> Stock Items</a></div></div>
    <?php acc_end(); return; endif; ?>
<style>
  .pl-wrap{display:grid;grid-template-columns:280px minmax(0,1fr);gap:18px;margin-top:20px;align-items:start}
  .pl-lists{display:grid;gap:8px}
  .pl-card{display:block;width:100%;padding:13px 15px;border:1px solid var(--line);border-radius:16px;background:var(--card);text-align:left;cursor:pointer;font:inherit;color:inherit;transition:border-color .15s,box-shadow .15s}
  .pl-card:hover{border-color:#c9cbf5}
  .pl-card.on{border-color:var(--indigo);box-shadow:0 0 0 3px rgba(91,87,242,.12)}
  .pl-card b{display:block;font-family:var(--display);font-size:14.5px}
  .pl-card small{display:block;margin-top:2px;color:var(--muted);font-size:12px}
  .pl-card.off{opacity:.55}
  .pl-diff{display:inline-block;min-width:62px;padding:2px 8px;border-radius:999px;font-size:11.5px;font-weight:700;text-align:center}
  .pl-diff.dn{background:#ecfdf5;color:#047857}.pl-diff.up{background:#fff7ed;color:#c2410c}.pl-diff.eq{background:#f1f5f9;color:#64748b}
  .pl-grid input{height:38px!important;max-width:170px;margin-left:auto;display:block}
  .pl-grid tr.changed td{background:#fffbeb}
  .pl-tools{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:12px 22px;border-bottom:1px solid var(--line);background:var(--soft)}
  .pl-tools input,.pl-tools select{height:36px!important;width:auto!important;font-size:13px!important}
  .pl-save{position:sticky;bottom:12px;z-index:3;display:flex;align-items:center;justify-content:space-between;gap:12px;margin:14px 22px 18px;padding:12px 16px;border-radius:16px;background:#0d0f24;color:#fff;box-shadow:0 18px 40px rgba(13,15,36,.3)}
  .pl-save span{font-size:13px;color:rgba(226,230,255,.8)}
  @media(max-width:1000px){.pl-wrap{grid-template-columns:minmax(0,1fr)}}
</style>
<div class="pl-wrap">
  <aside>
    <div class="pl-lists" id="plLists">
      <?php if (!$lists) : ?><div class="npa-card"><div class="npa-empty" style="padding:26px"><i class="fa-solid fa-tags"></i><b>No price lists yet</b><span><?= $canManage ? 'Use the <b>New price list</b> button at the top of the page.' : 'Ask an administrator to create one.' ?></span></div></div><?php endif; ?>
      <?php foreach ($lists as $l) : ?>
        <button type="button" class="pl-card<?= (int) $l['is_active'] === 1 ? '' : ' off' ?>" data-pl="<?= (int) $l['price_list_id'] ?>">
          <b><?= e($l['name']) ?><?= (int) $l['is_active'] === 1 ? '' : ' · inactive' ?></b>
          <small><?= (int) $l['prices'] ?> special price<?= (int) $l['prices'] === 1 ? '' : 's' ?> · <?= (int) $l['customers'] ?> customer<?= (int) $l['customers'] === 1 ? '' : 's' ?></small>
          <?php if (!empty($custNames[(int) $l['price_list_id']])) : ?><small style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($custNames[(int) $l['price_list_id']]) ?></small><?php endif; ?>
        </button>
      <?php endforeach; ?>
    </div>
    <div class="npa-note" style="margin-top:12px"><i class="fa-solid fa-circle-info"></i><span>Put a customer on a list in <b>Customers</b> (edit the customer, choose the price list).</span></div>
  </aside>

  <section class="npa-card" id="plEditor"<?= $lists ? '' : ' hidden' ?>>
    <form id="plForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
      <input type="hidden" name="price_list_id" value="0">
      <div class="npa-card-h"><div style="flex:1;min-width:240px"><div class="npa-form" style="grid-template-columns:minmax(0,1fr) minmax(0,1.4fr)">
          <div class="npa-field"><label>Price list name <span class="req">*</span></label><input name="name" maxlength="100" required placeholder="e.g. Wholesale"<?= $canManage ? '' : ' readonly' ?>></div>
          <div class="npa-field"><label>Description</label><input name="description" maxlength="255" placeholder="Who gets these prices"<?= $canManage ? '' : ' readonly' ?>></div></div></div>
        <?php if ($canManage) : ?><button class="npa-btn ghost sm" type="button" id="plToggle"><i class="fa-solid fa-eye-slash"></i> <span>Deactivate</span></button><?php endif; ?>
      </div>
      <div class="pl-tools">
        <input type="search" id="plSearch" placeholder="Search items..." style="min-width:200px">
        <label class="npa-check" style="font-size:12.5px"><input type="checkbox" id="plOnly"> Only items with a special price</label>
        <?php if ($canManage) : ?>
        <span style="flex:1"></span>
        <span class="muted" style="font-size:12.5px">Fill</span>
        <select id="plScope"><option value="empty">empty prices</option><option value="all">all shown items</option></select>
        <span class="muted" style="font-size:12.5px">with standard price</span>
        <select id="plSign"><option value="-1">less</option><option value="1">plus</option></select>
        <input id="plPct" class="right" inputmode="decimal" value="5" style="width:70px!important"><span class="muted" style="font-size:12.5px">%</span>
        <button class="npa-btn ghost sm" type="button" id="plApply"><i class="fa-solid fa-wand-magic-sparkles"></i> Apply</button>
        <button class="npa-btn ghost sm" type="button" id="plClear" title="Remove special prices from the shown items"><i class="fa-solid fa-eraser"></i></button>
        <?php endif; ?>
      </div>
      <div class="npa-table-wrap"><table class="npa-table pl-grid" id="plGrid">
        <thead><tr><th>Item</th><th>Unit</th><th class="r">Standard price</th><th class="r" style="width:200px">Price on this list</th><th class="r">Difference</th></tr></thead>
        <tbody>
        <?php foreach ($items as $i) : ?>
          <tr data-item="<?= (int) $i['item_id'] ?>" data-std="<?= e((string) $i['sale_price']) ?>" data-cat="<?= e((string) $i['category']) ?>">
            <td><span class="npa-code"><?= e($i['code']) ?></span> <b><?= e($i['name']) ?></b><div class="muted" style="font-size:12px"><?= e((string) ($i['category'] ?: '')) ?></div></td>
            <td><?= e($i['uom_code']) ?></td>
            <td class="r num"><?= e(acc_money($i['sale_price'], $sym)) ?></td>
            <td><input name="price[<?= (int) $i['item_id'] ?>]" data-money class="right" inputmode="decimal" placeholder="Standard"<?= $canManage ? '' : ' readonly' ?>></td>
            <td class="r"><span class="pl-diff eq" data-diff>—</span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if ($canManage) : ?>
      <div class="pl-save"><span id="plState">No changes</span><button class="npa-btn gold" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save price list</button></div>
      <?php endif; ?>
    </form>
  </section>
</div>

<script>
(function () {
  var page = 'sales/price_lists.php', sym = <?= json_encode($sym) ?>;
  var lists = <?= json_encode(array_map(static fn ($l) => ['id' => (int) $l['price_list_id'], 'name' => $l['name'], 'description' => (string) $l['description'], 'active' => (int) $l['is_active']], $lists)) ?>;
  var prices = <?= json_encode((object) array_map(static fn ($p) => (object) $p, $prices)) ?>, current = null, dirty = false;
  var form = document.getElementById('plForm'), editor = document.getElementById('plEditor'), rows = Array.from(document.querySelectorAll('#plGrid tbody tr'));
  function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(/,/g, '')); return isFinite(n) ? n : null; }
  function fmt(v) { return NPA.moneyText(Number(v).toFixed(2), true); }
  function diff(tr) {
    var input = tr.querySelector('input'), v = num(input.value), std = Number(tr.dataset.std), cell = tr.querySelector('[data-diff]');
    if (v === null) { cell.className = 'pl-diff eq'; cell.textContent = '—'; return; }
    var pct = std ? (v - std) / std * 100 : 0;
    cell.className = 'pl-diff ' + (Math.abs(pct) < 0.005 ? 'eq' : pct < 0 ? 'dn' : 'up');
    cell.textContent = std ? (pct > 0 ? '+' : '') + pct.toFixed(1) + '%' : NPA.money(v, sym);
  }
  function markDirty() {
    var changed = 0;
    rows.forEach(function (tr) { var orig = current && prices[current.id] ? prices[current.id][tr.dataset.item] : undefined, v = num(tr.querySelector('input').value); var c = (orig === undefined ? v !== null : v === null || Math.abs(v - orig) > 0.004); tr.classList.toggle('changed', c); if (c) changed++; });
    dirty = changed > 0 || (current ? form.name.value !== current.name || form.description.value !== current.description : !!form.name.value);
    var st = document.getElementById('plState');
    if (st) { var set = rows.filter(function (tr) { return num(tr.querySelector('input').value) !== null; }).length; st.textContent = (changed ? changed + ' price' + (changed === 1 ? '' : 's') + ' changed · ' : (dirty ? 'Unsaved changes · ' : 'No changes · ')) + set + ' special price' + (set === 1 ? '' : 's') + ' on this list'; }
  }
  function load(list) {
    current = list;
    document.querySelectorAll('[data-pl]').forEach(function (b) { b.classList.toggle('on', list && Number(b.dataset.pl) === list.id); });
    editor.hidden = false;
    form.price_list_id.value = list ? list.id : 0; form.name.value = list ? list.name : ''; form.description.value = list ? list.description : '';
    var p = list && prices[list.id] ? prices[list.id] : {};
    rows.forEach(function (tr) { var v = p[tr.dataset.item]; tr.querySelector('input').value = v === undefined ? '' : fmt(v); diff(tr); });
    var tg = document.getElementById('plToggle'); if (tg) { tg.hidden = !list; if (list) tg.querySelector('span').textContent = list.active ? 'Deactivate' : 'Activate'; }
    filter(); markDirty();
    if (!list) form.name.focus();
  }
  function guard(next) { if (!dirty) return next(); NPA.confirm('Leave without saving?', 'Your changes to this price list will be lost.', 'Leave').then(function (ok) { if (ok) next(); }); }
  document.querySelectorAll('[data-pl]').forEach(function (b) { b.addEventListener('click', function () { var l = lists.find(function (x) { return x.id === Number(b.dataset.pl); }); guard(function () { load(l); }); }); });
  document.querySelectorAll('[data-pl-new]').forEach(function (b) { b.addEventListener('click', function () { guard(function () { load(null); }); }); });
  var search = document.getElementById('plSearch'), only = document.getElementById('plOnly');
  function filter() { var q = search.value.trim().toLowerCase(); rows.forEach(function (tr) { var has = num(tr.querySelector('input').value) !== null; tr.style.display = (!q || tr.textContent.toLowerCase().indexOf(q) > -1) && (!only.checked || has) ? '' : 'none'; }); }
  search.addEventListener('input', filter); only.addEventListener('change', filter);
  form.addEventListener('input', function (e) { var tr = e.target.closest('tr[data-item]'); if (tr) diff(tr); markDirty(); });
  var apply = document.getElementById('plApply');
  if (apply) {
    apply.addEventListener('click', function () {
      var pct = num(document.getElementById('plPct').value) || 0, sign = Number(document.getElementById('plSign').value), scope = document.getElementById('plScope').value, n = 0;
      rows.forEach(function (tr) { if (tr.style.display === 'none') return; var input = tr.querySelector('input'); if (scope === 'empty' && num(input.value) !== null) return; var std = Number(tr.dataset.std); if (!std) return; input.value = fmt(Math.round(std * (1 + sign * pct / 100) * 100) / 100); diff(tr); n++; });
      markDirty(); NPA.alert('success', n + ' price' + (n === 1 ? '' : 's') + ' filled', 'Check them, then press Save price list.');
    });
    document.getElementById('plClear').addEventListener('click', function () { rows.forEach(function (tr) { if (tr.style.display !== 'none') { tr.querySelector('input').value = ''; diff(tr); } }); markDirty(); });
    NPA.bindForm(form, 'sales.pricelist.save', page, {
      sound: true, successTitle: 'Price list saved',
      validate: function () { if (!form.name.value.trim()) return 'Give the price list a name.'; },
      onSuccess: function (res) { dirty = false; NPA.reload(page, {pl: res.price_list_id}); }
    });
    document.getElementById('plToggle').addEventListener('click', function () {
      if (!current) return;
      NPA.act('sales.pricelist.toggle', {price_list_id: current.id}, {title: (current.active ? 'Deactivate ' : 'Activate ') + current.name + '?', text: current.active ? 'Its customers get standard prices until it is active again.' : 'Its customers get its prices again.', button: 'Yes', sound: false, doneTitle: 'Updated', onSuccess: function () { NPA.reload(page, {pl: current.id}); }});
    });
  }
  var start = lists.find(function (l) { return l.id === <?= $selected ?>; }) || lists[0];
  if (start) load(start);
}());
</script>
    <?php
    acc_end();
}
