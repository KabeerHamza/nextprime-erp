<?php

declare(strict_types=1);

/*
 * NextPrime Tax & Compliance (v12, database/accounting_v12.sql): VAT returns and withholding tax.
 *
 * VAT return: the VAT ledgers are the truth. Output VAT = credits less debits on the VAT Output ledger(s) (the system
 * ledger and any ledger a tax code posts to); input VAT = debits less credits on VAT Input. A return takes every such
 * line dated up to the period end that is not yet in a return (so a late entry for an earlier month lands in the next
 * return and is shown as "from earlier periods"), and the supply values of the documents behind them (taxable,
 * zero-rated, exempt sales; purchases with VAT). Filing posts the settlement voucher VR-: Dr VAT Output, Cr VAT Input,
 * the difference to VAT Payable, and marks the lines and documents with the return.
 *
 * Withholding tax: deducted on a supplier payment (Dr supplier gross, Cr bank net, Cr WHT Payable) and remitted later
 * with a tax payment voucher TP- (Dr WHT Payable, Cr bank) that marks the deductions it covers.
 */

require_once __DIR__ . '/../accounting/acc_lib.php';

/** VAT ledgers: ['output' => [account_id...], 'input' => [account_id...]]. */
function tax_vat_accounts(PDO $pdo, int $cid): array
{
    $out = [];
    $in = [];
    $st = $pdo->prepare("SELECT account_id, system_key FROM np_account WHERE company_id = ? AND system_key IN ('vat_output', 'vat_input')");
    $st->execute([$cid]);
    foreach ($st->fetchAll() as $a) {
        if ($a['system_key'] === 'vat_output') $out[] = (int) $a['account_id']; else $in[] = (int) $a['account_id'];
    }
    $tc = $pdo->prepare('SELECT DISTINCT account_id FROM np_tax_code WHERE company_id = ? AND account_id IS NOT NULL');
    $tc->execute([$cid]);
    foreach ($tc->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (!in_array((int) $id, $in, true) && !in_array((int) $id, $out, true)) $out[] = (int) $id;
    }
    return ['output' => $out, 'input' => $in];
}

/** Where the next return starts: the day after the last filed return, or the day the books begin. */
function tax_vat_next_from(PDO $pdo, array $company): string
{
    $st = $pdo->prepare("SELECT MAX(period_to) FROM np_vat_return WHERE company_id = ? AND status <> 'Reversed'");
    $st->execute([(int) $company['company_id']]);
    $last = $st->fetchColumn();
    return $last ? date('Y-m-d', strtotime($last . ' +1 day')) : (string) $company['books_begin'];
}

/**
 * The open VAT position up to $to: ledger lines not yet in a return, and the documents behind the supply values.
 * Returns totals, the lines (detail schedules) and the voucher ids to mark when filing.
 */
