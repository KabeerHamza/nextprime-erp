<?php

declare(strict_types=1);

// Accounting step 4: Sales Invoice. Composer with live totals; posts Dr Customer / Dr Discount / Cr Sales / Cr VAT.
// Credit or Cash: a cash sale also posts a receipt that settles the invoice in the same transaction.
// A line can be a stock item (v4): the goods leave the chosen warehouse when the invoice posts.
// Pricing setup (v6): the customer's price list sets stock-item prices, their tax profile picks the tax code, and a
// customer set to "Block" cannot go over the credit limit without the override permission (confirmed, logged).

require_once __DIR__ . '/acc_lib.php';
require_once __DIR__ . '/../inventory/inv_lib.php';
require_once __DIR__ . '/../inventory/inv_ui.php';

if (acc_page_start($pdo, 'sales_invoice')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('sales_invoice', 'Sales <em>invoice</em>', 'Raise invoices against customer ledgers.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01');
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $accounts = acc_accounts($pdo, $cid);
    $deposits = acc_cash_bank_accounts($pdo, $cid);

    $stmt = $pdo->prepare('SELECT customer_id, account_id, code, name, credit_days, credit_limit, price_list_id, tax_code_id, credit_control FROM np_customer WHERE company_id = ? AND is_active = 1 ORDER BY name');
    $stmt->execute([$cid]);
    $customers = $stmt->fetchAll();
    foreach ($customers as &$c) {
        $c['balance'] = (float) ($accounts[(int) $c['account_id']]['balance'] ?? 0);
    }
    unset($c);

    $invoices = acc_invoices($pdo, $cid, ['from' => $from, 'to' => $to]);
    $posted = array_filter($invoices, static fn ($i) => $i['status'] === 'Posted');
    $billed = array_sum(array_map(static fn ($i) => (float) $i['total'], $posted));
    $collected = array_sum(array_column($posted, 'paid'));
    $outstanding = array_sum(array_column($posted, 'outstanding'));
    $today = date('Y-m-d');
    $vat = (float) $company['vat_rate'];
    $canPost = acc_allowed($pdo, 'sales.invoices.post');
    $canReverse = acc_allowed($pdo, 'sales.invoices.reverse');
    $canOverride = acc_allowed($pdo, 'sales.credit_limit.override');
    $taxCodes = acc_tax_codes($pdo, $cid);
    $priceMap = acc_price_map($pdo, $cid);
    $plNames = $pdo->prepare('SELECT price_list_id, name FROM np_price_list WHERE company_id = ? AND is_active = 1');
    $plNames->execute([$cid]);
    $plNames = array_column($plNames->fetchAll(), 'name', 'price_list_id');
    $stockItems = inv_items($pdo, $cid, true);
    $stockWh = inv_warehouses($pdo, $cid, true);
    $stockMatrix = $stockItems ? inv_qty_matrix($pdo, $cid) : [];

    inv_assets();
    acc_hero('sales_invoice', 'Sales <em>invoice</em>',
        'Bill a customer in seconds. Posting debits their ledger, credits Sales and VAT Output, and records any discount, all in one balanced entry.',
        $company,
        [
            ['icon' => 'fa-file-invoice', 'label' => 'Invoices', 'value' => (string) count($posted), 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-coins', 'label' => 'Billed', 'value' => acc_money($billed, $sym)],
            ['icon' => 'fa-circle-check', 'label' => 'Collected', 'value' => acc_money($collected, $sym), 'tone' => 'good'],
            ['icon' => 'fa-hourglass-half', 'label' => 'Outstanding', 'value' => acc_money($outstanding, $sym), 'tone' => $outstanding > 0 ? 'bad' : 'good'],
        ]
    );

    if (!$canPost) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-lock"></i><b>You can view invoices but not post them</b><span>Posting needs the "Sales Invoice · Post invoices" permission (sales.invoices.post).</span></div></div>
    <?php elseif (!$customers) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-user-plus"></i><b>Add a customer first</b><span>Invoices are raised against a customer ledger.</span>
  <a class="npa-btn" href="#" data-load-page="accounting/customers.php" style="margin-top:8px"><i class="fa-solid fa-user-plus"></i> Customers</a></div></div>
    <?php else : ?>
<form id="npaInvForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="sales_doc_id" value=""><input type="hidden" name="delivery_id" value="">
<div class="npa-note" id="npaInvFromOrder" hidden style="margin-top:20px"><i class="fa-solid fa-clipboard-list"></i><span></span></div>
<div class="npa-grid two">
  <section class="npa-card">
    <div class="npa-card-h"><div><h2>New invoice</h2><p>Number is assigned when you post.</p></div></div>
    <div class="npa-card-b">
      <div class="npa-form">
        <div class="npa-field full"><label>Customer <span class="req">*</span></label><select name="customer_id" id="npaInvCustomer" required>
          <option value="">Choose a customer</option>
          <?php foreach ($customers as $c) : ?>
            <option value="<?= (int) $c['customer_id'] ?>" data-days="<?= (int) $c['credit_days'] ?>" data-limit="<?= e((string) $c['credit_limit']) ?>" data-balance="<?= e((string) $c['balance']) ?>" data-pl="<?= (int) $c['price_list_id'] ?>" data-tax="<?= (int) $c['tax_code_id'] ?>" data-ctl="<?= e($c['credit_control']) ?>"><?= e($c['code'] . ' · ' . $c['name']) ?></option>
          <?php endforeach; ?>
        </select><small id="npaInvCustInfo">&nbsp;</small></div>
        <div class="npa-field"><label>Invoice date <span class="req">*</span></label><input type="date" name="voucher_date" value="<?= e($today) ?>" min="<?= e($company['books_begin']) ?>" required></div>
        <div class="npa-field"><label>Due date</label><input type="date" name="due_date" value="<?= e($today) ?>"></div>
        <div class="npa-field"><label>Payment</label><div class="npa-seg"><label><input type="radio" name="payment_mode" value="Credit" checked><span>Credit</span></label><label><input type="radio" name="payment_mode" value="Cash"><span>Cash · paid now</span></label></div></div>
        <div class="npa-field" id="npaInvDepositWrap" hidden><label>Paid into <span class="req">*</span></label><select name="deposit_account">
          <?php foreach ($deposits as $d) : ?><option value="<?= (int) $d['account_id'] ?>"><?= e($d['name']) ?> (<?= e($d['group_name']) ?>)</option><?php endforeach; ?>
        </select></div>
        <div class="npa-field full"><label>Reference / LPO</label><input name="reference" maxlength="100" placeholder="Customer order or LPO number"></div>
      </div>

      <h3 style="font-size:14px;margin:22px 0 8px">Items</h3>
      <div class="npa-table-wrap"><table class="npa-table npa-lines" id="npaInvItems">
        <thead><tr><?php if ($stockItems) : ?><th style="width:230px">Stock item</th><?php endif; ?><th>Description</th><th class="r" style="width:110px">Qty</th><th class="r" style="width:150px">Rate</th><th class="r" style="width:150px">Amount</th><th style="width:44px"></th></tr></thead>
        <tbody></tbody>
      </table></div>
      <button class="npa-btn ghost sm" type="button" id="npaInvAdd" style="margin-top:10px"><i class="fa-solid fa-plus"></i> Add item</button>

      <div class="npa-form" style="margin-top:20px">
        <div class="npa-field"><label>Discount (<?= e($sym) ?>)</label><input name="discount" id="npaInvDiscount" class="right" inputmode="decimal" value="0.00"></div>
        <div class="npa-field"><label>Tax</label><select name="tax_code_id" id="npaInvTax"><?php foreach ($taxCodes as $t) : ?><option value="<?= (int) $t['tax_code_id'] ?>" data-rate="<?= e((string) $t['rate']) ?>" data-name="<?= e($t['name']) ?>"<?= (int) $t['is_default'] === 1 ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?><?php if (!$taxCodes) : ?><option value="" data-rate="0">No tax</option><?php endif; ?></select><small id="npaInvTaxNote">Follows the customer's tax profile.</small></div>
        <div class="npa-field full"><label>Narration</label><textarea name="narration" maxlength="500" placeholder="Shown on the invoice and in the day book"></textarea></div>
      </div>
    </div>
  </section>

  <aside class="npa-sticky">
    <div class="npa-summary">
      <div class="top"><small>Invoice summary</small><h3 id="npaSumCustomer">No customer selected</h3><p id="npaSumDue">Due date follows the customer's credit days.</p></div>
      <div class="lines">
        <div class="ln"><span>Subtotal</span><b id="npaSumSub" class="num"><?= e($sym) ?>0.00</b></div>
        <div class="ln"><span>Discount</span><b id="npaSumDisc" class="num">-<?= e($sym) ?>0.00</b></div>
        <div class="ln"><span>VAT</span><b id="npaSumVat" class="num"><?= e($sym) ?>0.00</b></div>
        <div class="ln total"><span>Total</span><b id="npaSumTotal" class="num"><?= e($sym) ?>0.00</b></div>
      </div>
      <div class="lines" style="padding-top:0">
        <div class="ln" style="font-size:12.5px"><span>Posts to</span><span id="npaInvPosts" style="text-align:right;color:rgba(226,230,255,.7)">Dr customer · Cr Sales<?= $vat > 0 ? ' · Cr VAT Output' : '' ?></span></div>
        <div id="npaSumLimit"></div>
      </div>
      <div class="foot"><button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Post invoice</button><p class="msg" id="npaInvMsg"></p></div>
    </div>
  </aside>
</div>
</form>
    <?php endif; ?>

<section class="npa-card" style="margin-top:18px">
  <div class="npa-card-h"><div><h2>Invoices</h2><p><?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?></p></div>
    <form class="npa-toolbar" id="npaInvFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i> Show</button><input type="search" id="npaInvSearch" placeholder="Search..."></form></div>
  <?php if (!$invoices) : ?>
    <div class="npa-empty"><i class="fa-solid fa-file-invoice"></i><b>No invoices in this period</b><span>Posted invoices appear here.</span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="npaInvTable">
    <thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th class="r">Total</th><th class="r">Paid</th><th class="r">Outstanding</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($invoices as $i) :
        $status = $i['status'] === 'Reversed' ? ['warn', 'Reversed'] : ($i['status'] === 'Cancelled' ? ['bad', 'Cancelled'] : ($i['outstanding'] <= 0.004 ? ['good', 'Paid'] : ($i['paid'] > 0 ? ['warn', 'Part paid'] : (($i['due_date'] && $i['due_date'] < $today) ? ['bad', 'Overdue'] : ['info', 'Unpaid'])))); ?>
      <tr<?= $i['status'] !== 'Posted' ? ' style="opacity:.6"' : '' ?>>
        <td><a href="#" data-view="<?= (int) $i['voucher_id'] ?>"><span class="npa-code"><?= e($i['voucher_no']) ?></span></a><?= $i['reference'] ? '<div class="muted" style="font-size:12px">' . e($i['reference']) . '</div>' : '' ?></td>
        <td class="num"><?= e(acc_date($i['voucher_date'])) ?><div class="muted" style="font-size:12px">Due <?= e(acc_date($i['due_date'])) ?></div></td>
        <td><?= e($i['customer_name']) ?><?= $i['payment_mode'] === 'Cash' ? ' <span class="npa-badge mute">Cash</span>' : '' ?></td>
        <td class="r num strong"><?= e(acc_money($i['total'], $sym)) ?></td>
        <td class="r num"><?= e(acc_money($i['paid'], $sym, true)) ?></td>
        <td class="r num"><?= e(acc_money($i['outstanding'], $sym, true)) ?></td>
        <td><span class="npa-badge <?= $status[0] ?>"><?= $status[1] ?></span></td>
        <td><div class="npa-row-actions">
          <button class="npa-btn ghost sm icon" type="button" title="View" data-view="<?= (int) $i['voucher_id'] ?>"><i class="fa-solid fa-eye"></i></button>
          <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="accounting/print_voucher.php?id=<?= (int) $i['voucher_id'] ?>"><i class="fa-solid fa-print"></i></a>
          <?php if ($i['status'] === 'Posted' && $i['paid'] <= 0 && $canReverse) : ?><button class="npa-btn danger sm icon" type="button" title="Reverse" data-cancel="<?= (int) $i['voucher_id'] ?>" data-no="<?= e($i['voucher_no']) ?>"><i class="fa-solid fa-rotate-left"></i></button><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script>
(function () {
  var page = 'accounting/sales_invoice.php', sym = <?= json_encode($sym) ?>;
  var priceMap = <?= json_encode((object) array_map(static fn ($p) => (object) $p, $priceMap)) ?>, plNames = <?= json_encode((object) $plNames) ?>, canOverride = <?= $canOverride ? 'true' : 'false' ?>, overrideOk = false;
  var stockOpts = <?= json_encode($stockItems ? '<option value="">Not a stock item</option>' . inv_item_options($stockItems) : '') ?>, whOpts = <?= json_encode(inv_warehouse_options($stockWh)) ?>, stock = <?= json_encode((object) $stockMatrix) ?>;
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); NPA.view(b.dataset.view); }); });
  document.querySelectorAll('[data-cancel]').forEach(function (b) { b.addEventListener('click', function () { NPA.cancel(b.dataset.cancel, b.dataset.no, page); }); });
  document.getElementById('npaInvFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });
  var t = document.getElementById('npaInvTable'); if (t) NPA.filterTable(document.getElementById('npaInvSearch'), t);

  var form = document.getElementById('npaInvForm');
  if (!form) return;
  var body = document.querySelector('#npaInvItems tbody'), cust = document.getElementById('npaInvCustomer'), taxSel = document.getElementById('npaInvTax');
  function num(v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) ? n : 0; }
  // Batch / serial items (v11): choose which leave, or "earliest expiry first". Not on delivery-note lines (already out).
  var lots = stockOpts && window.INV ? INV.lots(body, {field: 'item_lots[]', item: function (tr) { return tr.querySelector('[name="item_stock[]"]'); }, qty: function (tr) { return tr.querySelector('[name="item_qty[]"]').value; },
    warehouse: function (tr) { var w = tr.querySelector('[name="item_wh[]"]'); return w ? w.value : ''; }, mode: function (tr) { return tr.querySelector('[name="item_gdn_line[]"]').value ? null : 'out'; }}) : null;
  function addRow(focus) {
    var tr = document.createElement('tr');
    tr.innerHTML = (stockOpts ? '<td><select name="item_stock[]">' + stockOpts + '</select><select name="item_wh[]" style="margin-top:6px" hidden>' + whOpts + '</select><small data-have style="display:block;margin-top:4px;color:#64748b;font-size:11.5px"></small></td>' : '') +
      '<td><input type="hidden" name="item_order_line[]" value=""><input type="hidden" name="item_gdn_line[]" value=""><input name="item_desc[]" maxlength="255" placeholder="Goods or service"></td><td><input name="item_qty[]" class="right" inputmode="decimal" value="1"></td>' +
      '<td><input name="item_rate[]" class="right" inputmode="decimal" placeholder="0.00"></td><td class="r num strong" data-amt>' + NPA.money(0, sym) + '</td>' +
      '<td><button class="rm" type="button" title="Remove"><i class="fa-solid fa-trash-can"></i></button></td>';
    body.appendChild(tr);
    var st = tr.querySelector('[name="item_stock[]"]');
    if (st) {
      var wh = tr.querySelector('[name="item_wh[]"]'), have = tr.querySelector('[data-have]');
      var show = function () {
        var o = st.selectedOptions[0]; wh.hidden = !st.value;
        if (!st.value) { have.textContent = ''; return; }
        var q = (stock[st.value] || {})[wh.value] || 0, need = num(tr.querySelector('[name="item_qty[]"]').value);
        have.textContent = Number(q).toLocaleString('en-US', {maximumFractionDigits: 3}) + ' ' + o.dataset.uom + ' in stock here';
        have.style.color = need > q + .0005 ? '#dc2626' : '#64748b';
      };
      st.addEventListener('change', function () {
        var o = st.selectedOptions[0];
        if (st.value) {
          tr.querySelector('[name="item_desc[]"]').value = o.dataset.name;
          var p = priceFor(st.value, o);
          if (p) tr.querySelector('[name="item_rate[]"]').value = NPA.moneyText(Number(p).toFixed(2), true);
          tr.dataset.listed = listedFor(st.value) ? '1' : '';
        }
        show(); calc();
      });
      wh.addEventListener('change', show);
      tr.querySelector('[name="item_qty[]"]').addEventListener('input', show);
    }
    tr.querySelector('.rm').addEventListener('click', function () { if (body.children.length > 1) { tr.remove(); calc(); } else { tr.querySelectorAll('input').forEach(function (i) { i.value = i.name === 'item_qty[]' ? 1 : ''; }); if (st) { st.value = ''; st.dispatchEvent(new Event('change')); } calc(); } });
    if (lots) lots.refresh();
    if (focus) tr.querySelector('[name="item_desc[]"]').focus();
  }
  function calc() {
    var sub = 0;
    body.querySelectorAll('tr').forEach(function (tr) {
      var amt = Math.round(num(tr.querySelector('[name="item_qty[]"]').value) * num(tr.querySelector('[name="item_rate[]"]').value) * 100) / 100;
      tr.querySelector('[data-amt]').textContent = NPA.money(amt, sym); sub += amt;
    });
    var taxOpt = taxSel.selectedOptions[0], rate = taxOpt ? Number(taxOpt.dataset.rate || 0) : 0;
    var disc = Math.min(num(form.discount.value), sub), vat = Math.round((sub - disc) * rate) / 100, total = sub - disc + vat;
    document.getElementById('npaSumSub').textContent = NPA.money(sub, sym);
    document.getElementById('npaSumDisc').textContent = '-' + NPA.money(disc, sym);
    document.getElementById('npaSumVat').textContent = NPA.money(vat, sym);
    document.getElementById('npaSumTotal').textContent = NPA.money(total, sym);
    var opt = cust.selectedOptions[0], box = document.getElementById('npaSumLimit');
    box.innerHTML = '';
    if (opt && opt.value && Number(opt.dataset.limit) > 0 && Number(opt.dataset.balance) + total > Number(opt.dataset.limit) && isCredit()) {
      var blocks = opt.dataset.ctl === 'Block';
      box.innerHTML = '<div class="pill bad"><i class="fa-solid ' + (blocks ? 'fa-lock' : 'fa-triangle-exclamation') + '"></i> ' + (blocks ? 'Over the credit limit: blocked' + (canOverride ? ' (you may override)' : '') : 'Exceeds credit limit of ' + NPA.money(opt.dataset.limit, sym)) + '</div>';
    }
    return total;
  }
  function isCredit() { var m = form.querySelector('[name=payment_mode]:checked'); return !m || m.value === 'Credit'; }
  // Price of a stock item for the chosen customer: their price list, else the item's standard sale price.
  function listedFor(itemId) { var o = cust.selectedOptions[0], pl = o && o.value ? o.dataset.pl : ''; return pl && priceMap[pl] && priceMap[pl][itemId] !== undefined ? priceMap[pl][itemId] : null; }
  function priceFor(itemId, opt) { var l = listedFor(itemId); return l !== null ? l : Number(opt.dataset.sale || 0); }
  function repriceAll() {
    var n = 0;
    body.querySelectorAll('tr').forEach(function (tr) { var st = tr.querySelector('[name="item_stock[]"]'); if (!st || !st.value) return; var p = priceFor(st.value, st.selectedOptions[0]); tr.querySelector('[name="item_rate[]"]').value = p ? NPA.moneyText(Number(p).toFixed(2), true) : ''; n++; });
    return n;
  }
  function setDue() {
    var opt = cust.selectedOptions[0], days = opt && opt.value ? Number(opt.dataset.days) : 0;
    var d = new Date(form.voucher_date.value + 'T00:00:00'); if (isNaN(d)) return;
    d.setDate(d.getDate() + days);
    form.due_date.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    document.getElementById('npaSumDue').textContent = days ? 'Due in ' + days + ' days, on ' + NPA.date(form.due_date.value) + '.' : 'Due on receipt.';
  }
  cust.addEventListener('change', function () {
    var opt = cust.selectedOptions[0];
    document.getElementById('npaSumCustomer').textContent = opt && opt.value ? opt.textContent : 'No customer selected';
    document.getElementById('npaInvCustInfo').textContent = opt && opt.value ? 'Current balance ' + NPA.drcr(opt.dataset.balance, sym) + (Number(opt.dataset.limit) > 0 ? ' · limit ' + NPA.money(opt.dataset.limit, sym) : '') : '';
    // Tax profile and price list follow the customer.
    var taxDefault = taxSel.querySelector('option[selected]') || taxSel.options[0];
    if (opt && opt.value && Number(opt.dataset.tax) && taxSel.querySelector('option[value="' + opt.dataset.tax + '"]')) taxSel.value = opt.dataset.tax; else if (taxDefault) taxSel.value = taxDefault.value;
    document.getElementById('npaInvTaxNote').textContent = opt && opt.value && Number(opt.dataset.tax) ? 'From the customer\'s tax profile.' : 'Company default tax code.';
    var pl = opt && opt.value && Number(opt.dataset.pl) && plNames[opt.dataset.pl] ? plNames[opt.dataset.pl] : '';
    var repriced = repriceAll();
    document.getElementById('npaInvCustInfo').textContent += pl ? ' · prices: ' + pl : '';
    if (repriced && pl) NPA.alert('success', 'Prices updated', repriced + ' stock line' + (repriced === 1 ? '' : 's') + ' now use the ' + pl + ' price list.');
    overrideOk = false;
    setDue(); calc();
  });
  form.voucher_date.addEventListener('change', setDue);
  form.addEventListener('input', calc);
  taxSel.addEventListener('change', function () { document.getElementById('npaInvTaxNote').textContent = 'Changed for this invoice.'; calc(); });
  form.querySelectorAll('[name=payment_mode]').forEach(function (r) { r.addEventListener('change', function () {
    var cash = form.querySelector('[name=payment_mode]:checked').value === 'Cash';
    document.getElementById('npaInvDepositWrap').hidden = !cash;
    document.getElementById('npaInvPosts').textContent = 'Dr customer · Cr Sales · Cr tax' + (cash ? ' · then Dr cash/bank · Cr customer' : '');
    calc();
    if (cash) form.due_date.value = form.voucher_date.value; else setDue();
  }); });
  document.getElementById('npaInvAdd').addEventListener('click', function () { addRow(true); });
  addRow(false); addRow(false); calc();

  // From a sales order (v7): customer, tax and the lines still to invoice are filled in; quantities can be lowered
  // for a part invoice. The server checks each line against what is left on the order.
  // From a delivery note (v8): the delivered lines still to invoice, at the order's prices and tax. The goods already
  // left with the delivery note, so the invoice does not move stock again.
  var fromGdn = <?= (int) ($_GET['gdn'] ?? 0) ?>;
  if (fromGdn) {
    NPA.post('sales.gdn.get', {delivery_id: fromGdn}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Delivery note not available', res.message);
      var d = res.delivery, left = d.lines.filter(function (l) { return Number(l.to_invoice) > 0; });
      if (!left.length || d.status === 'Reversed') return NPA.alert('info', 'Nothing to invoice', d.delivery_no + ' is ' + d.status.toLowerCase() + '.');
      form.sales_doc_id.value = d.sales_doc_id; form.delivery_id.value = d.delivery_id;
      cust.value = d.customer_id; cust.dispatchEvent(new Event('change'));
      if (window.Swal && Swal.isVisible()) Swal.close();
      body.innerHTML = '';
      left.forEach(function (l) {
        addRow(false); var tr = body.lastElementChild, st = tr.querySelector('[name="item_stock[]"]');
        tr.querySelector('[name="item_order_line[]"]').value = l.order_line_id;
        tr.querySelector('[name="item_gdn_line[]"]').value = l.line_id;
        if (st) { st.value = l.item_id; st.dispatchEvent(new Event('change')); st.disabled = true; var w = tr.querySelector('[name="item_wh[]"]'); if (w) { w.value = d.warehouse_id; w.disabled = true; } }
        tr.querySelector('[name="item_desc[]"]').value = l.description;
        tr.querySelector('[name="item_qty[]"]').value = Number(l.to_invoice);
        tr.querySelector('[name="item_qty[]"]').max = Number(l.to_invoice);
        tr.querySelector('[name="item_rate[]"]').value = NPA.moneyText(Number(l.rate).toFixed(2), true);
        var have = tr.querySelector('[data-have]'); if (have) have.textContent = 'Delivered on ' + d.delivery_no;
      });
      if (d.tax_code_id) taxSel.value = d.tax_code_id;
      if (form.reference) form.reference.value = d.order_ref || d.order_no;
      var note = document.getElementById('npaInvFromOrder'); note.hidden = false;
      note.querySelector('span').innerHTML = 'Invoicing delivery note <b>' + NPA.esc(d.delivery_no) + '</b> (order ' + NPA.esc(d.order_no) + '). The goods already left the warehouse with it, so stock is not taken out again. Lower a quantity to invoice part now.';
      calc();
    });
  }
  var fromOrder = <?= (int) ($_GET['order'] ?? 0) ?>;
  if (fromOrder) {
    NPA.post('sales.doc.get', {doc_id: fromOrder}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Order not available', res.message);
      var d = res.doc, left = d.lines.filter(function (l) { return Number(l.to_invoice) > 0; });
      if (['Approved', 'Partly invoiced'].indexOf(d.status) < 0 || !left.length) return NPA.alert('info', 'Nothing to invoice', d.doc_no + ' is ' + d.status.toLowerCase() + '.');
      form.sales_doc_id.value = d.doc_id;
      cust.value = d.customer_id; cust.dispatchEvent(new Event('change'));
      if (Swal && Swal.isVisible()) Swal.close();
      body.innerHTML = '';
      left.forEach(function (l) {
        addRow(false); var tr = body.lastElementChild, st = tr.querySelector('[name="item_stock[]"]');
        tr.querySelector('[name="item_order_line[]"]').value = l.line_id;
        if (st && l.item_id) { st.value = l.item_id; st.dispatchEvent(new Event('change')); var w = tr.querySelector('[name="item_wh[]"]'); if (w && d.warehouse_id) { w.value = d.warehouse_id; w.dispatchEvent(new Event('change')); } }
        tr.querySelector('[name="item_desc[]"]').value = l.description;
        tr.querySelector('[name="item_qty[]"]').value = Number(l.to_invoice);
        tr.querySelector('[name="item_rate[]"]').value = NPA.moneyText(Number(l.rate).toFixed(2), true);
        tr.querySelector('[name="item_qty[]"]').max = Number(l.to_invoice);
      });
      if (d.tax_code_id) taxSel.value = d.tax_code_id;
      form.discount.value = NPA.moneyText(Number(d.discount).toFixed(2), true);
      if (form.reference) form.reference.value = d.reference || d.doc_no;
      var note = document.getElementById('npaInvFromOrder'); note.hidden = false;
      note.querySelector('span').innerHTML = 'Invoicing sales order <b>' + NPA.esc(d.doc_no) + '</b>: the lines still to invoice are filled in. Lower a quantity for a part invoice. <a href="#" id="npaInvUnlink">Not from the order</a>';
      document.getElementById('npaInvUnlink').addEventListener('click', function (e) { e.preventDefault(); form.sales_doc_id.value = ''; body.querySelectorAll('[name="item_order_line[]"]').forEach(function (i) { i.value = ''; }); note.hidden = true; });
      calc();
    });
  }

  NPA.bindForm(form, 'invoice.save', page, {
    posting: true,
    successTitle: 'Invoice posted',
    validate: function () {
      var msg = document.getElementById('npaInvMsg'); msg.textContent = '';
      if (!cust.value) { msg.textContent = 'Choose a customer.'; return false; }
      var total = calc();
      if (total <= 0) { msg.textContent = 'Add at least one item with a rate.'; return false; }
      var over = Array.from(body.querySelectorAll('[name="item_qty[]"]')).find(function (i) { return i.max && num(i.value) > Number(i.max) + .0005; });
      if (over) return 'A quantity is more than is still to invoice on the order (' + over.max + ').';
      var lotMsg = lots && lots.check(); if (lotMsg) return lotMsg;
      var opt = cust.selectedOptions[0];
      if (isCredit() && opt.dataset.ctl === 'Block' && Number(opt.dataset.limit) > 0 && Number(opt.dataset.balance) + total > Number(opt.dataset.limit) + .004 && !overrideOk) {
        var text = opt.textContent.replace(/^.*? · /, '') + ' would owe ' + NPA.money(Number(opt.dataset.balance) + total, sym) + ', over the credit limit of ' + NPA.money(opt.dataset.limit, sym) + '.';
        if (!canOverride) return text + ' Take payment first, sell for cash, or ask someone who may override the limit.';
        NPA.confirm('Override the credit limit?', text + ' The override is recorded in the edit log.', 'Override and post').then(function (ok) { if (ok) { overrideOk = true; form.requestSubmit(); } });
        return false;
      }
    },
    extend: function (d) {
      if (overrideOk) d.set('credit_override', '1');
      if (form.delivery_id.value) {
        // Locked stock item / warehouse cells of a delivery-note invoice: send their values in row order.
        d.delete('item_stock[]'); d.delete('item_wh[]');
        body.querySelectorAll('tr').forEach(function (tr) { var st = tr.querySelector('[name="item_stock[]"]'), w = tr.querySelector('[name="item_wh[]"]'); d.append('item_stock[]', st ? st.value : ''); d.append('item_wh[]', w ? w.value : ''); });
      }
    },
    onSuccess: function (res) { NPA.reload(page); setTimeout(function () { NPA.view(res.voucher_id); }, 700); }
  });
}());
</script>
    <?php
    acc_end();
}
