<?php

declare(strict_types=1);

/*
 * NextPrime Inventory & Warehousing: shared helpers (2026-10-17, database/accounting_v4.sql).
 * Every quantity change is one row in np_stock_move: + into a warehouse, - out of it, with the cost per unit at the time.
 * Valuation is weighted average cost per item across all warehouses (perpetual): goods in add qty x purchase rate;
 * goods out leave at the average of the moment, so value on hand = SUM(qty x rate) and average = value / qty.
 * A transfer moves out and in at the same average, so the item's value does not change.
 * Books policy (Tally default, "periodic"): purchases and sales post to the ledgers; stock values are reported here and
 * not posted as cost of sales. Business-rule failures throw RuntimeException; accounting/actions.php shows the message.
 *
 * Batch & serial tracking (v11, database/accounting_v11.sql): an item tracked by Batch or Serial splits every move into
 * np_stock_move_lot rows (signed like the move). Goods in need the batch numbers / serials (a batch defaults to the
 * document number); goods out take the lots chosen, or the earliest expiry first, never an expired batch on a sale and
 * never below zero. A lot spec is a list of ['lot_id' => id] or ['no' => text, 'mfg' => date, 'exp' => date] with 'q'.
 */

require_once __DIR__ . '/../accounting/acc_lib.php';

const INV_SOURCES = ['Opening' => 'Opening stock', 'GRN' => 'Goods receipt', 'Sale' => 'Sales invoice', 'Transfer' => 'Transfer', 'Adjustment' => 'Stock adjustment', 'Reversal' => 'Reversal', 'Delivery' => 'Delivery note', 'Return' => 'Sales return'];

function inv_uoms(PDO $pdo, int $companyId): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_uom WHERE company_id = ? ORDER BY code');
    $stmt->execute([$companyId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int) $row['uom_id']] = $row;
    }
    return $rows;
}

function inv_warehouses(PDO $pdo, int $companyId, bool $activeOnly = false): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_warehouse WHERE company_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY is_active DESC, name');
    $stmt->execute([$companyId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int) $row['warehouse_id']] = $row;
    }
    return $rows;
}

/** Items with unit, quantity on hand, value and average cost (as at $asAt, all warehouses or one). */
function inv_items(PDO $pdo, int $companyId, bool $activeOnly = false, ?string $asAt = null, ?int $warehouseId = null): array
{
    $moveFilter = ($asAt !== null ? ' AND m.move_date <= :asat' : '');
    $stmt = $pdo->prepare(
        "SELECT i.*, u.code AS uom_code, u.name AS uom_name, u.decimals,
                COALESCE(SUM(m.qty), 0) AS qty_all, COALESCE(SUM(m.qty * m.rate), 0) AS value_all,
                COALESCE(SUM(CASE WHEN m.warehouse_id = :wh1 THEN m.qty ELSE 0 END), 0) AS qty_wh
         FROM np_item i
         JOIN np_uom u ON u.uom_id = i.uom_id
         LEFT JOIN np_stock_move m ON m.item_id = i.item_id$moveFilter
         WHERE i.company_id = :cid" . ($activeOnly ? ' AND i.is_active = 1' : '') . '
         GROUP BY i.item_id
         ORDER BY i.name'
    );
    $params = ['cid' => $companyId, 'wh1' => (int) $warehouseId];
    if ($asAt !== null) {
        $params['asat'] = $asAt;
    }
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $qtyAll = round((float) $row['qty_all'], 3);
        $avg = $qtyAll > 0.0005 ? (float) $row['value_all'] / $qtyAll : (float) $row['purchase_price'];
        $qty = $warehouseId ? round((float) $row['qty_wh'], 3) : $qtyAll;
        $row['avg_cost'] = round($avg, 4);
        $row['qty'] = $qty;
        $row['value'] = round($qty * $avg, 2);
        $row['below_reorder'] = (float) $row['reorder_level'] > 0 && $qty < (float) $row['reorder_level'];
        $rows[(int) $row['item_id']] = $row;
    }
    return $rows;
}

function inv_item_in_company(PDO $pdo, int $companyId, int $itemId, bool $mustBeActive = true): array
{
    $stmt = $pdo->prepare('SELECT i.*, u.code AS uom_code, u.decimals FROM np_item i JOIN np_uom u ON u.uom_id = i.uom_id WHERE i.item_id = ? AND i.company_id = ?');
    $stmt->execute([$itemId, $companyId]);
    $row = $stmt->fetch();
    if (!$row || ($mustBeActive && (int) $row['is_active'] !== 1)) {
        throw new RuntimeException('Choose a valid, active stock item.');
    }
    return $row;
}

