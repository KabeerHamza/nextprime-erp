<?php

declare(strict_types=1);

// Accounting step 7: Trial Balance for a period (opening, period debit/credit, closing) plus reconciliation checks
// (acc_reconcile): a balanced trial balance alone does not prove the books are right.

require_once __DIR__ . '/acc_lib.php';

if (acc_page_start($pdo, 'trial_balance')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('trial_balance', 'Trial <em>balance</em>', 'Debits and credits of every ledger.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? acc_fy_start_for($company, $to);
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    $view = ($_GET['view'] ?? 'grouped') === 'detailed' ? 'detailed' : 'grouped';
    $showZero = ($_GET['zero'] ?? '0') === '1';

    $tb = acc_trial_balance($pdo, $company, $from, $to);
    $totals = $tb['totals'];
    $diff = round($totals['closing_dr'] - $totals['closing_cr'], 2);
    $balanced = abs($diff) < 0.01;
    $checks = acc_reconcile($pdo, $cid, $to);
    $checksOk = count(array_filter($checks, static fn ($c) => $c[1]));

    $rows = array_values(array_filter($tb['rows'], static fn ($r) => $showZero || abs($r['opening']) > 0.004 || $r['debit'] > 0.004 || $r['credit'] > 0.004 || abs($r['closing']) > 0.004));
    $byPrimary = [];
    foreach ($rows as $r) {
        $byPrimary[$r['primary']][] = $r;
    }

    $cell = static fn (float $v, bool $blank = true): string => abs($v) < 0.005 && $blank ? '' : e(acc_money($v, ''));
    $side = static fn (float $v, string $want): string => ($want === 'dr' ? $v > 0.004 : $v < -0.004) ? e(acc_money(abs($v), '')) : '';

    acc_hero('trial_balance', 'Trial <em>balance</em>',
        'Every ledger\'s opening, movement and closing balance for the period. Income and expense ledgers restart each financial year; earlier results sit in Profit & Loss A/c.',
        $company,
        [
            ['icon' => 'fa-arrow-down', 'label' => 'Closing debit', 'value' => acc_money($totals['closing_dr'], $sym)],
            ['icon' => 'fa-arrow-up', 'label' => 'Closing credit', 'value' => acc_money($totals['closing_cr'], $sym)],
            ['icon' => $balanced ? 'fa-scale-balanced' : 'fa-triangle-exclamation', 'label' => 'Difference', 'value' => acc_money(abs($diff), $sym), 'tone' => $balanced ? 'good' : 'bad', 'note' => $balanced ? 'Debits equal credits' : 'Trial balance does not agree'],
            ['icon' => 'fa-clipboard-check', 'label' => 'Reconciliation', 'value' => $checksOk . ' / ' . count($checks), 'tone' => $checksOk === count($checks) ? 'good' : 'bad', 'note' => $checksOk === count($checks) ? 'All checks pass' : 'See the checks below'],
        ],
        !acc_allowed($pdo, 'finance.reports.export') ? '' : '<a class="npa-btn glass" target="_blank" href="accounting/print_voucher.php?report=tb&amp;from=' . e($from) . '&amp;to=' . e($to) . '&amp;zero=' . ($showZero ? '1' : '0') . '"><i class="fa-solid fa-print"></i> Print</a>'
        . '<button class="npa-btn glass" type="button" id="npaTbCsv"><i class="fa-solid fa-file-csv"></i> CSV</button>'
    );
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Trial balance</h2><p><?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?> · financial year from <?= e(acc_date($tb['fy_start'])) ?></p></div>
    <form class="npa-toolbar" id="npaTbFilter" data-no-ajax="true">
      <input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>">
      <select name="view"><option value="grouped" <?= $view === 'grouped' ? 'selected' : '' ?>>Grouped</option><option value="detailed" <?= $view === 'detailed' ? 'selected' : '' ?>>Ledgers only</option></select>
      <label class="npa-check"><input type="checkbox" name="zero" value="1" <?= $showZero ? 'checked' : '' ?>> Zero balances</label>
      <button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i> Show</button>
    </form></div>
  <div class="npa-table-wrap"><table class="npa-table" id="npaTbTable">
    <thead><tr><th>Particulars</th><th class="r">Opening Dr</th><th class="r">Opening Cr</th><th class="r">Debit</th><th class="r">Credit</th><th class="r">Closing Dr</th><th class="r">Closing Cr</th></tr></thead>
    <tbody>
    <?php
    $ledgerRow = static function (array $r, int $indent) use ($side, $cell): string {
        $name = $r['account_id'] ? '<a href="#" data-statement="' . (int) $r['account_id'] . '"><span class="npa-code">' . e($r['code']) . '</span> ' . e($r['name']) . '</a>' : '<i>' . e($r['name']) . '</i>';
        return '<tr data-csv="' . e(json_encode([$r['code'], $r['name'], $r['group'], round(max($r['opening'], 0), 2), round(max(-$r['opening'], 0), 2), $r['debit'], $r['credit'], round(max($r['closing'], 0), 2), round(max(-$r['closing'], 0), 2)])) . '">'
            . '<td><span class="npa-indent" style="width:' . $indent . 'px"></span>' . $name . '</td>'
            . '<td class="r num">' . $side($r['opening'], 'dr') . '</td><td class="r num">' . $side($r['opening'], 'cr') . '</td>'
            . '<td class="r num">' . $cell($r['debit']) . '</td><td class="r num">' . $cell($r['credit']) . '</td>'
            . '<td class="r num strong">' . $side($r['closing'], 'dr') . '</td><td class="r num strong">' . $side($r['closing'], 'cr') . '</td></tr>';
    };
    if (!$rows && !$tb['special']) {
        echo '<tr><td colspan="7"><div class="npa-empty"><i class="fa-solid fa-scale-balanced"></i><b>Nothing to show</b><span>No ledger has a balance or movement in this period.</span></div></td></tr>';
    }
    if ($view === 'grouped') {
        foreach ($byPrimary as $primary => $list) {
            $sum = ['opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'closing' => 0.0];
            foreach ($list as $r) {
                foreach ($sum as $k => $_) {
                    $sum[$k] += $r[$k];
                }
            }
            echo '<tr class="npa-tree-group primary"><td><i class="fa-solid fa-folder-open" style="color:#8b87f8;margin-right:8px"></i>' . e($primary) . ' <span class="npa-badge mute">' . e($list[0]['nature']) . '</span></td>'
                . '<td class="r num">' . $side($sum['opening'], 'dr') . '</td><td class="r num">' . $side($sum['opening'], 'cr') . '</td>'
                . '<td class="r num">' . $cell($sum['debit']) . '</td><td class="r num">' . $cell($sum['credit']) . '</td>'
                . '<td class="r num">' . $side($sum['closing'], 'dr') . '</td><td class="r num">' . $side($sum['closing'], 'cr') . '</td></tr>';
            foreach ($list as $r) {
                echo $ledgerRow($r, 22);
            }
        }
    } else {
        foreach ($rows as $r) {
            echo $ledgerRow($r, 0);
        }
    }
    foreach ($tb['special'] as $r) {
        echo $ledgerRow($r, $view === 'grouped' ? 0 : 0);
    }
    ?>
    </tbody>
    <tfoot><tr><td>Total</td>
      <td class="r num"><?= e(acc_money($totals['opening_dr'], '')) ?></td><td class="r num"><?= e(acc_money($totals['opening_cr'], '')) ?></td>
      <td class="r num"><?= e(acc_money($totals['debit'], '')) ?></td><td class="r num"><?= e(acc_money($totals['credit'], '')) ?></td>
      <td class="r num"><?= e(acc_money($totals['closing_dr'], $sym)) ?></td><td class="r num"><?= e(acc_money($totals['closing_cr'], $sym)) ?></td></tr></tfoot>
  </table></div>
  <div class="npa-card-b" style="padding-top:14px">
    <div class="npa-note <?= $balanced ? 'good' : 'bad' ?>"><i class="fa-solid <?= $balanced ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
      <span><?= $balanced ? 'The trial balance agrees: closing debits equal closing credits.' : 'The trial balance is out by ' . e(acc_money(abs($diff), $sym)) . '. Check the reconciliation below.' ?>
      <?= abs($tb['opening_difference']) > 0.004 ? ' Opening balances differ by ' . e(acc_money(abs($tb['opening_difference']), $sym)) . ', shown as "Difference in opening balances".' : '' ?></span></div>
  </div>
</section>

<section class="npa-card" style="margin-top:18px">
  <div class="npa-card-h"><div><h2>Reconciliation</h2><p>As at <?= e(acc_date($to)) ?>. A balanced trial balance alone does not prove the records are right.</p></div>
    <span class="npa-badge <?= $checksOk === count($checks) ? 'good' : 'bad' ?>"><?= $checksOk ?> of <?= count($checks) ?> pass</span></div>
  <div class="npa-table-wrap"><table class="npa-table"><tbody>
    <?php foreach ($checks as [$label, $ok, $detail]) : ?>
      <tr><td style="width:44px"><span class="npa-badge <?= $ok ? 'good' : 'bad' ?>"><i class="fa-solid <?= $ok ? 'fa-check' : 'fa-xmark' ?>"></i></span></td><td><b><?= e($label) ?></b><div class="muted" style="font-size:12.5px"><?= e($detail) ?></div></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>

<script>
(function () {
  var page = 'accounting/trial_balance.php';
  document.getElementById('npaTbFilter').addEventListener('submit', function (e) {
    e.preventDefault();
    NPA.reload(page, {from: this.from.value, to: this.to.value, view: this.view.value, zero: this.zero.checked ? '1' : '0'});
  });
  var from = <?= json_encode($from) ?>, to = <?= json_encode($to) ?>;
  document.querySelectorAll('[data-statement]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); NPA.statement(a.dataset.statement, from, to); }); });
  if (document.getElementById('npaTbCsv')) document.getElementById('npaTbCsv').addEventListener('click', function () {
    var lines = [['Code', 'Ledger', 'Group', 'Opening Dr', 'Opening Cr', 'Debit', 'Credit', 'Closing Dr', 'Closing Cr']];
    document.querySelectorAll('#npaTbTable tbody tr[data-csv]').forEach(function (tr) { lines.push(JSON.parse(tr.dataset.csv)); });
    var csv = lines.map(function (l) { return l.map(function (c) { c = String(c == null ? '' : c); return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(','); }).join('\r\n');
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + csv], {type: 'text/csv'}));
    a.download = 'trial-balance-' + from + '-to-' + to + '.csv';
    document.body.appendChild(a); a.click(); a.remove();
  });
}());
</script>
    <?php
    acc_end();
}
