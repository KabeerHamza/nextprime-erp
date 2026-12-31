<?php

declare(strict_types=1);

/*
 * Shared page for Quotations and Sales Orders (2026-10-17, tally 2.png detailed workflow steps 2-3).
 * One list (filter by status and search in the browser), one modal editor (customer's price list and tax profile, live
 * totals, stock available per line for orders) and one detail view with the actions the user may take.
 */

require_once __DIR__ . '/sales_lib.php';
require_once __DIR__ . '/../inventory/inv_ui.php';

function sales_doc_page(PDO $pdo, string $type): void
{
    $isOrder = $type === 'Order';
    $step = $isOrder ? 'sales_orders' : 'quotations';
    $title = $isOrder ? 'Sales <em>orders</em>' : 'Quota<em>tions</em>';
    if (!acc_page_start($pdo, $step)) {
        return;
    }
    inv_assets();
    $company = acc_company($pdo);
    if (!$company) {
        acc_hero($step, $title, $isOrder ? 'Confirmed customer orders.' : 'Price offers to customers.', null);
        acc_need_company();
        acc_end();
        return;
    }
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $page = $isOrder ? 'sales/sales_orders.php' : 'sales/quotations.php';
    $canCreate = acc_allowed($pdo, $isOrder ? 'sales.orders.create' : 'sales.quotations.create');
    $accounts = acc_accounts($pdo, $cid);
    $cs = $pdo->prepare('SELECT customer_id, account_id, code, name, credit_days, credit_limit, price_list_id, tax_code_id, credit_control FROM np_customer WHERE company_id = ? AND is_active = 1 ORDER BY name');
    $cs->execute([$cid]);
    $customers = $cs->fetchAll();
    $items = inv_items($pdo, $cid, true);
    $warehouses = inv_warehouses($pdo, $cid, true);
    $taxCodes = acc_tax_codes($pdo, $cid);
    $matrix = inv_qty_matrix($pdo, $cid);
    $priceMap = acc_price_map($pdo, $cid);

    $list = $pdo->prepare("SELECT d.*, c.name AS customer_name, s.staffname, (SELECT COUNT(*) FROM np_sales_doc_line l WHERE l.doc_id = d.doc_id) AS line_count,
            (SELECT GROUP_CONCAT(v.voucher_no SEPARATOR ', ') FROM np_voucher v WHERE v.sales_doc_id = d.doc_id AND v.status = 'Posted') AS invoices,
            (SELECT GROUP_CONCAT(o.doc_no SEPARATOR ', ') FROM np_sales_doc o WHERE o.source_doc_id = d.doc_id) AS orders
        FROM np_sales_doc d JOIN np_customer c ON c.customer_id = d.customer_id LEFT JOIN staff s ON s.staffID = d.created_by
        WHERE d.company_id = ? AND d.doc_type = ? ORDER BY d.doc_date DESC, d.doc_id DESC LIMIT 500");
    $list->execute([$cid, $type]);
    $docs = $list->fetchAll();
    $today = date('Y-m-d');
    foreach ($docs as &$d) {
        $d['shown_status'] = sales_quote_expired($d) ? 'Expired' : $d['status'];
    }
    unset($d);

    if ($isOrder) {
        $waiting = array_filter($docs, static fn ($d) => $d['status'] === 'Submitted');
        $toInvoice = array_filter($docs, static fn ($d) => in_array($d['status'], ['Approved', 'Partly invoiced'], true));
        $limit = (float) $company['so_auto_approve_limit'];
        $stats = [
            ['icon' => 'fa-hourglass-half', 'label' => 'Awaiting approval', 'value' => (string) count($waiting), 'note' => acc_money(array_sum(array_column($waiting, 'total')), $sym), 'tone' => $waiting ? 'bad' : 'good'],
            ['icon' => 'fa-file-invoice', 'label' => 'Approved, to invoice', 'value' => (string) count($toInvoice), 'note' => acc_money(array_sum(array_column($toInvoice, 'total')), $sym)],
            ['icon' => 'fa-robot', 'label' => 'Automatic approval', 'value' => $limit > 0 ? 'Up to ' . acc_money($limit, $sym) : 'Off', 'note' => 'Company › Security & Controls'],
        ];
    } else {
        $open = array_filter($docs, static fn ($d) => in_array($d['shown_status'], ['Draft', 'Sent'], true));
        $answered = array_filter($docs, static fn ($d) => in_array($d['status'], ['Accepted', 'Declined'], true));
        $won = array_filter($docs, static fn ($d) => $d['status'] === 'Accepted');
        $expiring = array_filter($open, static fn ($d) => $d['valid_until'] && $d['valid_until'] <= date('Y-m-d', strtotime('+7 days')));
        $stats = [
            ['icon' => 'fa-paper-plane', 'label' => 'Open quotations', 'value' => (string) count($open), 'note' => acc_money(array_sum(array_column($open, 'total')), $sym)],
            ['icon' => 'fa-calendar-xmark', 'label' => 'Expiring in 7 days', 'value' => (string) count($expiring), 'tone' => $expiring ? 'bad' : 'good'],
            ['icon' => 'fa-trophy', 'label' => 'Won', 'value' => $answered ? round(count($won) / count($answered) * 100) . '%' : '—', 'note' => count($won) . ' of ' . count($answered) . ' answered'],
        ];
    }
    $ready = $customers && $canCreate;
    acc_hero($step, $title,
        $isOrder ? 'A confirmed order from a customer. Stock is checked line by line; larger orders wait for approval; approved orders are invoiced in one click.'
                 : 'Offer prices to a customer before they commit. When they accept, convert the quotation into a sales order in one click.',
        $company, $stats,
        $ready ? '<button class="npa-btn gold" type="button" data-sd-new><i class="fa-solid fa-plus"></i> ' . ($isOrder ? 'New order' : 'New quotation') . '</button>' : ''
    );
    if (!$customers) {
        echo '<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-user-plus"></i><b>Add a customer first</b><span>' . ($isOrder ? 'Orders' : 'Quotations') . ' are made for a customer.</span><a class="npa-btn" href="#" data-load-page="accounting/customers.php" style="margin-top:8px"><i class="fa-solid fa-arrow-right"></i> Customers</a></div></div>';
    }
    $statuses = $isOrder ? ['Draft', 'Submitted', 'Approved', 'Partly invoiced', 'Invoiced', 'Rejected', 'Cancelled'] : ['Draft', 'Sent', 'Expired', 'Accepted', 'Declined', 'Cancelled'];
    $counts = array_count_values(array_column($docs, 'shown_status'));
    ?>
<style>
  .sd-av{font-size:11.5px;margin-top:3px}.sd-av.short{color:#dc2626;font-weight:700}.sd-av.ok{color:#047857}
  .sd-lines td{padding:6px 5px!important}.sd-lines select,.sd-lines input{height:38px!important}
  .sd-chips{display:flex;flex-wrap:wrap;gap:6px}
  .sd-chips button{padding:6px 12px;border:1px solid var(--line);border-radius:999px;background:var(--card);color:var(--muted);font:600 12.5px inherit;font-family:inherit;cursor:pointer}
  .sd-chips button.on{background:var(--indigo);border-color:var(--indigo);color:#fff}
  .sd-chips button b{margin-left:4px;opacity:.8}
</style>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2><?= $isOrder ? 'Sales orders' : 'Quotations' ?></h2><p>Click a number to open it. Filters work instantly.</p></div>
    <div class="npa-toolbar"><input type="search" id="sdSearch" placeholder="Search number, customer, reference..."></div></div>
  <div style="padding:12px 22px;border-bottom:1px solid var(--line)" class="sd-chips" id="sdChips">
    <button type="button" class="on" data-f="open">Open<b><?= count(array_filter($docs, static fn ($d) => !in_array($d['shown_status'], ['Accepted', 'Declined', 'Cancelled', 'Invoiced', 'Expired'], true))) ?></b></button>
    <?php foreach ($statuses as $st) : ?><button type="button" data-f="<?= e($st) ?>"><?= e($st) ?><b><?= (int) ($counts[$st] ?? 0) ?></b></button><?php endforeach; ?>
    <button type="button" data-f="all">All<b><?= count($docs) ?></b></button>
  </div>
  <?php if (!$docs) : ?>
    <div class="npa-empty"><i class="fa-solid <?= $isOrder ? 'fa-clipboard-list' : 'fa-file-lines' ?>"></i><b>No <?= $isOrder ? 'sales orders' : 'quotations' ?> yet</b><span><?= $ready ? 'Use the <b>' . ($isOrder ? 'New order' : 'New quotation') . '</b> button at the top of the page.' : '' ?></span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="sdTable">
    <thead><tr><th><?= $isOrder ? 'Order' : 'Quotation' ?></th><th>Customer</th><th><?= $isOrder ? 'Delivery' : 'Valid until' ?></th><th class="r">Total</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($docs as $d) : $st = $d['shown_status']; ?>
      <tr data-status="<?= e($st) ?>">
        <td><a href="#" data-view="<?= (int) $d['doc_id'] ?>"><span class="npa-code"><?= e($d['doc_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($d['doc_date'])) ?> · <?= e((string) ($d['staffname'] ?? $d['created_by'])) ?></div></td>
        <td><?= e($d['customer_name']) ?><?= $d['reference'] ? '<div class="muted" style="font-size:12px">Ref ' . e($d['reference']) . '</div>' : '' ?></td>
        <td class="num"><?= e(acc_date($isOrder ? $d['expected_date'] : $d['valid_until'])) ?: '<span class="muted">—</span>' ?></td>
        <td class="r num strong"><?= e(acc_money($d['total'], $sym)) ?></td>
        <td><span class="npa-badge <?= $st === 'Expired' ? 'warn' : (SALES_BADGE[$st] ?? 'mute') ?>"><?= e($st) ?></span><?= (int) $d['auto_approved'] ? ' <span class="npa-badge mute" title="Within the automatic approval limit">Auto</span>' : '' ?><?= (int) $d['self_approved'] ? ' <span class="npa-badge warn">Self-approved</span>' : '' ?>
          <?= $d['invoices'] ? '<div class="muted" style="font-size:11.5px">' . e($d['invoices']) . '</div>' : '' ?><?= $d['orders'] ? '<div class="muted" style="font-size:11.5px">→ ' . e($d['orders']) . '</div>' : '' ?></td>
        <td><div class="npa-row-actions"><button class="npa-btn ghost sm" type="button" data-view="<?= (int) $d['doc_id'] ?>"><i class="fa-solid fa-eye"></i> Open</button>
          <a class="npa-btn ghost sm icon" title="PDF" href="pdf/download.php?doc=sales_doc&amp;id=<?= (int) $d['doc_id'] ?>"><i class="fa-solid fa-file-pdf"></i></a>
          <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="sales/print_sales_doc.php?id=<?= (int) $d['doc_id'] ?>"><i class="fa-solid fa-print"></i></a></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="npa-empty" id="sdNone" style="display:none"><b>Nothing here</b><span>Try another filter.</span></div>
  <?php endif; ?>
</section>

<?php if ($ready) : ?>
<div id="sdWrap" hidden>
  <p class="npa-modal-sub" id="sdSub">Prices follow the customer's price list; tax follows their tax profile.</p>
  <form id="sdForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="doc_id" value="0"><input type="hidden" name="doc_type" value="<?= e($type) ?>"><input type="hidden" name="submit_now" value="0">
    <div class="npa-form">
      <div class="npa-field full"><label>Customer <span class="req">*</span></label><select name="customer_id" id="sdCust" required><option value="">Choose a customer</option>
        <?php foreach ($customers as $c) : $bal = (float) ($accounts[(int) $c['account_id']]['balance'] ?? 0); ?><option value="<?= (int) $c['customer_id'] ?>" data-pl="<?= (int) $c['price_list_id'] ?>" data-tax="<?= (int) $c['tax_code_id'] ?>" data-limit="<?= e((string) $c['credit_limit']) ?>" data-balance="<?= e((string) $bal) ?>" data-ctl="<?= e($c['credit_control']) ?>"><?= e($c['code'] . ' · ' . $c['name']) ?></option><?php endforeach; ?>
      </select><small id="sdCustInfo">&nbsp;</small></div>
      <div class="npa-field"><label><?= $isOrder ? 'Order date' : 'Quotation date' ?> <span class="req">*</span></label><input type="date" name="doc_date" value="<?= e($today) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <?php if ($isOrder) : ?>
        <div class="npa-field"><label>Deliver by</label><input type="date" name="expected_date"></div>
        <div class="npa-field"><label>Supply from <span class="req">*</span></label><select name="warehouse_id" id="sdWh"><?= inv_warehouse_options($warehouses) ?></select><small>Stock is checked in this warehouse.</small></div>
      <?php else : ?>
        <div class="npa-field"><label>Valid until</label><input type="date" name="valid_until" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>"><small>Prices hold until this date.</small></div>
      <?php endif; ?>
      <div class="npa-field"><label>Customer reference</label><input name="reference" maxlength="100" placeholder="<?= $isOrder ? 'LPO number' : 'Their enquiry number' ?>"></div>
    </div>
    <div class="npa-table-wrap" style="margin-top:14px"><table class="npa-table npa-lines sd-lines"><thead><tr><th style="width:210px">Stock item</th><th>Description</th><th class="r" style="width:90px">Qty</th><th class="r" style="width:130px">Rate</th><th class="r" style="width:120px">Amount</th><th style="width:40px"></th></tr></thead><tbody id="sdLines"></tbody></table></div>
    <button class="npa-btn ghost sm" type="button" id="sdAdd" style="margin-top:8px"><i class="fa-solid fa-plus"></i> Add line</button>
    <div class="npa-form" style="margin-top:12px">
      <div class="npa-field"><label>Discount</label><input name="discount" class="right" inputmode="decimal" value="0.00"></div>
      <div class="npa-field"><label>Tax</label><select name="tax_code_id" id="sdTax"><?php foreach ($taxCodes as $t) : ?><option value="<?= (int) $t['tax_code_id'] ?>" data-rate="<?= e((string) $t['rate']) ?>"<?= (int) $t['is_default'] === 1 ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
      <div class="npa-field full"><label>Notes to customer</label><textarea name="notes" maxlength="500" placeholder="<?= $isOrder ? 'Delivery instructions' : 'Terms, delivery time, payment terms' ?>"></textarea></div>
    </div>
    <div class="inv-total" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:10px 22px;margin-top:12px;padding:12px 16px;border-radius:14px;background:#f5f6ff;border:1px solid #e3e5fb">
      <div style="text-align:right"><small class="muted" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase">Subtotal</small><b id="sdSubT"></b></div>
      <div style="text-align:right"><small class="muted" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase">Tax</small><b id="sdTaxT"></b></div>
      <div style="text-align:right"><small class="muted" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase">Total</small><b id="sdTotT" style="font-size:18px"></b></div>
      <span id="sdWarn" style="flex-basis:100%;text-align:right;font-size:12.5px"></span>
      <button class="npa-btn ghost" type="submit" data-now="0"><i class="fa-solid fa-floppy-disk"></i> Save draft</button>
      <button class="npa-btn gold" type="submit" data-now="1"><i class="fa-solid fa-paper-plane"></i> <?= $isOrder ? 'Submit order' : 'Save &amp; mark sent' ?></button>
    </div>
  </form>
  <template id="sdRow"><tr>
    <td><select name="item_stock[]"><option value="">Service / other</option><?php foreach ($items as $i) : ?><option value="<?= (int) $i['item_id'] ?>" data-name="<?= e($i['name']) ?>" data-sale="<?= e((string) $i['sale_price']) ?>" data-uom="<?= e($i['uom_code']) ?>"><?= e($i['code'] . ' · ' . $i['name']) ?></option><?php endforeach; ?></select><div class="sd-av" data-av></div></td>
    <td><input name="item_desc[]" maxlength="255" placeholder="Goods or service"></td>
    <td><input name="item_qty[]" class="right" inputmode="decimal" value="1"></td>
    <td><input name="item_rate[]" class="right" inputmode="decimal" placeholder="0.00"></td>
    <td class="r num strong" data-amt></td>
    <td><button type="button" class="rm" data-rm title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
  </tr></template>
</div>
<?php endif; ?>

<script>
(function () {
  var page = <?= json_encode($page) ?>, type = <?= json_encode($type) ?>, isOrder = type === 'Order', sym = <?= json_encode($sym) ?>;
  var stock = <?= json_encode((object) $matrix) ?>, priceMap = <?= json_encode((object) array_map(static fn ($p) => (object) $p, $priceMap)) ?>;
  function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(/,/g, '')); return isFinite(n) ? n : 0; }
  function qty(v) { return Number(Math.round(v * 1000) / 1000).toLocaleString('en-US', {maximumFractionDigits: 3}); }

  // List: status chips and search, both instant.
  var table = document.getElementById('sdTable'), filter = 'open', closed = ['Accepted', 'Declined', 'Cancelled', 'Invoiced', 'Expired'];
  function applyList() {
    if (!table) return;
    var q = document.getElementById('sdSearch').value.trim().toLowerCase(), shown = 0;
    table.querySelectorAll('tbody tr').forEach(function (tr) {
      var st = tr.dataset.status, okF = filter === 'all' || (filter === 'open' ? closed.indexOf(st) < 0 : st === filter);
      var hit = okF && (!q || tr.textContent.toLowerCase().indexOf(q) > -1); tr.style.display = hit ? '' : 'none'; if (hit) shown++;
    });
    document.getElementById('sdNone').style.display = shown ? 'none' : 'block';
  }
  document.querySelectorAll('#sdChips button').forEach(function (b) { b.addEventListener('click', function () { filter = b.dataset.f; document.querySelectorAll('#sdChips button').forEach(function (x) { x.classList.toggle('on', x === b); }); applyList(); }); });
  if (document.getElementById('sdSearch')) document.getElementById('sdSearch').addEventListener('input', applyList);
  applyList();

  // Detail view with actions.
  function act(task, data, opts) { opts.page = page; return NPA.act(task, Object.assign({doc_type: type}, data), opts); }
  function view(id) {
    NPA.post('sales.doc.get', {doc_id: id}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      var d = res.doc, can = res.can, s = res.symbol, h = '';
      var flow = isOrder ? ['Draft', 'Submitted', 'Approved', 'Invoiced'] : ['Draft', 'Sent', 'Accepted'];
      var rank = isOrder ? {Draft: 0, Rejected: 0, Submitted: 1, Approved: 2, 'Partly invoiced': 2.5, Invoiced: 3} : {Draft: 0, Sent: 1, Accepted: 2};
      h += '<div class="inv-flow" style="display:flex;flex-wrap:wrap;gap:6px;margin:0 0 14px">' + flow.map(function (st, i) { return (i ? '<i class="fa-solid fa-chevron-right" style="align-self:center;color:#cbd5e1;font-size:10px"></i>' : '') + '<span style="padding:5px 10px;border-radius:10px;font-size:12px;font-weight:600;' + ((rank[d.status] || -1) >= i ? 'background:#eef0ff;color:#4338ca' : 'background:#f6f7fb;color:#64748b') + '">' + st + '</span>'; }).join('') + '</div>';
      h += '<div class="npa-kv"><div><small>Customer</small><b>' + NPA.esc(d.customer_name) + '</b></div><div><small>Date</small><b>' + NPA.date(d.doc_date) + '</b></div>' +
        (isOrder ? '<div><small>Supply from</small><b>' + NPA.esc(d.warehouse_name || '') + '</b></div>' : '<div><small>Valid until</small><b>' + (d.valid_until ? NPA.date(d.valid_until) : '—') + (res.expired ? ' (expired)' : '') + '</b></div>') +
        '<div><small>Status</small><b>' + NPA.esc(d.status) + '</b></div>' + (d.reference ? '<div><small>Reference</small><b>' + NPA.esc(d.reference) + '</b></div>' : '') + (d.source_no ? '<div><small>From quotation</small><b>' + NPA.esc(d.source_no) + '</b></div>' : '') + '</div>';
      h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Item</th><th class="r">Qty</th>' + (isOrder ? '<th class="r">Delivered</th><th class="r">Invoiced</th><th class="r">In stock</th>' : '') + '<th class="r">Rate</th><th class="r">Amount</th></tr></thead><tbody>';
      d.lines.forEach(function (l) {
        var short = isOrder && l.item_id && Number(l.available) < Number(l.to_deliver);
        h += '<tr><td>' + (l.item_code ? '<span class="npa-code">' + NPA.esc(l.item_code) + '</span> ' : '') + NPA.esc(l.description) + '</td><td class="r num">' + qty(l.quantity) + ' ' + NPA.esc(l.uom || '') + '</td>' +
          (isOrder ? '<td class="r num">' + (l.item_id ? qty(Number(l.delivered_qty) + Number(l.direct_invoiced)) : '—') + '</td><td class="r num">' + qty(l.invoiced_qty) + '</td><td class="r num" style="color:' + (short ? '#dc2626' : 'inherit') + '">' + (l.item_id ? qty(l.available) : '—') + '</td>' : '') +
          '<td class="r num">' + NPA.money(l.rate, s) + '</td><td class="r num">' + NPA.money(l.amount, s) + '</td></tr>';
      });
      h += '</tbody><tfoot><tr><td colspan="' + (isOrder ? 6 : 3) + '">Subtotal ' + NPA.money(d.subtotal, s) + (Number(d.discount) ? ' − discount ' + NPA.money(d.discount, s) : '') + (Number(d.tax_amount) ? ' + ' + NPA.esc(d.tax_name || 'tax') + ' ' + NPA.money(d.tax_amount, s) : '') + '</td><td class="r num">' + NPA.money(d.total, s) + '</td></tr></tfoot></table></div>';
      var trail = ['Raised by ' + NPA.esc(d.created_by_name || d.created_by) + ' on ' + NPA.date(d.created_at)];
      if (d.submitted_by) trail.push('submitted by ' + NPA.esc(d.submitted_by_name || d.submitted_by));
      if (Number(d.auto_approved)) trail.push('approved automatically (within the limit)'); else if (d.decided_by) trail.push(NPA.esc(d.status === 'Rejected' ? 'rejected' : 'approved') + ' by ' + NPA.esc(d.decided_by_name || d.decided_by) + (Number(d.self_approved) ? ' (self-approved)' : ''));
      h += '<div class="npa-note" style="margin-top:12px"><i class="fa-solid fa-clock-rotate-left"></i><span>' + trail.join('; ') + '.' + (d.decision_note && !Number(d.auto_approved) ? ' Note: ' + NPA.esc(d.decision_note) : '') + '</span></div>';
      if (d.invoices.length) h += '<div class="npa-note good" style="margin-top:8px"><i class="fa-solid fa-file-invoice"></i><span>Invoices: ' + d.invoices.map(function (v) { return NPA.esc(v.voucher_no) + (v.status !== 'Posted' ? ' (' + v.status.toLowerCase() + ')' : ''); }).join(', ') + '</span></div>';
      if (d.deliveries && d.deliveries.length) h += '<div class="npa-note" style="margin-top:8px"><i class="fa-solid fa-truck"></i><span>Delivery notes: ' + d.deliveries.map(function (x) { return NPA.esc(x.delivery_no) + ' (' + x.status.toLowerCase() + ')'; }).join(', ') + '</span></div>';
      if (d.orders.length) h += '<div class="npa-note good" style="margin-top:8px"><i class="fa-solid fa-clipboard-list"></i><span>Converted to ' + d.orders.map(function (o) { return NPA.esc(o.doc_no); }).join(', ') + '</span></div>';
      if (can.self_blocked) h += '<div class="npa-note warn" style="margin-top:8px"><i class="fa-solid fa-user-lock"></i><span>You raised or submitted this order, so someone else must approve it.</span></div>';
      var b = '';
      if (can.cancel) b += '<button class="npa-btn danger" type="button" data-a="cancel"><i class="fa-solid fa-ban"></i> Cancel</button>';
      if (can.decline) b += '<button class="npa-btn ghost" type="button" data-a="decline"><i class="fa-solid fa-thumbs-down"></i> Declined</button>';
      if (can.edit) b += '<button class="npa-btn ghost" type="button" data-a="edit"><i class="fa-solid fa-pen"></i> Edit</button>';
      if (can.send) b += '<button class="npa-btn" type="button" data-a="send"><i class="fa-solid fa-paper-plane"></i> Mark sent</button>';
      if (can.submit) b += '<button class="npa-btn" type="button" data-a="submit"><i class="fa-solid fa-paper-plane"></i> Submit</button>';
      if (can.decide) b += '<button class="npa-btn danger" type="button" data-a="reject"><i class="fa-solid fa-xmark"></i> Reject</button><button class="npa-btn" type="button" data-a="approve"><i class="fa-solid fa-check"></i> Approve</button>';
      if (can.convert) b += '<button class="npa-btn gold" type="button" data-a="convert"><i class="fa-solid fa-right-long"></i> Accepted: make order</button>';
      if (can.deliver) b += '<button class="npa-btn" type="button" data-a="deliver"><i class="fa-solid fa-truck"></i> Create delivery note</button>';
      if (can.invoice) b += '<button class="npa-btn gold" type="button" data-a="invoice"><i class="fa-solid fa-file-invoice"></i> ' + (d.has_deliveries ? 'Invoice services' : 'Create invoice') + '</button>';
      if (d.status !== 'Cancelled' && <?= acc_allowed($pdo, 'control.mail.send') ? 'true' : 'false' ?>) b = '<button class="npa-btn ghost" type="button" data-a="mail"><i class="fa-solid fa-envelope"></i> Email</button>' + b;
      h += '<div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:16px"><a class="npa-btn ghost" href="pdf/download.php?doc=sales_doc&id=' + d.doc_id + '"><i class="fa-solid fa-file-pdf"></i> PDF</a><a class="npa-btn ghost" target="_blank" href="sales/print_sales_doc.php?id=' + d.doc_id + '"><i class="fa-solid fa-print"></i> Print</a>' + b + '</div>';
      var dlg = NPA.openDialog(isOrder ? 'Sales order' : 'Quotation', d.doc_no, NPA.money(d.total, s), h);
      dlg.querySelectorAll('[data-a]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          dlg.close(); var a = btn.dataset.a, id = {doc_id: d.doc_id};
          if (a === 'edit') return edit(d);
          if (a === 'mail') return NPA.mailDoc({title: 'Email ' + d.doc_no, intro: 'To ' + d.customer_name + ': a short note with the ' + (isOrder ? 'sales order' : 'quotation') + ' attached as a PDF.', to: d.customer_email, task: 'mail.document', data: {doc: 'sales_doc', id: d.doc_id}, pdf: d.doc_no + '.pdf', pdfFixed: true});
          if (a === 'invoice') return NPA.reload('accounting/sales_invoice.php', {order: d.doc_id});
          if (a === 'deliver') return NPA.reload('sales/deliveries.php', {order: d.doc_id});
          if (a === 'send') return act('sales.doc.status', Object.assign({action: 'send'}, id), {title: 'Mark ' + d.doc_no + ' as sent?', text: 'Print or e-mail it to the customer.', button: 'Mark sent', doneTitle: 'Sent'});
          if (a === 'submit') return act('sales.doc.status', Object.assign({action: 'submit'}, id), {title: 'Submit ' + d.doc_no + '?', text: 'It goes for approval (or is approved at once if within the automatic limit).', button: 'Submit', doneTitle: 'Submitted'});
          if (a === 'cancel') return act('sales.doc.status', Object.assign({action: 'cancel'}, id), {reason: true, danger: true, title: 'Cancel ' + d.doc_no + '?', text: 'It cannot be reopened.', button: 'Cancel it', sound: false, doneTitle: 'Cancelled'});
          if (a === 'decline') return act('sales.doc.status', Object.assign({action: 'decline'}, id), {reason: true, title: 'Customer declined ' + d.doc_no + '?', text: 'Say why, so you learn what wins orders.', placeholder: 'e.g. Price too high', button: 'Mark declined', sound: false, doneTitle: 'Declined'});
          if (a === 'approve') return act('sales.order.decide', Object.assign({decision: 'approve'}, id), {reason: true, optional: true, title: 'Approve ' + d.doc_no + '?', text: NPA.money(d.total, s) + ' for ' + d.customer_name + '.', placeholder: 'Note (optional)', button: 'Approve', doneTitle: 'Approved'});
          if (a === 'reject') return act('sales.order.decide', Object.assign({decision: 'reject'}, id), {reason: true, danger: true, title: 'Reject ' + d.doc_no + '?', text: 'The maker can edit and resubmit it.', button: 'Reject', sound: false, doneTitle: 'Rejected'});
          if (a === 'convert') return NPA.act('sales.quote.convert', id, {title: 'Customer accepted ' + d.doc_no + '?', text: 'A sales order is created from it (as a draft) for you to check and submit.', button: 'Make the order', doneTitle: 'Order created', onSuccess: function (r) { NPA.reload('sales/sales_orders.php', {open: r.doc_id}); }});
        });
      });
    });
  }
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); view(b.dataset.view); }); });
  var startOpen = <?= (int) ($_GET['open'] ?? 0) ?>; if (startOpen) setTimeout(function () { view(startOpen); }, 60);

  // Editor.
  var form = document.getElementById('sdForm');
  if (!form) return;
  var body = document.getElementById('sdLines'), tpl = document.getElementById('sdRow'), cust = document.getElementById('sdCust'), taxSel = document.getElementById('sdTax'), wh = document.getElementById('sdWh');
  var taxDefault = taxSel.querySelector('option[selected]') ? taxSel.querySelector('option[selected]').value : taxSel.value;
  function priceFor(itemId, opt) { var o = cust.selectedOptions[0], pl = o && o.value ? o.dataset.pl : ''; if (pl && priceMap[pl] && priceMap[pl][itemId] !== undefined) return priceMap[pl][itemId]; return Number(opt.dataset.sale || 0); }
  function calc() {
    var sub = 0, short = 0;
    body.querySelectorAll('tr').forEach(function (tr) {
      var q = num(tr.querySelector('[name="item_qty[]"]').value), r = num(tr.querySelector('[name="item_rate[]"]').value), a = Math.round(q * r * 100) / 100, st = tr.querySelector('select'), av = tr.querySelector('[data-av]');
      tr.querySelector('[data-amt]').textContent = a ? NPA.money(a, sym) : ''; sub += a;
      if (st.value && isOrder) { var have = (stock[st.value] || {})[wh.value] || 0; av.textContent = qty(have) + ' ' + st.selectedOptions[0].dataset.uom + ' in stock'; av.className = 'sd-av ' + (have < q ? 'short' : 'ok'); if (have < q) short++; }
      else av.textContent = '';
    });
    var disc = Math.min(num(form.discount.value), sub), rate = Number((taxSel.selectedOptions[0] || {dataset: {}}).dataset.rate || 0), tax = Math.round((sub - disc) * rate) / 100, total = sub - disc + tax;
    document.getElementById('sdSubT').textContent = NPA.money(sub, sym); document.getElementById('sdTaxT').textContent = NPA.money(tax, sym); document.getElementById('sdTotT').textContent = NPA.money(total, sym);
    var o = cust.selectedOptions[0], w = [];
    if (short) w.push('<span style="color:#dc2626"><i class="fa-solid fa-triangle-exclamation"></i> ' + short + ' line' + (short === 1 ? ' is' : 's are') + ' short of stock in this warehouse</span>');
    if (o && o.value && Number(o.dataset.limit) > 0 && Number(o.dataset.balance) + total > Number(o.dataset.limit)) w.push('<span style="color:#b45309"><i class="fa-solid fa-gauge-high"></i> Above the customer\'s credit limit' + (o.dataset.ctl === 'Block' ? ' (the invoice will need an override)' : '') + '</span>');
    document.getElementById('sdWarn').innerHTML = w.join(' · ');
    return total;
  }
  var editor = INV.lines(body, tpl, document.getElementById('sdAdd'), calc);
  body.addEventListener('change', function (e) {
    if (!e.target.matches('[name="item_stock[]"]')) return;
    var tr = e.target.closest('tr'), o = e.target.selectedOptions[0];
    if (e.target.value) { tr.querySelector('[name="item_desc[]"]').value = o.dataset.name; var p = priceFor(e.target.value, o); if (p) tr.querySelector('[name="item_rate[]"]').value = NPA.moneyText(Number(p).toFixed(2), true); }
    calc();
  });
  cust.addEventListener('change', function () {
    var o = cust.selectedOptions[0];
    if (o && o.value && Number(o.dataset.tax) && taxSel.querySelector('option[value="' + o.dataset.tax + '"]')) taxSel.value = o.dataset.tax; else taxSel.value = taxDefault;
    body.querySelectorAll('tr').forEach(function (tr) { var st = tr.querySelector('select'); if (st.value) { var p = priceFor(st.value, st.selectedOptions[0]); tr.querySelector('[name="item_rate[]"]').value = p ? NPA.moneyText(Number(p).toFixed(2), true) : ''; } });
    document.getElementById('sdCustInfo').textContent = o && o.value ? 'Balance ' + NPA.drcr(o.dataset.balance, sym) + (Number(o.dataset.limit) > 0 ? ' · limit ' + NPA.money(o.dataset.limit, sym) : '') : '';
    calc();
  });
  if (wh) wh.addEventListener('change', calc);
  taxSel.addEventListener('change', calc); form.discount.addEventListener('input', calc);
  form.querySelectorAll('[data-now]').forEach(function (b) { b.addEventListener('click', function () { form.submit_now.value = b.dataset.now; }); });
  NPA.bindForm(form, 'sales.doc.save', page, {
    posting: true, successTitle: 'Saved',
    validate: function () { if (!cust.value) return 'Choose the customer.'; if (calc() <= 0) return 'Add at least one line with a price.'; },
    onSuccess: function (res) { NPA.reload(page, {open: res.doc_id}); }
  });
  function resetForm() { form.reset(); form.doc_id.value = 0; form.submit_now.value = 0; editor.clear(); editor.add(); editor.add(); document.getElementById('sdCustInfo').innerHTML = '&nbsp;'; calc(); }
  function edit(d) {
    resetForm(); editor.clear();
    form.doc_id.value = d.doc_id; cust.value = d.customer_id; cust.dispatchEvent(new Event('change'));
    form.doc_date.value = d.doc_date; form.reference.value = d.reference || ''; form.notes.value = d.notes || ''; form.discount.value = NPA.moneyText(Number(d.discount).toFixed(2), true);
    if (isOrder) { form.expected_date.value = d.expected_date || ''; if (d.warehouse_id) wh.value = d.warehouse_id; } else form.valid_until.value = d.valid_until || '';
    if (d.tax_code_id) taxSel.value = d.tax_code_id;
    d.lines.forEach(function (l) { var r = editor.add(); r.querySelector('select').value = l.item_id || ''; r.querySelector('[name="item_desc[]"]').value = l.description; r.querySelector('[name="item_qty[]"]').value = qty(l.quantity).replace(/,/g, ''); r.querySelector('[name="item_rate[]"]').value = NPA.moneyText(Number(l.rate).toFixed(2), true); });
    calc();
    document.getElementById('sdSub').textContent = 'Editing ' + d.doc_no + (d.status === 'Rejected' ? ' (rejected: ' + (d.decision_note || '') + ')' : '') + '.';
    NPA.modal('sdWrap', {title: 'Edit ' + d.doc_no, width: 1000, onClose: resetForm});
  }
  resetForm();
  document.querySelectorAll('[data-sd-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('sdWrap', {title: isOrder ? 'New sales order' : 'New quotation', width: 1000, onClose: resetForm}); }); });
}());
</script>
    <?php
    acc_end();
}