function inv_warehouse_in_company(PDO $pdo, int $companyId, int $warehouseId, bool $mustBeActive = true): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_warehouse WHERE warehouse_id = ? AND company_id = ?');
    $stmt->execute([$warehouseId, $companyId]);
    $row = $stmt->fetch();
    if (!$row || ($mustBeActive && (int) $row['is_active'] !== 1)) {
        throw new RuntimeException('Choose a valid, active warehouse.');
    }
    return $row;
}

/** Whole numbers for units without decimals (Nos, Pcs); up to the unit's decimals otherwise. */
function inv_check_qty_decimals(array $item, float $qty): void
{
    $dec = (int) ($item['decimals'] ?? 0);
    if (abs(round($qty, $dec) - $qty) > 0.00001) {
        throw new RuntimeException($item['name'] . ' is counted in ' . $item['uom_code'] . ($dec === 0 ? ': use whole numbers.' : ': use at most ' . $dec . ' decimals.'));
    }
}

/** Locks the items' rows so two postings cannot both take the last units (call inside the transaction). */
function inv_lock_items(PDO $pdo, array $itemIds): void
{
    $ids = array_values(array_unique(array_map('intval', array_filter($itemIds))));
    if ($ids) {
        sort($ids);
        $pdo->query('SELECT item_id FROM np_item WHERE item_id IN (' . implode(',', $ids) . ') FOR UPDATE')->fetchAll();
    }
}

function inv_on_hand(PDO $pdo, int $itemId, ?int $warehouseId = null): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(qty), 0) FROM np_stock_move WHERE item_id = ?' . ($warehouseId ? ' AND warehouse_id = ?' : ''));
    $stmt->execute($warehouseId ? [$itemId, $warehouseId] : [$itemId]);
    return round((float) $stmt->fetchColumn(), 3);
}

/** Current weighted average cost of an item; the purchase price when none is on hand. */
function inv_avg_cost(PDO $pdo, int $itemId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(qty), 0), COALESCE(SUM(qty * rate), 0) FROM np_stock_move WHERE item_id = ?');
    $stmt->execute([$itemId]);
    [$qty, $value] = array_map('floatval', $stmt->fetch(PDO::FETCH_NUM));
    if ($qty > 0.0005 && $value > 0) {
        return round($value / $qty, 4);
    }
    $p = $pdo->prepare('SELECT purchase_price FROM np_item WHERE item_id = ?');
    $p->execute([$itemId]);
    return round((float) $p->fetchColumn(), 4);
}