function tax_vat_position(PDO $pdo, array $company, string $to, ?int $returnId = null): array
{
    $cid = (int) $company['company_id'];
    $acc = tax_vat_accounts($pdo, $cid);
    $ids = array_merge($acc['output'], $acc['input']);
    $from = $returnId ? null : tax_vat_next_from($pdo, $company);
    $res = ['from' => $from, 'to' => $to, 'output_vat' => 0.0, 'input_vat' => 0.0, 'sales_standard' => 0.0, 'sales_zero' => 0.0, 'sales_exempt' => 0.0, 'purchases_taxed' => 0.0,
        'output' => [], 'input' => [], 'line_ids' => [], 'voucher_ids' => [], 'late' => 0];
    if ($ids) {
        $where = $returnId ? 'l.vat_return_id = :rid' : 'l.vat_return_id IS NULL AND v.voucher_date <= :to';
        $st = $pdo->prepare("SELECT l.line_id, l.account_id, l.debit, l.credit, v.voucher_id, v.voucher_no, v.voucher_type, v.voucher_date, v.subtotal, v.discount, v.reference,
                COALESCE(c.name, s.name) AS party, COALESCE(c.tax_id, s.tax_id) AS party_tin, t.code AS tax_code
            FROM np_voucher_line l JOIN np_voucher v ON v.voucher_id = l.voucher_id
            LEFT JOIN np_customer c ON c.customer_id = v.customer_id LEFT JOIN np_supplier s ON s.supplier_id = v.supplier_id LEFT JOIN np_tax_code t ON t.tax_code_id = v.tax_code_id
            WHERE l.company_id = :cid AND l.account_id IN (" . implode(',', $ids) . ") AND v.status IN ('Posted', 'Reversed') AND v.voucher_type <> 'VatReturn' AND $where
            ORDER BY v.voucher_date, v.voucher_id, l.line_id");
        $st->execute(['cid' => $cid] + ($returnId ? ['rid' => $returnId] : ['to' => $to]));
        foreach ($st->fetchAll() as $l) {
            $isOut = in_array((int) $l['account_id'], $acc['output'], true);
            $vat = $isOut ? (float) $l['credit'] - (float) $l['debit'] : (float) $l['debit'] - (float) $l['credit'];
            $late = $from && $l['voucher_date'] < $from;
            $res[$isOut ? 'output_vat' : 'input_vat'] += $vat;
            $res[$isOut ? 'output' : 'input'][] = ['date' => $l['voucher_date'], 'no' => $l['voucher_no'], 'type' => $l['voucher_type'], 'voucher_id' => (int) $l['voucher_id'], 'party' => (string) $l['party'],
                'tin' => (string) $l['party_tin'], 'ref' => (string) $l['reference'], 'code' => (string) $l['tax_code'], 'vat' => round($vat, 2), 'late' => $late];
            $res['line_ids'][] = (int) $l['line_id'];
            if ($late) $res['late']++;
        }
    }

    // Supply values: invoices, credit notes and bills (and reversals of them) not yet in a return, including exempt ones.
    $where = $returnId ? 'v.vat_return_id = :rid' : 'v.vat_return_id IS NULL AND v.voucher_date <= :to';
    $st = $pdo->prepare("SELECT v.voucher_id, v.voucher_type, v.subtotal, v.discount, v.tax_amount, v.tax_rate, t.kind, o.voucher_type AS orig_type, o.subtotal AS o_sub, o.discount AS o_disc, o.tax_amount AS o_tax, o.tax_rate AS o_rate, ot.kind AS o_kind
        FROM np_voucher v LEFT JOIN np_tax_code t ON t.tax_code_id = v.tax_code_id LEFT JOIN np_voucher o ON o.voucher_id = v.reversal_of LEFT JOIN np_tax_code ot ON ot.tax_code_id = o.tax_code_id
        WHERE v.company_id = :cid AND v.status IN ('Posted', 'Reversed') AND $where
          AND (v.voucher_type IN ('Sales', 'CreditNote', 'Purchase') OR (v.voucher_type = 'Reversal' AND o.voucher_type IN ('Sales', 'CreditNote', 'Purchase')))");
    $st->execute(['cid' => $cid] + ($returnId ? ['rid' => $returnId] : ['to' => $to]));
    foreach ($st->fetchAll() as $v) {
        $rev = $v['voucher_type'] === 'Reversal';
        $type = $rev ? $v['orig_type'] : $v['voucher_type'];
        $net = $rev ? (float) $v['o_sub'] - (float) $v['o_disc'] : (float) $v['subtotal'] - (float) $v['discount'];
        $kind = $rev ? $v['o_kind'] : $v['kind'];
        $taxed = (float) ($rev ? $v['o_tax'] : $v['tax_amount']) > 0;
        if (!$kind) $kind = $taxed ? 'Standard' : 'Exempt';
        $sign = ($type === 'CreditNote' ? -1 : 1) * ($rev ? -1 : 1);
        if ($type === 'Purchase') {
            if ($taxed) $res['purchases_taxed'] += $sign * $net;
        } else {
            $res[['Standard' => 'sales_standard', 'Zero-rated' => 'sales_zero', 'Exempt' => 'sales_exempt'][$kind] ?? 'sales_standard'] += $sign * $net;
        }
        $res['voucher_ids'][] = (int) $v['voucher_id'];
    }
    foreach (['output_vat', 'input_vat', 'sales_standard', 'sales_zero', 'sales_exempt', 'purchases_taxed'] as $k) {
        $res[$k] = round($res[$k], 2);
    }
    $res['net_vat'] = round($res['output_vat'] - $res['input_vat'], 2);
    return $res;
}

/** VAT Payable ledger balance: positive = owed to the tax office, negative = credit carried forward. */
function tax_vat_payable_balance(PDO $pdo, int $cid): float
{
    $st = $pdo->prepare("SELECT COALESCE(SUM(l.credit - l.debit), 0) FROM np_voucher_line l JOIN np_account a ON a.account_id = l.account_id JOIN np_voucher v ON v.voucher_id = l.voucher_id
        WHERE a.company_id = ? AND a.system_key = 'vat_payable' AND v.status IN ('Posted', 'Reversed')");
    $st->execute([$cid]);
    return round((float) $st->fetchColumn(), 2);
}

/** Returns with what was paid on each. */
function tax_vat_returns(PDO $pdo, int $cid): array
{
    $st = $pdo->prepare("SELECT r.*, v.voucher_no, s.staffname AS filed_by_name,
            COALESCE((SELECT SUM(p.total) FROM np_voucher p WHERE p.vat_return_id = r.return_id AND p.voucher_type = 'TaxPayment' AND p.status = 'Posted'), 0) AS paid
        FROM np_vat_return r LEFT JOIN np_voucher v ON v.voucher_id = r.voucher_id LEFT JOIN staff s ON s.staffID = r.filed_by
        WHERE r.company_id = ? ORDER BY r.period_to DESC, r.return_id DESC");
    $st->execute([$cid]);
    return array_map(static function ($r) {
        $r['paid'] = round((float) $r['paid'], 2);
        $r['to_pay'] = max(round((float) $r['net_vat'] - $r['paid'], 2), 0.0);
        return $r;
    }, $st->fetchAll());
}

/** Supplier payments with WHT deducted (filters: from, to, supplier_id, open_only). */
function tax_wht_deductions(PDO $pdo, int $cid, array $f = []): array
{
    $sql = "SELECT v.voucher_id, v.voucher_no, v.voucher_date, v.total AS gross, v.wht_base, v.wht_rate, v.wht_amount, v.status, v.reference, v.wht_remit_voucher_id,
            s.supplier_id, s.name AS supplier, s.tax_id, s.code AS supplier_code, w.code AS wht_code, w.name AS wht_name, w.authority, r.voucher_no AS remit_no, r.voucher_date AS remit_date, r.reference AS remit_ref
        FROM np_voucher v JOIN np_supplier s ON s.supplier_id = v.supplier_id LEFT JOIN np_wht_code w ON w.wht_code_id = v.wht_code_id
        LEFT JOIN np_voucher r ON r.voucher_id = v.wht_remit_voucher_id
        WHERE v.company_id = ? AND v.voucher_type = 'Payment' AND v.wht_amount > 0";
    $p = [$cid];
    if (!empty($f['open_only'])) $sql .= " AND v.status = 'Posted' AND v.wht_remit_voucher_id IS NULL";
    if (!empty($f['from'])) { $sql .= ' AND v.voucher_date >= ?'; $p[] = $f['from']; }
    if (!empty($f['to'])) { $sql .= ' AND v.voucher_date <= ?'; $p[] = $f['to']; }
    if (!empty($f['supplier_id'])) { $sql .= ' AND v.supplier_id = ?'; $p[] = (int) $f['supplier_id']; }
    $st = $pdo->prepare($sql . ' ORDER BY v.voucher_date, v.voucher_id');
    $st->execute($p);
    return $st->fetchAll();
}

function tax_wht_codes(PDO $pdo, int $cid, bool $activeOnly = false): array
{
    $st = $pdo->prepare('SELECT * FROM np_wht_code WHERE company_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY is_active DESC, code');
    $st->execute([$cid]);
    $out = [];
    foreach ($st->fetchAll() as $w) {
        $out[(int) $w['wht_code_id']] = $w;
    }
    return $out;
}

/** The usual "period to" of the next return: the end of the month it starts in (monthly returns). */
function tax_default_period_to(string $from): string
{
    return date('Y-m-t', strtotime($from));
}