/** Writes one stock move (and its lot split, [[lot_id, qty], ...] signed like the move). Returns the move id. */
function inv_move(PDO $pdo, int $companyId, int $itemId, int $warehouseId, float $qty, float $rate, string $date, string $source, ?int $sourceId, ?string $sourceNo, ?string $note, array $lotSplit = []): int
{
    $pdo->prepare('INSERT INTO np_stock_move (company_id, item_id, warehouse_id, move_date, qty, rate, source_type, source_id, source_no, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$companyId, $itemId, $warehouseId, $date, round($qty, 3), round($rate, 4), $source, $sourceId, $sourceNo, $note === null ? null : mb_substr($note, 0, 255), current_staff_id()]);
    $moveId = (int) $pdo->lastInsertId();
    if ($lotSplit) {
        $ins = $pdo->prepare('INSERT INTO np_stock_move_lot (move_id, lot_id, qty) VALUES (?, ?, ?)');
        foreach ($lotSplit as [$lotId, $q]) {
            $ins->execute([$moveId, $lotId, round($q, 3)]);
        }
    }
    return $moveId;
}

const INV_TRACKING = ['None' => 'Not tracked', 'Batch' => 'Batch / lot number', 'Serial' => 'Serial number per unit'];

/** Tracking settings of an item: tracking, track_expiry, name, uom_code. */
function inv_tracking(PDO $pdo, int $itemId): array
{
    $st = $pdo->prepare('SELECT i.item_id, i.company_id, i.name, i.tracking, i.track_expiry, i.expiry_warn_days, u.code AS uom_code FROM np_item i JOIN np_uom u ON u.uom_id = i.uom_id WHERE i.item_id = ?');
    $st->execute([$itemId]);
    return $st->fetch() ?: ['item_id' => $itemId, 'company_id' => 0, 'name' => 'item', 'tracking' => 'None', 'track_expiry' => 0, 'expiry_warn_days' => 30, 'uom_code' => ''];
}

/** A lot spec posted by a form (JSON text) or already an array; anything else is "none given". */
function inv_lot_spec(mixed $raw): array
{
    if (is_array($raw)) {
        return $raw;
    }
    $raw = trim((string) $raw);
    if ($raw === '' || $raw === '[]') {
        return [];
    }
    $v = json_decode($raw, true);
    if (!is_array($v)) {
        throw new RuntimeException('The batch / serial details of a line could not be read. Open them again and re-enter.');
    }
    return array_values(array_filter($v, 'is_array'));
}

/** Lots of an item with stock in a warehouse (or all warehouses), earliest expiry first. */
function inv_lot_balances(PDO $pdo, int $itemId, ?int $warehouseId = null): array
{
    $st = $pdo->prepare('SELECT l.lot_id, l.lot_no, l.mfg_date, l.expiry_date, ROUND(SUM(ml.qty), 3) AS qty
        FROM np_stock_move_lot ml JOIN np_stock_move m ON m.move_id = ml.move_id JOIN np_lot l ON l.lot_id = ml.lot_id
        WHERE m.item_id = ?' . ($warehouseId ? ' AND m.warehouse_id = ?' : '') . '
        GROUP BY l.lot_id HAVING qty > 0.0005 ORDER BY l.expiry_date IS NULL, l.expiry_date, l.lot_id');
    $st->execute($warehouseId ? [$itemId, $warehouseId] : [$itemId]);
    return $st->fetchAll();
}

function inv_lot_balance(PDO $pdo, int $lotId, ?int $warehouseId = null): float
{
    $st = $pdo->prepare('SELECT COALESCE(SUM(ml.qty), 0) FROM np_stock_move_lot ml JOIN np_stock_move m ON m.move_id = ml.move_id WHERE ml.lot_id = ?' . ($warehouseId ? ' AND m.warehouse_id = ?' : ''));
    $st->execute($warehouseId ? [$lotId, $warehouseId] : [$lotId]);
    return round((float) $st->fetchColumn(), 3);
}

function inv_lot_date(mixed $v, string $what): ?string
{
    $v = trim((string) ($v ?? ''));
    if ($v === '') {
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) {
        throw new RuntimeException('The ' . $what . ' "' . $v . '" is not a valid date.');
    }
    return $v;
}

/**
 * Turns a goods-in lot spec into [[lot_id, qty], ...], creating new batch / serial numbers. Without a spec a batch item
 * goes into a batch named after the document; a serial item must have its serial numbers.
 */
function inv_lots_in(PDO $pdo, array $t, float $qty, array $spec, ?string $defaultBatch, string $date): array
{
    $isSerial = $t['tracking'] === 'Serial';
    $name = $t['name'];
    if (!$spec) {
        if ($isSerial) {
            throw new RuntimeException('Enter the serial numbers of the ' . inv_qty($qty) . ' ' . $name . ' (one per unit).');
        }
        if ((int) $t['track_expiry'] === 1) {
            throw new RuntimeException('Enter the batch number and expiry date of ' . $name . '.');
        }
        $spec = [['no' => $defaultBatch ?: 'OPENING', 'q' => $qty]];
    }
    if ($isSerial && abs($qty - round($qty)) > 0.0005) {
        throw new RuntimeException($name . ' is tracked by serial number, so it is received in whole units.');
    }
    $find = $pdo->prepare('SELECT * FROM np_lot WHERE item_id = ? AND lot_no = ?');
    $byId = $pdo->prepare('SELECT * FROM np_lot WHERE lot_id = ? AND item_id = ?');
    $out = [];
    $seen = [];
    $total = 0.0;
    foreach ($spec as $e) {
        $q = $isSerial ? 1.0 : round((float) str_replace(',', '', (string) ($e['q'] ?? 0)), 3);
        if ($q <= 0) {
            continue;
        }
        if (!empty($e['lot_id'])) {
            $byId->execute([(int) $e['lot_id'], $t['item_id']]);
            $lot = $byId->fetch();
            if (!$lot) {
                throw new RuntimeException('A batch / serial number does not belong to ' . $name . '.');
            }
        } else {
            $no = mb_substr(trim(preg_replace('/s+/', ' ', (string) ($e['no'] ?? ''))), 0, 80);
            if ($no === '') {
                throw new RuntimeException('Enter the ' . ($isSerial ? 'serial' : 'batch') . ' number for every part of ' . $name . '.');
            }
            $mfg = inv_lot_date($e['mfg'] ?? null, 'manufacture date');
            $exp = inv_lot_date($e['exp'] ?? null, 'expiry date');
            if ($mfg && $exp && $exp < $mfg) {
                throw new RuntimeException('Batch ' . $no . ' of ' . $name . ' expires before it was made.');
            }
            $find->execute([$t['item_id'], $no]);
            $lot = $find->fetch();
            if ($lot) {
                if ($exp && $lot['expiry_date'] && $lot['expiry_date'] !== $exp) {
                    throw new RuntimeException(($isSerial ? 'Serial ' : 'Batch ') . $no . ' of ' . $name . ' is already recorded with expiry ' . acc_date($lot['expiry_date']) . '. Use that date or a new number.');
                }
                if (($exp && !$lot['expiry_date']) || ($mfg && !$lot['mfg_date'])) {
                    $pdo->prepare('UPDATE np_lot SET expiry_date = COALESCE(expiry_date, ?), mfg_date = COALESCE(mfg_date, ?) WHERE lot_id = ?')->execute([$exp, $mfg, $lot['lot_id']]);
                    $lot['expiry_date'] = $lot['expiry_date'] ?: $exp;
                }
            } else {
                $pdo->prepare('INSERT INTO np_lot (company_id, item_id, lot_no, mfg_date, expiry_date, created_by) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$t['company_id'], $t['item_id'], $no, $mfg, $exp, current_staff_id()]);
                $lot = ['lot_id' => (int) $pdo->lastInsertId(), 'lot_no' => $no, 'expiry_date' => $exp];
            }
        }
        if ((int) $t['track_expiry'] === 1 && empty($lot['expiry_date'])) {
            throw new RuntimeException('Enter the expiry date of ' . ($isSerial ? 'serial ' : 'batch ') . $lot['lot_no'] . ' of ' . $name . '.');
        }
        $id = (int) $lot['lot_id'];
        if ($isSerial) {
            if (isset($seen[$id])) {
                throw new RuntimeException('Serial ' . $lot['lot_no'] . ' of ' . $name . ' is entered twice.');
            }
            if (inv_lot_balance($pdo, $id) > 0.0005) {
                throw new RuntimeException('Serial ' . $lot['lot_no'] . ' of ' . $name . ' is already in stock.');
            }
        }
        $seen[$id] = ($seen[$id] ?? 0) + $q;
        $total += $q;
    }
    if (abs($total - $qty) > 0.0005) {
        throw new RuntimeException($isSerial
            ? inv_qty($qty) . ' ' . $name . ' need ' . inv_qty($qty) . ' serial numbers; ' . inv_qty($total) . ' entered.'
            : 'The batches of ' . $name . ' add up to ' . inv_qty($total) . ', not ' . inv_qty($qty) . '.');
    }
    foreach ($seen as $id => $q) {
        $out[] = [(int) $id, round($q, 3)];
    }
    return $out;
}

/**
 * Picks the lots for goods out of a warehouse: the ones chosen (spec), or earliest expiry first. Expired batches are
 * skipped by the automatic pick, and refused when $allowExpired is false (sales, deliveries). Returns [[lot_id, qty], ...].
 */
function inv_lots_out(PDO $pdo, array $t, int $warehouseId, float $qty, array $spec, string $date, bool $allowExpired): array
{
    $isSerial = $t['tracking'] === 'Serial';
    $name = $t['name'];
    $wn = $pdo->prepare('SELECT name FROM np_warehouse WHERE warehouse_id = ?');
    $wn->execute([$warehouseId]);
    $whName = (string) $wn->fetchColumn();
    $avail = [];
    foreach (inv_lot_balances($pdo, (int) $t['item_id'], $warehouseId) as $l) {
        $avail[(int) $l['lot_id']] = $l;
    }
    $expired = static fn (array $l) => $l['expiry_date'] && $l['expiry_date'] < $date;
    $out = [];
    if ($spec) {
        $total = 0.0;
        $byNo = [];
        foreach ($avail as $id => $l) {
            $byNo[mb_strtolower($l['lot_no'])] = $id;
        }
        foreach ($spec as $e) {
            $id = !empty($e['lot_id']) ? (int) $e['lot_id'] : ($byNo[mb_strtolower(trim((string) ($e['no'] ?? '')))] ?? 0);
            $q = $isSerial ? 1.0 : round((float) str_replace(',', '', (string) ($e['q'] ?? 0)), 3);
            if ($q <= 0) {
                continue;
            }
            if (!isset($avail[$id])) {
                throw new RuntimeException(($isSerial ? 'Serial ' : 'Batch ') . ($e['no'] ?? '') . ' of ' . $name . ' is not in stock in ' . $whName . '. Reload and choose again.');
            }
            $l = $avail[$id];
            $already = 0.0;
            foreach ($out as $o) {
                if ($o[0] === $id) $already += -$o[1];
            }
            if ($isSerial && $already > 0) {
                throw new RuntimeException('Serial ' . $l['lot_no'] . ' of ' . $name . ' is chosen twice.');
            }
            if ($already + $q > (float) $l['qty'] + 0.0005) {
                throw new RuntimeException('Only ' . inv_qty($l['qty']) . ' ' . $t['uom_code'] . ' of batch ' . $l['lot_no'] . ' (' . $name . ') is in ' . $whName . '.');
            }
            if (!$allowExpired && $expired($l)) {
                throw new RuntimeException(($isSerial ? 'Serial ' : 'Batch ') . $l['lot_no'] . ' of ' . $name . ' expired on ' . acc_date($l['expiry_date']) . ' and cannot be sold. Write it off with a stock adjustment.');
            }
            $out[] = [$id, -$q];
            $total += $q;
        }
        if (abs($total - $qty) > 0.0005) {
            throw new RuntimeException($isSerial
                ? 'Choose ' . inv_qty($qty) . ' serial numbers of ' . $name . '; ' . inv_qty($total) . ' chosen.'
                : 'The batches chosen for ' . $name . ' add up to ' . inv_qty($total) . ', not ' . inv_qty($qty) . '.');
        }
    } else {
        $left = $qty;
        $expiredQty = 0.0;
        foreach ($avail as $id => $l) {
            if ($left <= 0.0005) break;
            if ($expired($l)) {
                $expiredQty += (float) $l['qty'];
                continue;
            }
            $take = min($left, (float) $l['qty']);
            if ($isSerial) $take = 1.0;
            $out[] = [$id, -round($take, 3)];
            $left = round($left - $take, 3);
        }
        if ($left > 0.0005) {
            $have = round($qty - $left, 3);
            throw new RuntimeException('Not enough ' . $name . ' in ' . $whName . ': ' . inv_qty($have) . ' ' . $t['uom_code'] . ' usable, ' . inv_qty($qty) . ' needed'
                . ($expiredQty > 0 ? ' (' . inv_qty($expiredQty) . ' more has expired: write it off with a stock adjustment).' : '.'));
        }
    }
    return $out;
}

/** The lot split of the last inv_issue() (for a transfer, which takes the same lots into the other warehouse). */
function inv_last_lots(?array $set = null): array
{
    static $last = [];
    if ($set !== null) {
        $last = $set;
    }
    return $last;
}

/** Goods in at a cost per unit. $lots: batch / serial spec for tracked items (see inv_lots_in). */
function inv_receive(PDO $pdo, array $company, int $itemId, int $warehouseId, float $qty, float $rate, string $date, string $source, ?int $sourceId, ?string $sourceNo, ?string $note, array $lots = []): void
{
    $t = inv_tracking($pdo, $itemId);
    $split = $t['tracking'] !== 'None' ? inv_lots_in($pdo, $t, abs($qty), $lots, $sourceNo, $date) : [];
    inv_move($pdo, (int) $company['company_id'], $itemId, $warehouseId, abs($qty), $rate, $date, $source, $sourceId, $sourceNo, $note, $split);
}

/**
 * Goods out of a warehouse at the current average cost. Refuses to go below zero unless the company allows negative
 * stock. Returns the cost per unit used.
 */
function inv_issue(PDO $pdo, array $company, int $itemId, int $warehouseId, float $qty, string $date, string $source, ?int $sourceId, ?string $sourceNo, ?string $note, array $lots = []): float
{
    $qty = abs($qty);
    $t = inv_tracking($pdo, $itemId);
    $split = [];
    inv_last_lots([]);
    if ($t['tracking'] !== 'None') {
        // Batch / serial items never go below zero: every unit out must be a unit of a known lot.
        $split = inv_lots_out($pdo, $t, $warehouseId, $qty, $lots, $date, in_array($source, ['Transfer', 'Adjustment'], true));
        inv_last_lots(array_map(static fn ($s) => ['lot_id' => $s[0], 'q' => -$s[1]], $split));
    } elseif ((int) ($company['allow_negative_stock'] ?? 0) !== 1) {
        $have = inv_on_hand($pdo, $itemId, $warehouseId);
        if ($have + 0.0005 < $qty) {
            $n = $pdo->prepare('SELECT i.name, u.code FROM np_item i JOIN np_uom u ON u.uom_id = i.uom_id WHERE i.item_id = ?');
            $n->execute([$itemId]);
            [$name, $uom] = $n->fetch(PDO::FETCH_NUM);
            $w = $pdo->prepare('SELECT name FROM np_warehouse WHERE warehouse_id = ?');
            $w->execute([$warehouseId]);
            throw new RuntimeException('Not enough ' . $name . ' in ' . $w->fetchColumn() . ': ' . inv_qty($have) . ' ' . $uom . ' on hand, ' . inv_qty($qty) . ' needed.');
        }
    }
    $rate = inv_avg_cost($pdo, $itemId);
    inv_move($pdo, (int) $company['company_id'], $itemId, $warehouseId, -$qty, $rate, $date, $source, $sourceId, $sourceNo, $note, $split);
    return $rate;
}

/**
 * Undoes the stock moves of a document (sales invoice, goods receipt, transfer) with opposite moves of type Reversal at
 * the same rates. Taking received goods back out checks that they are still there.
 */
function inv_reverse_source(PDO $pdo, array $company, string $source, int $sourceId, string $date, string $reversalNo): int
{
    $stmt = $pdo->prepare('SELECT * FROM np_stock_move WHERE company_id = ? AND source_type = ? AND source_id = ? ORDER BY move_id');
    $stmt->execute([(int) $company['company_id'], $source, $sourceId]);
    $moves = $stmt->fetchAll();
    inv_lock_items($pdo, array_column($moves, 'item_id'));
    $negativeOk = (int) ($company['allow_negative_stock'] ?? 0) === 1;
    $need = [];
    foreach ($moves as $m) {
        if ((float) $m['qty'] > 0) {
            $key = $m['item_id'] . '|' . $m['warehouse_id'];
            $need[$key] = ($need[$key] ?? 0) + (float) $m['qty'];
        }
    }
    $lotOf = $pdo->prepare('SELECT ml.lot_id, ml.qty, l.lot_no FROM np_stock_move_lot ml JOIN np_lot l ON l.lot_id = ml.lot_id WHERE ml.move_id = ?');
    $splits = [];
    $lotNeed = [];
    foreach ($moves as $m) {
        $lotOf->execute([$m['move_id']]);
        $splits[(int) $m['move_id']] = $lotOf->fetchAll();
        foreach ($splits[(int) $m['move_id']] as $l) {
            if ((float) $l['qty'] > 0) {
                $k = $l['lot_id'] . '|' . $m['warehouse_id'];
                $lotNeed[$k] = [($lotNeed[$k][0] ?? 0) + (float) $l['qty'], $l['lot_no'], (int) $m['item_id']];
            }
        }
    }
    foreach ($lotNeed as $k => [$q, $lotNo, $itemId]) {
        [$lotId, $whId] = array_map('intval', explode('|', $k));
        $have = inv_lot_balance($pdo, $lotId, $whId);
        if ($have + 0.0005 < $q) {
            $n = $pdo->prepare('SELECT name FROM np_item WHERE item_id = ?');
            $n->execute([$itemId]);
            throw new RuntimeException('Cannot reverse: only ' . inv_qty($have) . ' of ' . $n->fetchColumn() . ' batch / serial ' . $lotNo . ' is left where it was received (' . inv_qty($q) . ' needed). Some of it has been sold or moved.');
        }
    }
    if (!$negativeOk) {
        foreach ($need as $key => $qty) {
            [$itemId, $whId] = array_map('intval', explode('|', $key));
            $have = inv_on_hand($pdo, $itemId, $whId);
            if ($have + 0.0005 < $qty) {
                $n = $pdo->prepare('SELECT name FROM np_item WHERE item_id = ?');
                $n->execute([$itemId]);
                throw new RuntimeException('Cannot reverse: only ' . inv_qty($have) . ' of ' . $n->fetchColumn() . ' is left where it was received (' . inv_qty($qty) . ' needed). Some of it has been sold or moved.');
            }
        }
    }
    foreach ($moves as $m) {
        inv_move($pdo, (int) $company['company_id'], (int) $m['item_id'], (int) $m['warehouse_id'], -(float) $m['qty'], (float) $m['rate'], $date, 'Reversal', $sourceId, $reversalNo,
            'Reversal of ' . ($m['source_no'] ?: $source), array_map(static fn ($l) => [(int) $l['lot_id'], -(float) $l['qty']], $splits[(int) $m['move_id']]));
    }
    return count($moves);
}

/**
 * Batch / serial numbers moved by documents: [source_id][item_id] => [['lot_no', 'expiry_date', 'qty' (positive)], ...].
 * $source like 'GRN', 'Sale', 'Delivery', 'Transfer' (only the moves out for a transfer: $outOnly).
 */
function inv_doc_lots(PDO $pdo, string $source, array $sourceIds, bool $outOnly = false): array
{
    $ids = array_values(array_filter(array_map('intval', $sourceIds)));
    if (!$ids) {
        return [];
    }
    $st = $pdo->prepare('SELECT m.source_id, m.item_id, l.lot_no, l.expiry_date, ROUND(SUM(ABS(ml.qty)), 3) AS qty
        FROM np_stock_move m JOIN np_stock_move_lot ml ON ml.move_id = m.move_id JOIN np_lot l ON l.lot_id = ml.lot_id
        WHERE m.source_type = ? AND m.source_id IN (' . implode(',', $ids) . ')' . ($outOnly ? ' AND m.qty < 0' : '') . '
        GROUP BY m.source_id, m.item_id, l.lot_id ORDER BY l.expiry_date IS NULL, l.expiry_date, l.lot_no');
    $st->execute([$source]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[(int) $r['source_id']][(int) $r['item_id']][] = ['lot_no' => $r['lot_no'], 'expiry_date' => $r['expiry_date'], 'qty' => (float) $r['qty']];
    }
    return $out;
}

/** "Batch B12 (exp 03/2027) × 5; B13 × 2" or "S/N: A1, A2, A3" for prints and views. */
function inv_lots_text(array $lots, string $tracking = 'Batch'): string
{
    if (!$lots) {
        return '';
    }
    if ($tracking === 'Serial') {
        return 'S/N: ' . implode(', ', array_column($lots, 'lot_no'));
    }
    return 'Batch ' . implode('; ', array_map(static fn ($l) => $l['lot_no'] . ($l['expiry_date'] ? ' (exp ' . date('m/Y', strtotime($l['expiry_date'])) . ')' : '') . ' × ' . inv_qty($l['qty']), $lots));
}

/** Lots a returned item can come back as: those that went out on the invoice (its own moves or its delivery note). */
function inv_sold_lots(PDO $pdo, int $voucherId, ?int $deliveryId, int $itemId): array
{
    $st = $pdo->prepare("SELECT ml.lot_id, l.lot_no, ROUND(SUM(-ml.qty), 3) AS qty FROM np_stock_move m JOIN np_stock_move_lot ml ON ml.move_id = m.move_id JOIN np_lot l ON l.lot_id = ml.lot_id
        WHERE m.item_id = ? AND m.qty < 0 AND ((m.source_type = 'Sale' AND m.source_id = ?) OR (m.source_type = 'Delivery' AND m.source_id = ?)) GROUP BY ml.lot_id ORDER BY MIN(ml.id)");
    $st->execute([$itemId, $voucherId, (int) $deliveryId]);
    return $st->fetchAll();
}

/** Goods-in spec for a return of $qty: the serials sold that are not back in stock, or the batches sold, in order. */
function inv_return_spec(PDO $pdo, int $voucherId, ?int $deliveryId, int $itemId, float $qty, array $chosen = []): array
{
    $t = inv_tracking($pdo, $itemId);
    if ($t['tracking'] === 'None') {
        return [];
    }
    $sold = inv_sold_lots($pdo, $voucherId, $deliveryId, $itemId);
    if ($chosen) {
        $ok = array_flip(array_map('intval', array_column($sold, 'lot_id')));
        foreach ($chosen as $c) {
            if (!isset($ok[(int) ($c['lot_id'] ?? 0)])) {
                throw new RuntimeException('Only batch / serial numbers sold on this invoice can be returned against it.');
            }
        }
        return $chosen;
    }
    $spec = [];
    $left = $qty;
    foreach ($sold as $l) {
        if ($left <= 0.0005) break;
        if ($t['tracking'] === 'Serial') {
            if (inv_lot_balance($pdo, (int) $l['lot_id']) > 0.0005) continue;
            $spec[] = ['lot_id' => (int) $l['lot_id'], 'q' => 1];
            $left -= 1;
        } else {
            $take = min($left, (float) $l['qty']);
            $spec[] = ['lot_id' => (int) $l['lot_id'], 'q' => $take];
            $left = round($left - $take, 3);
        }
    }
    if ($left > 0.0005 && $spec && $t['tracking'] === 'Batch') {
        $spec[count($spec) - 1]['q'] += $left;
    } elseif ($left > 0.0005) {
        throw new RuntimeException('The batch / serial numbers of ' . $t['name'] . ' sold on this invoice are not known or are already back in stock.');
    }
    return $spec;
}

/** Tracked items whose lot balances do not add up to the stock balance (should be none). */
function inv_lot_mismatches(PDO $pdo, int $companyId): array
{
    $st = $pdo->prepare("SELECT i.item_id, i.name, m.warehouse_id, ROUND(SUM(m.qty), 3) AS qty,
            ROUND(COALESCE((SELECT SUM(ml.qty) FROM np_stock_move_lot ml JOIN np_stock_move m2 ON m2.move_id = ml.move_id WHERE m2.item_id = i.item_id AND m2.warehouse_id = m.warehouse_id), 0), 3) AS lot_qty
        FROM np_item i JOIN np_stock_move m ON m.item_id = i.item_id WHERE i.company_id = ? AND i.tracking <> 'None' GROUP BY i.item_id, m.warehouse_id HAVING ABS(qty - lot_qty) > 0.0005");
    $st->execute([$companyId]);
    return $st->fetchAll();
}

/** Movements of one item (optionally one warehouse) between two dates, with running quantity. */
function inv_item_ledger(PDO $pdo, int $companyId, int $itemId, string $from, string $to, ?int $warehouseId = null): array
{
    $whSql = $warehouseId ? ' AND m.warehouse_id = :wh' : '';
    $open = $pdo->prepare("SELECT COALESCE(SUM(m.qty), 0) q, COALESCE(SUM(m.qty * m.rate), 0) v FROM np_stock_move m WHERE m.company_id = :cid AND m.item_id = :item AND m.move_date < :from$whSql");
    $params = ['cid' => $companyId, 'item' => $itemId, 'from' => $from] + ($warehouseId ? ['wh' => $warehouseId] : []);
    $open->execute($params);
    [$oq, $ov] = array_map('floatval', $open->fetch(PDO::FETCH_NUM));

    $stmt = $pdo->prepare("SELECT m.*, w.name AS warehouse_name, s.staffname FROM np_stock_move m JOIN np_warehouse w ON w.warehouse_id = m.warehouse_id
        LEFT JOIN staff s ON s.staffID = m.created_by
        WHERE m.company_id = :cid AND m.item_id = :item AND m.move_date BETWEEN :from AND :to$whSql ORDER BY m.move_date, m.move_id");
    $stmt->execute($params + ['to' => $to]);
    $running = $oq;
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $running = round($running + (float) $row['qty'], 3);
        $row['balance'] = $running;
        $row['source_label'] = INV_SOURCES[$row['source_type']] ?? $row['source_type'];
        $rows[] = $row;
    }
    return ['opening_qty' => round($oq, 3), 'opening_value' => round($ov, 2), 'entries' => $rows, 'closing_qty' => $running];
}

/** Quantity per item per warehouse (as at a date). [item_id][warehouse_id] => qty */
function inv_qty_matrix(PDO $pdo, int $companyId, ?string $asAt = null): array
{
    $stmt = $pdo->prepare('SELECT item_id, warehouse_id, SUM(qty) q FROM np_stock_move WHERE company_id = ?' . ($asAt ? ' AND move_date <= ?' : '') . ' GROUP BY item_id, warehouse_id');
    $stmt->execute($asAt ? [$companyId, $asAt] : [$companyId]);
    $out = [];
    foreach ($stmt->fetchAll() as $r) {
        $out[(int) $r['item_id']][(int) $r['warehouse_id']] = round((float) $r['q'], 3);
    }
    return $out;
}

/** Quantity without trailing zeros: 12, 12.5, 0.125. */
function inv_qty(float|string|null $qty): string
{
    $q = round((float) $qty, 3);
    $text = number_format(abs($q), 3, '.', ',');
    $text = rtrim(rtrim($text, '0'), '.');
    return ($q < 0 ? '-' : '') . $text;
}

/** <option> list of active items, carrying unit, prices and on-hand for the line editors. */
function inv_item_options(array $items, ?int $selected = null): string
{
    $html = '';
    foreach ($items as $item) {
        if ((int) $item['is_active'] !== 1) {
            continue;
        }
        $html .= '<option value="' . (int) $item['item_id'] . '" data-name="' . e($item['name']) . '" data-uom="' . e($item['uom_code']) . '" data-dec="' . (int) $item['decimals']
            . '" data-track="' . e((string) ($item['tracking'] ?? 'None')) . '" data-exp="' . (int) ($item['track_expiry'] ?? 0) . '" data-sale="' . e((string) $item['sale_price']) . '" data-cost="' . e((string) $item['purchase_price']) . '" data-avg="' . e((string) $item['avg_cost']) . '" data-qty="' . e((string) $item['qty']) . '"'
            . ((int) $item['item_id'] === $selected ? ' selected' : '') . '>' . e($item['code'] . ' · ' . $item['name']) . '</option>';
    }
    return $html;
}

function inv_warehouse_options(array $warehouses, ?int $selected = null, bool $activeOnly = true): string
{
    $html = '';
    foreach ($warehouses as $w) {
        if ($activeOnly && (int) $w['is_active'] !== 1) {
            continue;
        }
        $html .= '<option value="' . (int) $w['warehouse_id'] . '"' . ((int) $w['warehouse_id'] === $selected ? ' selected' : '') . '>' . e($w['name']) . '</option>';
    }
    return $html;
}
