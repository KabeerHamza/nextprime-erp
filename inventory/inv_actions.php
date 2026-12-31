<?php

declare(strict_types=1);

/*
 * NextPrime Inventory: tasks inv.* (2026-10-17). Included by accounting/actions.php inside its try block, so the
 * helpers (acc_fail, acc_out, in_str, in_date, acc_doc_token ...) and the error handling are shared.
 * Stock adjustments follow SoD-04: the person who records a count cannot approve it, unless the company allows
 * self-approval (Company > Security & Controls); each self-approval is flagged on the document and in the edit log.
 */

if (!function_exists('acc_fail')) {
    // Only reachable through accounting/actions.php.
    http_response_code(404);
    exit;
}

switch ($task) {

    // ------------------------------------------------------------ units
    case 'inv.uom.save': {
        acc_need($pdo, 'inventory.items.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['uom_id'] ?? 0);
        $code = strtoupper(in_str('code', 15));
        $name = in_str('name', 60);
        $dec = (int) ($_POST['decimals'] ?? 0);
        if (!preg_match('/^[A-Z0-9.\-]{1,15}$/', $code)) acc_fail('Enter a short unit code, e.g. NOS, KG, CTN.');
        if (mb_strlen($name) < 2) acc_fail('Enter the unit name, e.g. Cartons.');
        if ($dec < 0 || $dec > 3) acc_fail('Decimals can be 0 to 3.');
        $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_uom WHERE company_id = ? AND code = ? AND uom_id <> ?');
        $dupe->execute([$cid, $code, $id]);
        if ((int) $dupe->fetchColumn() > 0) acc_fail('Unit ' . $code . ' already exists.');
        if ($id > 0) {
            $pdo->prepare('UPDATE np_uom SET code = ?, name = ?, decimals = ? WHERE uom_id = ? AND company_id = ?')->execute([$code, $name, $dec, $id, $cid]);
            acc_log($pdo, $company, 'uom', $id, 'update', 'Unit ' . $code . ' updated', null, ['code' => $code, 'name' => $name, 'decimals' => $dec]);
            acc_out(['message' => 'Unit ' . $code . ' updated.']);
        }
        $pdo->prepare('INSERT INTO np_uom (company_id, code, name, decimals) VALUES (?, ?, ?, ?)')->execute([$cid, $code, $name, $dec]);
        acc_log($pdo, $company, 'uom', (int) $pdo->lastInsertId(), 'create', 'Unit ' . $code . ' (' . $name . ') added');
        acc_out(['message' => 'Unit ' . $code . ' added.', 'uom_id' => (int) $pdo->lastInsertId()]);
    }

    // ------------------------------------------------------------ items
    case 'inv.item.save': {
        acc_need($pdo, 'inventory.items.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['item_id'] ?? 0);
        $name = in_str('name', 150);
        $code = strtoupper(in_str('code', 30));
        $uomId = (int) ($_POST['uom_id'] ?? 0);
        $uoms = inv_uoms($pdo, $cid);
        $fields = [
            'name' => $name, 'description' => in_str('description') ?: null, 'category' => in_str('category', 80) ?: null, 'uom_id' => $uomId,
            'sale_price' => in_amount($_POST['sale_price'] ?? 0), 'purchase_price' => in_amount($_POST['purchase_price'] ?? 0), 'reorder_level' => in_qty($_POST['reorder_level'] ?? 0),
        ];
        if (isset($_POST['tracking'])) {
            // Forms without the tracking fields (older pages) leave an item's tracking as it is.
            $fields['tracking'] = in_array($_POST['tracking'], ['None', 'Batch', 'Serial'], true) ? (string) $_POST['tracking'] : 'None';
            $fields['track_expiry'] = !empty($_POST['track_expiry']) && $fields['tracking'] !== 'None' ? 1 : 0;
            $fields['expiry_warn_days'] = max(0, min(3650, (int) ($_POST['expiry_warn_days'] ?? 30)));
        }
        if (($fields['tracking'] ?? '') === 'Serial' && isset($uoms[$uomId]) && (int) $uoms[$uomId]['decimals'] > 0) acc_fail('An item tracked by serial number is counted in whole units: choose a unit without decimals.');
        if (mb_strlen($name) < 2) acc_fail('Enter the item name.');
        if ($code !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\-\/.]{0,29}$/', $code)) acc_fail('Use a short code of letters, numbers or dashes, or leave it blank for the next number.');
        if (!isset($uoms[$uomId])) acc_fail('Choose the unit the item is counted in.');
        if ($fields['sale_price'] < 0 || $fields['purchase_price'] < 0 || $fields['reorder_level'] < 0) acc_fail('Prices and reorder level cannot be negative.');
        $dupe = $pdo->prepare('SELECT SUM(code = ?), SUM(name = ?) FROM np_item WHERE company_id = ? AND item_id <> ?');
        $dupe->execute([$code, $name, $cid, $id]);
        [$codeTaken, $nameTaken] = array_map('intval', $dupe->fetch(PDO::FETCH_NUM));
        if ($code !== '' && $codeTaken) acc_fail('Code ' . $code . ' is already used.');
        if ($nameTaken) acc_fail('An item called "' . $name . '" already exists.');

        $pdo->beginTransaction();
        if ($id > 0) {
            $old = inv_item_in_company($pdo, $cid, $id, false);
            if ((int) $old['uom_id'] !== $uomId) {
                $moved = $pdo->prepare('SELECT COUNT(*) FROM np_stock_move WHERE item_id = ?');
                $moved->execute([$id]);
                if ((int) $moved->fetchColumn() > 0) {
                    $pdo->rollBack();
                    acc_fail('The unit cannot change once the item has stock movements.');
                }
            }
            if (isset($fields['tracking']) && $old['tracking'] !== $fields['tracking'] && abs(inv_on_hand($pdo, $id)) > 0.0005) {
                $pdo->rollBack();
                acc_fail('Batch / serial tracking can only be switched ' . ($fields['tracking'] === 'None' ? 'off' : 'on') . ' while ' . $old['name'] . ' has no stock (now ' . inv_qty(inv_on_hand($pdo, $id)) . ' ' . $old['uom_code'] . ').');
            }
            $fields['code'] = $code !== '' ? $code : $old['code'];
            $set = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($fields)));
            $pdo->prepare("UPDATE np_item SET $set WHERE item_id = :id")->execute($fields + ['id' => $id]);
            acc_log($pdo, $company, 'item', $id, 'update', 'Stock item "' . $old['name'] . '" updated', array_intersect_key($old, $fields), $fields);
            $pdo->commit();
            acc_out(['message' => $name . ' updated.']);
        }
        $fields['code'] = $code !== '' ? $code : acc_next_number($pdo, $cid, 'item', 'IT-');
        $cols = array_keys($fields);
        $pdo->prepare('INSERT INTO np_item (company_id, ' . implode(', ', $cols) . ', created_by) VALUES (:company_id, :' . implode(', :', $cols) . ', :created_by)')
            ->execute($fields + ['company_id' => $cid, 'created_by' => $staff]);
        $newId = (int) $pdo->lastInsertId();
        acc_log($pdo, $company, 'item', $newId, 'create', 'Stock item "' . $name . '" added as ' . $fields['code'], null, $fields);
        $pdo->commit();
        acc_out(['message' => $name . ' added as ' . $fields['code'] . '.', 'item_id' => $newId]);
    }

    case 'inv.item.bulk': {
        // Many items at once (the "Add many items" sheet, typed or pasted from Excel). All rows are checked first;
        // nothing is saved unless every row is good. Optional opening stock per row into one warehouse.
        acc_need($pdo, 'inventory.items.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $uoms = inv_uoms($pdo, $cid);
        $uomByCode = [];
        foreach ($uoms as $u) {
            $uomByCode[strtoupper($u['code'])] = (int) $u['uom_id'];
        }
        $rows = in_lines(['b_name', 'b_code', 'b_category', 'b_uom', 'b_cost', 'b_sale', 'b_reorder', 'b_qty', 'b_track']);
        $existing = $pdo->prepare('SELECT LOWER(name) n, code FROM np_item WHERE company_id = ?');
        $existing->execute([$cid]);
        $existing = $existing->fetchAll();
        $names = array_flip(array_column($existing, 'n'));
        $codes = array_flip(array_column($existing, 'code'));
        $good = [];
        $errors = [];
        $seen = [];
        $seenCodes = [];
        foreach ($rows as $i => $r) {
            $name = mb_substr(trim((string) $r['b_name']), 0, 150);
            $rest = $r;
            unset($rest['b_uom'], $rest['b_track']); // dropdowns always have a value, so they do not make a row 'filled'
            if ($name === '' && trim(implode('', array_map('strval', $rest))) === '') continue;
            $n = $i + 1;
            $code = strtoupper(mb_substr(trim((string) $r['b_code']), 0, 30));
            $uomKey = strtoupper(trim((string) $r['b_uom']));
            $uomId = ctype_digit($uomKey) && isset($uoms[(int) $uomKey]) ? (int) $uomKey : ($uomByCode[$uomKey] ?? 0);
            $qty = in_qty($r['b_qty']);
            if (mb_strlen($name) < 2) { $errors[] = 'Row ' . $n . ': enter the item name.'; continue; }
            if (isset($names[mb_strtolower($name)]) || isset($seen[mb_strtolower($name)])) { $errors[] = 'Row ' . $n . ': "' . $name . '" already exists.'; continue; }
            if ($code !== '' && (!preg_match('/^[A-Z0-9][A-Z0-9\-\/.]{0,29}$/', $code) || isset($codes[$code]) || isset($seenCodes[$code]))) { $errors[] = 'Row ' . $n . ': code ' . $code . ' is not valid or already used.'; continue; }
            if (!$uomId) { $errors[] = 'Row ' . $n . ': unit "' . $r['b_uom'] . '" is not one of ' . implode(', ', array_keys($uomByCode)) . '.'; continue; }
            $cost = in_amount($r['b_cost']);
            $sale = in_amount($r['b_sale']);
            $reorder = in_qty($r['b_reorder']);
            if ($cost < 0 || $sale < 0 || $reorder < 0 || $qty < 0) { $errors[] = 'Row ' . $n . ': numbers cannot be negative.'; continue; }
            if ($qty > 0 && $cost <= 0) { $errors[] = 'Row ' . $n . ': opening stock needs a purchase price (its cost).'; continue; }
            $dec = (int) $uoms[$uomId]['decimals'];
            if (abs(round($qty, $dec) - $qty) > 0.00001) { $errors[] = 'Row ' . $n . ': ' . $uoms[$uomId]['code'] . ' quantities ' . ($dec ? 'allow ' . $dec . ' decimals.' : 'must be whole numbers.'); continue; }
            $track = ['' => 'None', 'NONE' => 'None', 'NO' => 'None', 'BATCH' => 'Batch', 'LOT' => 'Batch', 'SERIAL' => 'Serial', 'S/N' => 'Serial', 'SN' => 'Serial'][strtoupper(trim((string) $r['b_track']))] ?? null;
            if ($track === null) { $errors[] = 'Row ' . $n . ': tracking "' . $r['b_track'] . '" should be None, Batch or Serial.'; continue; }
            if ($track === 'Serial' && $qty > 0) { $errors[] = 'Row ' . $n . ': serial-numbered items need their serial numbers; add their opening stock from the item afterwards.'; continue; }
            if ($track === 'Serial' && $dec > 0) { $errors[] = 'Row ' . $n . ': serial-numbered items use a unit without decimals.'; continue; }
            $seen[mb_strtolower($name)] = true;
            if ($code !== '') $seenCodes[$code] = true;
            $good[] = ['name' => $name, 'code' => $code, 'category' => mb_substr(trim((string) $r['b_category']), 0, 80) ?: null, 'uom_id' => $uomId, 'purchase_price' => $cost, 'sale_price' => $sale, 'reorder_level' => $reorder, 'qty' => $qty, 'tracking' => $track];
        }
        if ($errors) acc_fail(count($errors) . ' row' . (count($errors) === 1 ? ' needs' : 's need') . ' attention: ' . implode(' ', array_slice($errors, 0, 6)) . (count($errors) > 6 ? ' …' : ''));
        if (!$good) acc_fail('Fill in at least one row.');
        if (count($good) > 300) acc_fail('Add at most 300 items at a time.');
        $wh = array_filter($good, static fn ($g) => $g['qty'] > 0) ? inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0)) : null;
        if ($wh && !empty($company['locked_until']) && $company['books_begin'] <= $company['locked_until']) acc_fail('The opening date is in a closed period. Add the items without opening stock, or reopen the period.');

        $pdo->beginTransaction();
        $ins = $pdo->prepare('INSERT INTO np_item (company_id, code, name, category, uom_id, sale_price, purchase_price, reorder_level, tracking, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $withStock = 0;
        foreach ($good as $g) {
            $code = $g['code'] !== '' ? $g['code'] : acc_next_number($pdo, $cid, 'item', 'IT-');
            $ins->execute([$cid, $code, $g['name'], $g['category'], $g['uom_id'], $g['sale_price'], $g['purchase_price'], $g['reorder_level'], $g['tracking'], $staff]);
            $itemId = (int) $pdo->lastInsertId();
            if ($g['qty'] > 0) {
                inv_receive($pdo, $company, $itemId, (int) $wh['warehouse_id'], $g['qty'], $g['purchase_price'], (string) $company['books_begin'], 'Opening', null, null, 'Opening stock');
                $withStock++;
            }
        }
        acc_log($pdo, $company, 'item', null, 'bulk_create', count($good) . ' stock items added at once' . ($withStock ? ', ' . $withStock . ' with opening stock in ' . $wh['name'] : ''), null, ['items' => array_column($good, 'name')]);
        $pdo->commit();
        acc_out(['message' => count($good) . ' stock item' . (count($good) === 1 ? '' : 's') . ' added' . ($withStock ? ', ' . $withStock . ' with opening stock in ' . $wh['name'] : '') . '.']);
    }

    case 'inv.item.toggle': {
        acc_need($pdo, 'inventory.items.manage');
        $company = acc_need_company_row($pdo);
        $item = inv_item_in_company($pdo, (int) $company['company_id'], (int) ($_POST['item_id'] ?? 0), false);
        $new = (int) $item['is_active'] === 1 ? 0 : 1;
        if ($new === 0 && abs(inv_on_hand($pdo, (int) $item['item_id'])) > 0.0005) acc_fail($item['name'] . ' still has stock (' . inv_qty(inv_on_hand($pdo, (int) $item['item_id'])) . ' ' . $item['uom_code'] . '). Sell, transfer or adjust it to zero first.');
        $pdo->prepare('UPDATE np_item SET is_active = ? WHERE item_id = ?')->execute([$new, $item['item_id']]);
        acc_log($pdo, $company, 'item', (int) $item['item_id'], $new ? 'activate' : 'deactivate', 'Stock item "' . $item['name'] . '" ' . ($new ? 'activated' : 'deactivated'));
        acc_out(['message' => $item['name'] . ($new ? ' is active again.' : ' is now inactive.')]);
    }

    case 'inv.item.opening': {
        // Opening stock (Tally: opening balance of a stock item, per godown) dated the day the books begin.
        acc_need($pdo, 'inventory.items.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $item = inv_item_in_company($pdo, $cid, (int) ($_POST['item_id'] ?? 0));
        $wh = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0));
        $qty = in_qty($_POST['qty'] ?? 0);
        $rate = in_amount($_POST['rate'] ?? 0);
        if ($qty < 0 || $rate < 0) acc_fail('Quantity and rate cannot be negative.');
        if ($qty > 0 && $rate <= 0) acc_fail('Enter the cost per unit of the opening stock.');
        inv_check_qty_decimals($item, $qty);
        if (!empty($company['locked_until']) && $company['books_begin'] <= $company['locked_until']) acc_fail('The books are closed up to ' . acc_date($company['locked_until']) . ', which includes the opening date. Reopen the period to change opening stock.');

        $pdo->beginTransaction();
        inv_lock_items($pdo, [(int) $item['item_id']]);
        $old = $pdo->prepare("SELECT COALESCE(SUM(qty), 0) q, COALESCE(MAX(rate), 0) r FROM np_stock_move WHERE item_id = ? AND warehouse_id = ? AND source_type = 'Opening'");
        $old->execute([$item['item_id'], $wh['warehouse_id']]);
        $was = $old->fetch();
        $after = inv_on_hand($pdo, (int) $item['item_id'], (int) $wh['warehouse_id']) - (float) $was['q'] + $qty;
        if ($after < -0.0005 && (int) $company['allow_negative_stock'] !== 1) {
            $pdo->rollBack();
            acc_fail('That opening quantity is less than what has already left ' . $wh['name'] . ' (stock would be ' . inv_qty($after) . ').');
        }
        $pdo->prepare("DELETE ml FROM np_stock_move_lot ml JOIN np_stock_move m ON m.move_id = ml.move_id WHERE m.item_id = ? AND m.warehouse_id = ? AND m.source_type = 'Opening'")->execute([$item['item_id'], $wh['warehouse_id']]);
        $pdo->prepare("DELETE FROM np_stock_move WHERE item_id = ? AND warehouse_id = ? AND source_type = 'Opening'")->execute([$item['item_id'], $wh['warehouse_id']]);
        if ($qty > 0) {
            inv_receive($pdo, $company, (int) $item['item_id'], (int) $wh['warehouse_id'], $qty, $rate, (string) $company['books_begin'], 'Opening', null, 'OPENING', 'Opening stock', inv_lot_spec($_POST['lots'] ?? ''));
        }
        if ($item['tracking'] !== 'None') {
            // Batches or serials already sold out of the old opening stock must still be in the new one.
            $neg = $pdo->prepare('SELECT l.lot_no FROM np_stock_move_lot ml JOIN np_stock_move m ON m.move_id = ml.move_id JOIN np_lot l ON l.lot_id = ml.lot_id WHERE m.item_id = ? AND m.warehouse_id = ? GROUP BY l.lot_id HAVING SUM(ml.qty) < -0.0005');
            $neg->execute([$item['item_id'], $wh['warehouse_id']]);
            $short = $neg->fetchAll(PDO::FETCH_COLUMN);
            if ($short) {
                $pdo->rollBack();
                acc_fail('These batch / serial numbers have already left ' . $wh['name'] . ' and must stay in the opening stock: ' . implode(', ', array_slice($short, 0, 10)) . '.');
            }
        }
        acc_log($pdo, $company, 'item', (int) $item['item_id'], 'opening', 'Opening stock of ' . $item['name'] . ' in ' . $wh['name'] . ' set to ' . inv_qty($qty) . ' ' . $item['uom_code'] . ' @ ' . number_format($rate, 2),
            ['qty' => (float) $was['q'], 'rate' => (float) $was['r']], ['qty' => $qty, 'rate' => $rate]);
        $pdo->commit();
        acc_out(['message' => 'Opening stock of ' . $item['name'] . ' in ' . $wh['name'] . ': ' . inv_qty($qty) . ' ' . $item['uom_code'] . '.']);
    }

    case 'inv.item.ledger': {
        if (!acc_allowed($pdo, 'inventory.items.view') && !acc_allowed($pdo, 'inventory.valuation.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $item = inv_item_in_company($pdo, $cid, (int) ($_POST['item_id'] ?? 0), false);
        $from = acc_valid_date(in_str('from', 10)) ?? acc_fy_start_for($company, date('Y-m-d'));
        $to = acc_valid_date(in_str('to', 10)) ?? date('Y-m-d');
        $wh = (int) ($_POST['warehouse_id'] ?? 0) ?: null;
        $ledger = inv_item_ledger($pdo, $cid, (int) $item['item_id'], $from, $to, $wh);
        acc_out(['item' => $item, 'ledger' => $ledger, 'from' => $from, 'to' => $to, 'symbol' => $company['currency_symbol']]);
    }

    // ------------------------------------------------------------ batches & serials
    case 'inv.lots.available': {
        // Lots of an item in stock in a warehouse, for the "which batch / serial" pickers.
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $item = inv_item_in_company($pdo, $cid, (int) ($_POST['item_id'] ?? 0), false);
        $whId = (int) ($_POST['warehouse_id'] ?? 0);
        if ($whId) inv_warehouse_in_company($pdo, $cid, $whId, false);
        $rows = $item['tracking'] === 'None' ? [] : inv_lot_balances($pdo, (int) $item['item_id'], $whId ?: null);
        $known = [];
        if ($item['tracking'] === 'Batch') {
            $k = $pdo->prepare('SELECT lot_no, mfg_date, expiry_date FROM np_lot WHERE item_id = ? ORDER BY lot_id DESC LIMIT 200');
            $k->execute([$item['item_id']]);
            $known = $k->fetchAll();
        }
        acc_out(['tracking' => $item['tracking'], 'track_expiry' => (int) $item['track_expiry'], 'uom' => $item['uom_code'], 'name' => $item['name'], 'lots' => $rows, 'known' => $known, 'today' => date('Y-m-d')]);
    }

    case 'inv.lot.trace': {
        // Every movement of one batch / serial number: where it came from and where it went.
        if (!acc_allowed($pdo, 'inventory.lots.view') && !acc_allowed($pdo, 'inventory.items.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $st = $pdo->prepare('SELECT l.*, i.code, i.name, i.tracking, u.code AS uom FROM np_lot l JOIN np_item i ON i.item_id = l.item_id JOIN np_uom u ON u.uom_id = i.uom_id WHERE l.lot_id = ? AND l.company_id = ?');
        $st->execute([(int) ($_POST['lot_id'] ?? 0), $cid]);
        $lot = $st->fetch();
        if (!$lot) acc_fail('Batch / serial number not found.', 404);
        $mv = $pdo->prepare("SELECT m.move_date, m.source_type, m.source_id, m.source_no, m.note, w.name AS warehouse_name, ml.qty,
                CASE m.source_type WHEN 'GRN' THEN (SELECT s.name FROM np_grn g JOIN np_supplier s ON s.supplier_id = g.supplier_id WHERE g.grn_id = m.source_id)
                    WHEN 'Sale' THEN (SELECT c.name FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id WHERE v.voucher_id = m.source_id)
                    WHEN 'Return' THEN (SELECT c.name FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id WHERE v.voucher_id = m.source_id)
                    WHEN 'Delivery' THEN (SELECT c.name FROM np_delivery d JOIN np_customer c ON c.customer_id = d.customer_id WHERE d.delivery_id = m.source_id) END AS party
            FROM np_stock_move_lot ml JOIN np_stock_move m ON m.move_id = ml.move_id JOIN np_warehouse w ON w.warehouse_id = m.warehouse_id WHERE ml.lot_id = ? ORDER BY m.move_date, m.move_id");
        $mv->execute([$lot['lot_id']]);
        $moves = $mv->fetchAll();
        $run = 0.0;
        foreach ($moves as &$m) {
            $run = round($run + (float) $m['qty'], 3);
            $m['balance'] = $run;
            $m['source_label'] = INV_SOURCES[$m['source_type']] ?? $m['source_type'];
        }
        unset($m);
        $where = $pdo->prepare('SELECT w.name, ROUND(SUM(ml.qty), 3) q FROM np_stock_move_lot ml JOIN np_stock_move m ON m.move_id = ml.move_id JOIN np_warehouse w ON w.warehouse_id = m.warehouse_id WHERE ml.lot_id = ? GROUP BY w.warehouse_id HAVING q > 0.0005');
        $where->execute([$lot['lot_id']]);
        acc_out(['lot' => $lot, 'moves' => $moves, 'where' => $where->fetchAll(), 'today' => date('Y-m-d')]);
    }

    case 'inv.lot.save': {
        // Correct the manufacture / expiry date of a batch (the number itself never changes once used).
        acc_need($pdo, 'inventory.items.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $st = $pdo->prepare('SELECT l.*, i.name FROM np_lot l JOIN np_item i ON i.item_id = l.item_id WHERE l.lot_id = ? AND l.company_id = ?');
        $st->execute([(int) ($_POST['lot_id'] ?? 0), $cid]);
        $lot = $st->fetch();
        if (!$lot) acc_fail('Batch / serial number not found.', 404);
        $mfg = inv_lot_date($_POST['mfg_date'] ?? null, 'manufacture date');
        $exp = inv_lot_date($_POST['expiry_date'] ?? null, 'expiry date');
        if ($mfg && $exp && $exp < $mfg) acc_fail('The expiry date is before the manufacture date.');
        $pdo->prepare('UPDATE np_lot SET mfg_date = ?, expiry_date = ? WHERE lot_id = ?')->execute([$mfg, $exp, $lot['lot_id']]);
        acc_log($pdo, $company, 'lot', (int) $lot['lot_id'], 'update', 'Dates of ' . $lot['name'] . ' batch ' . $lot['lot_no'] . ' changed', ['mfg_date' => $lot['mfg_date'], 'expiry_date' => $lot['expiry_date']], ['mfg_date' => $mfg, 'expiry_date' => $exp]);
        acc_out(['message' => 'Batch ' . $lot['lot_no'] . ' updated.']);
    }

    // ------------------------------------------------------------ warehouses
    case 'inv.warehouse.save': {
        acc_need($pdo, 'inventory.warehouses.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['warehouse_id'] ?? 0);
        $code = strtoupper(in_str('code', 20));
        $name = in_str('name', 120);
        $address = in_str('address') ?: null;
        if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{0,19}$/', $code)) acc_fail('Enter a short warehouse code, e.g. MAIN, KANO-1.');
        if (mb_strlen($name) < 2) acc_fail('Enter the warehouse name.');
        $dupe = $pdo->prepare('SELECT SUM(code = ?), SUM(name = ?) FROM np_warehouse WHERE company_id = ? AND warehouse_id <> ?');
        $dupe->execute([$code, $name, $cid, $id]);
        [$codeTaken, $nameTaken] = array_map('intval', $dupe->fetch(PDO::FETCH_NUM));
        if ($codeTaken) acc_fail('Code ' . $code . ' is already used.');
        if ($nameTaken) acc_fail('A warehouse called "' . $name . '" already exists.');
        if ($id > 0) {
            $old = inv_warehouse_in_company($pdo, $cid, $id, false);
            $pdo->prepare('UPDATE np_warehouse SET code = ?, name = ?, address = ? WHERE warehouse_id = ?')->execute([$code, $name, $address, $id]);
            acc_log($pdo, $company, 'warehouse', $id, 'update', 'Warehouse "' . $old['name'] . '" updated', array_intersect_key($old, array_flip(['code', 'name', 'address'])), ['code' => $code, 'name' => $name, 'address' => $address]);
            acc_out(['message' => $name . ' updated.']);
        }
        $pdo->prepare('INSERT INTO np_warehouse (company_id, code, name, address) VALUES (?, ?, ?, ?)')->execute([$cid, $code, $name, $address]);
        acc_log($pdo, $company, 'warehouse', (int) $pdo->lastInsertId(), 'create', 'Warehouse "' . $name . '" (' . $code . ') added');
        acc_out(['message' => $name . ' added.']);
    }

    case 'inv.warehouse.toggle': {
        acc_need($pdo, 'inventory.warehouses.manage');
        $company = acc_need_company_row($pdo);
        $wh = inv_warehouse_in_company($pdo, (int) $company['company_id'], (int) ($_POST['warehouse_id'] ?? 0), false);
        $new = (int) $wh['is_active'] === 1 ? 0 : 1;
        if ($new === 0) {
            $left = $pdo->prepare('SELECT COUNT(*) FROM (SELECT item_id FROM np_stock_move WHERE warehouse_id = ? GROUP BY item_id HAVING ABS(SUM(qty)) > 0.0005) x');
            $left->execute([$wh['warehouse_id']]);
            if ((int) $left->fetchColumn() > 0) acc_fail($wh['name'] . ' still holds stock. Transfer it out first.');
            $active = $pdo->prepare('SELECT COUNT(*) FROM np_warehouse WHERE company_id = ? AND is_active = 1');
            $active->execute([$company['company_id']]);
            if ((int) $active->fetchColumn() <= 1) acc_fail('Keep at least one active warehouse.');
        }
        $pdo->prepare('UPDATE np_warehouse SET is_active = ? WHERE warehouse_id = ?')->execute([$new, $wh['warehouse_id']]);
        acc_log($pdo, $company, 'warehouse', (int) $wh['warehouse_id'], $new ? 'activate' : 'deactivate', 'Warehouse "' . $wh['name'] . '" ' . ($new ? 'activated' : 'deactivated'));
        acc_out(['message' => $wh['name'] . ($new ? ' is active again.' : ' is now inactive.')]);
    }

    // ------------------------------------------------------------ transfers
    case 'inv.transfer.save': {
        acc_need($pdo, 'inventory.transfers.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $from = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['from_warehouse_id'] ?? 0));
        $to = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['to_warehouse_id'] ?? 0));
        if ((int) $from['warehouse_id'] === (int) $to['warehouse_id']) acc_fail('Choose two different warehouses.');
        $date = in_date('transfer_date', $company);
        $lines = [];
        foreach (in_lines(['item_id', 'qty', 'lots']) as $row) {
            $itemId = (int) $row['item_id'];
            $qty = in_qty($row['qty']);
            if ($itemId === 0 && $qty == 0) continue;
            if ($itemId === 0) acc_fail('Choose an item on every line that has a quantity.');
            $item = inv_item_in_company($pdo, $cid, $itemId);
            if ($qty <= 0) acc_fail('Enter the quantity to move for ' . $item['name'] . '.');
            inv_check_qty_decimals($item, $qty);
            if (isset($lines[$itemId])) acc_fail($item['name'] . ' is on two lines. Put the whole quantity on one line.');
            $lines[$itemId] = [$item, $qty, $item['tracking'] !== 'None' ? inv_lot_spec($row['lots']) : []];
        }
        if (!$lines) acc_fail('Add at least one item to move.');
        $token = acc_doc_token($pdo, $cid, 'np_stock_transfer', 'transfer_no');

        $pdo->beginTransaction();
        inv_lock_items($pdo, array_keys($lines));
        $no = acc_next_number($pdo, $cid, 'transfer', 'ST-');
        $pdo->prepare('INSERT INTO np_stock_transfer (company_id, transfer_no, transfer_date, from_warehouse_id, to_warehouse_id, notes, post_token, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$cid, $no, $date, $from['warehouse_id'], $to['warehouse_id'], in_str('notes') ?: null, $token, $staff]);
        $tid = (int) $pdo->lastInsertId();
        foreach ($lines as $itemId => [$item, $qty, $lots]) {
            $rate = inv_issue($pdo, $company, $itemId, (int) $from['warehouse_id'], $qty, $date, 'Transfer', $tid, $no, 'To ' . $to['name'], $lots);
            inv_receive($pdo, $company, $itemId, (int) $to['warehouse_id'], $qty, $rate, $date, 'Transfer', $tid, $no, 'From ' . $from['name'], inv_last_lots());
        }
        acc_log($pdo, $company, 'transfer', $tid, 'post', 'Stock transfer ' . $no . ' from ' . $from['name'] . ' to ' . $to['name'], null,
            ['date' => $date, 'lines' => array_map(static fn ($l) => [$l[0]['name'], $l[1]], array_values($lines))]);
        $pdo->commit();
        acc_out(['message' => 'Transfer ' . $no . ': ' . count($lines) . ' item' . (count($lines) === 1 ? '' : 's') . ' moved from ' . $from['name'] . ' to ' . $to['name'] . '.']);
    }

    case 'inv.transfer.get': {
        if (!acc_allowed($pdo, 'inventory.transfers.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $stmt = $pdo->prepare('SELECT t.*, f.name AS from_name, w.name AS to_name, s.staffname FROM np_stock_transfer t JOIN np_warehouse f ON f.warehouse_id = t.from_warehouse_id JOIN np_warehouse w ON w.warehouse_id = t.to_warehouse_id LEFT JOIN staff s ON s.staffID = t.created_by WHERE t.transfer_id = ? AND t.company_id = ?');
        $stmt->execute([(int) ($_POST['transfer_id'] ?? 0), $cid]);
        $t = $stmt->fetch();
        if (!$t) acc_fail('Transfer not found.', 404);
        $lines = $pdo->prepare("SELECT i.item_id, i.code, i.name, i.tracking, u.code AS uom, m.qty, m.rate FROM np_stock_move m JOIN np_item i ON i.item_id = m.item_id JOIN np_uom u ON u.uom_id = i.uom_id WHERE m.source_type = 'Transfer' AND m.source_id = ? AND m.qty > 0 AND m.company_id = ? ORDER BY m.move_id");
        $lines->execute([$t['transfer_id'], $cid]);
        $lines = $lines->fetchAll();
        $lots = inv_doc_lots($pdo, 'Transfer', [(int) $t['transfer_id']], true)[(int) $t['transfer_id']] ?? [];
        foreach ($lines as &$l) {
            $l['lots_text'] = inv_lots_text($lots[(int) $l['item_id']] ?? [], $l['tracking']);
        }
        unset($l);
        acc_out(['transfer' => $t, 'lines' => $lines, 'symbol' => $company['currency_symbol']]);
    }

    // ------------------------------------------------------------ adjustments (physical count)
    case 'inv.adjustment.save': {
        acc_need($pdo, 'inventory.adjustments.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $wh = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0));
        $date = in_date('adjustment_date', $company);
        $reason = in_str('reason', 255);
        if (mb_strlen($reason) < 3) acc_fail('Say why the stock is being adjusted, e.g. "Monthly count" or "Damaged in store".');
        $lines = [];
        foreach (in_lines(['item_id', 'counted', 'lots']) as $row) {
            $itemId = (int) $row['item_id'];
            if ($itemId === 0 && trim((string) $row['counted']) === '') continue;
            if ($itemId === 0) acc_fail('Choose an item on every counted line.');
            if (trim((string) $row['counted']) === '') acc_fail('Enter the counted quantity on every line.');
            $item = inv_item_in_company($pdo, $cid, $itemId);
            $counted = in_qty($row['counted']);
            if ($counted < 0) acc_fail('A counted quantity cannot be negative.');
            inv_check_qty_decimals($item, $counted);
            if (isset($lines[$itemId])) acc_fail($item['name'] . ' is on two lines.');
            $system = inv_on_hand($pdo, $itemId, (int) $wh['warehouse_id']);
            $spec = $item['tracking'] !== 'None' ? inv_lot_spec($row['lots']) : [];
            $diff = round($counted - $system, 3);
            if ($spec && abs($diff) > 0.0005) {
                $sum = $item['tracking'] === 'Serial' ? count($spec) : array_sum(array_map(static fn ($e) => (float) str_replace(',', '', (string) ($e['q'] ?? 0)), $spec));
                if (abs($sum - abs($diff)) > 0.0005) acc_fail('The batches / serials given for ' . $item['name'] . ' add up to ' . inv_qty($sum) . ', but the count ' . ($diff > 0 ? 'found ' . inv_qty($diff) . ' more' : 'is ' . inv_qty(-$diff) . ' short') . '.');
            }
            if ($item['tracking'] === 'Serial' && $diff > 0.0005 && !$spec) acc_fail('Enter the serial numbers of the ' . inv_qty($diff) . ' extra ' . $item['name'] . ' found.');
            $lines[$itemId] = [$item, $system, $counted, abs($diff) > 0.0005 && $spec ? json_encode(array_values($spec)) : null];
        }
        if (!$lines) acc_fail('Add at least one counted item.');
        if (!array_filter($lines, static fn ($l) => abs($l[2] - $l[1]) > 0.0005)) acc_fail('Every count agrees with the system quantity. There is nothing to adjust.');
        $token = acc_doc_token($pdo, $cid, 'np_stock_adjustment', 'adjustment_no');

        $pdo->beginTransaction();
        $no = acc_next_number($pdo, $cid, 'adjustment', 'SA-');
        $pdo->prepare('INSERT INTO np_stock_adjustment (company_id, adjustment_no, adjustment_date, warehouse_id, reason, post_token, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$cid, $no, $date, $wh['warehouse_id'], $reason, $token, $staff]);
        $aid = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO np_stock_adjustment_line (adjustment_id, item_id, system_qty, counted_qty, lot_spec) VALUES (?, ?, ?, ?, ?)');
        foreach ($lines as $itemId => [$item, $system, $counted, $spec]) {
            $ins->execute([$aid, $itemId, $system, $counted, $spec]);
        }
        acc_mail_event($pdo, $company, 'adj', $aid, 'submitted');
        acc_log($pdo, $company, 'adjustment', $aid, 'create', 'Stock count ' . $no . ' recorded for ' . $wh['name'] . ' (awaiting approval)', null,
            ['reason' => $reason, 'lines' => array_map(static fn ($l) => [$l[0]['name'], $l[1], $l[2]], array_values($lines))]);
        $pdo->commit();
        acc_out(['message' => 'Count ' . $no . ' recorded. Someone with approval rights must approve it before stock changes.']);
    }

    case 'inv.adjustment.decide': {
        acc_need($pdo, 'inventory.adjustments.approve');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $approve = ($_POST['decision'] ?? '') === 'approve';
        $note = in_str('reason', 255);
        if (!$approve && mb_strlen($note) < 3) acc_fail('Say why the count is rejected.');

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT a.*, w.name AS warehouse_name FROM np_stock_adjustment a JOIN np_warehouse w ON w.warehouse_id = a.warehouse_id WHERE a.adjustment_id = ? AND a.company_id = ? FOR UPDATE');
        $stmt->execute([(int) ($_POST['adjustment_id'] ?? 0), $cid]);
        $adj = $stmt->fetch();
        if (!$adj) {
            $pdo->rollBack();
            acc_fail('Adjustment not found.', 404);
        }
        if ($adj['status'] !== 'Pending') {
            $pdo->rollBack();
            acc_fail($adj['adjustment_no'] . ' is already ' . strtolower($adj['status']) . '.');
        }
        $self = np_self_approval($company, [$adj['created_by']], 'stock adjustment');
        if ($approve) {
            if (!empty($company['locked_until']) && $adj['adjustment_date'] <= $company['locked_until']) {
                $pdo->rollBack();
                acc_fail('The books are closed up to ' . acc_date($company['locked_until']) . '. Reject this count and record it again with a later date.');
            }
            $lines = $pdo->prepare('SELECT l.*, i.name FROM np_stock_adjustment_line l JOIN np_item i ON i.item_id = l.item_id WHERE l.adjustment_id = ?');
            $lines->execute([$adj['adjustment_id']]);
            $lines = $lines->fetchAll();
            inv_lock_items($pdo, array_column($lines, 'item_id'));
            foreach ($lines as $l) {
                // The variance found at the count is applied, so sales made since the count are not undone.
                $diff = round((float) $l['counted_qty'] - (float) $l['system_qty'], 3);
                if ($diff > 0) {
                    inv_receive($pdo, $company, (int) $l['item_id'], (int) $adj['warehouse_id'], $diff, inv_avg_cost($pdo, (int) $l['item_id']), (string) $adj['adjustment_date'], 'Adjustment', (int) $adj['adjustment_id'], $adj['adjustment_no'], 'Count surplus: ' . $adj['reason'], inv_lot_spec($l['lot_spec'] ?? ''));
                } elseif ($diff < 0) {
                    inv_issue($pdo, $company, (int) $l['item_id'], (int) $adj['warehouse_id'], -$diff, (string) $adj['adjustment_date'], 'Adjustment', (int) $adj['adjustment_id'], $adj['adjustment_no'], 'Count shortage: ' . $adj['reason'], inv_lot_spec($l['lot_spec'] ?? ''));
                }
            }
        }
        $pdo->prepare('UPDATE np_stock_adjustment SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ?, self_approved = ? WHERE adjustment_id = ?')
            ->execute([$approve ? 'Approved' : 'Rejected', $staff, $note ?: null, $self ? 1 : 0, $adj['adjustment_id']]);
        acc_mail_event($pdo, $company, 'adj', (int) $adj['adjustment_id'], 'decided');
        acc_log($pdo, $company, 'adjustment', (int) $adj['adjustment_id'], $approve ? 'approve' : 'reject',
            $adj['adjustment_no'] . ($approve ? ' approved' : ' rejected') . ($self ? ' by the person who recorded it (self-approval allowed by company setting)' : '') . ($note ? ': ' . $note : ''),
            ['status' => 'Pending'], ['status' => $approve ? 'Approved' : 'Rejected', 'self_approved' => $self], $self);
        $pdo->commit();
        acc_out(['message' => $adj['adjustment_no'] . ($approve ? ' approved. Stock in ' . $adj['warehouse_name'] . ' now matches the count.' : ' rejected. Stock was not changed.')]);
    }

    case 'inv.adjustment.get': {
        if (!acc_allowed($pdo, 'inventory.adjustments.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $stmt = $pdo->prepare('SELECT a.*, w.name AS warehouse_name, s.staffname AS created_by_name, d.staffname AS decided_by_name FROM np_stock_adjustment a JOIN np_warehouse w ON w.warehouse_id = a.warehouse_id
            LEFT JOIN staff s ON s.staffID = a.created_by LEFT JOIN staff d ON d.staffID = a.decided_by WHERE a.adjustment_id = ? AND a.company_id = ?');
        $stmt->execute([(int) ($_POST['adjustment_id'] ?? 0), $cid]);
        $adj = $stmt->fetch();
        if (!$adj) acc_fail('Adjustment not found.', 404);
        $lines = $pdo->prepare('SELECT l.*, i.code, i.name, i.tracking, u.code AS uom FROM np_stock_adjustment_line l JOIN np_item i ON i.item_id = l.item_id JOIN np_uom u ON u.uom_id = i.uom_id WHERE l.adjustment_id = ? ORDER BY i.name');
        $lines->execute([$adj['adjustment_id']]);
        $lines = $lines->fetchAll();
        $moved = $adj['status'] === 'Approved' ? (inv_doc_lots($pdo, 'Adjustment', [(int) $adj['adjustment_id']])[(int) $adj['adjustment_id']] ?? []) : [];
        foreach ($lines as &$l) {
            if (isset($moved[(int) $l['item_id']])) {
                $l['lots_text'] = inv_lots_text($moved[(int) $l['item_id']], $l['tracking']);
            } else {
                $spec = $l['lot_spec'] ? (json_decode($l['lot_spec'], true) ?: []) : [];
                $l['lots_text'] = $spec ? ($l['tracking'] === 'Serial' ? 'S/N: ' : 'Batch ') . implode(', ', array_map(static fn ($e) => ($e['no'] ?? ('#' . ($e['lot_id'] ?? ''))) . ($l['tracking'] === 'Serial' ? '' : ' × ' . inv_qty((float) ($e['q'] ?? 0))), $spec)) : ($l['tracking'] !== 'None' && abs((float) $l['counted_qty'] - (float) $l['system_qty']) > 0.0005 ? 'Batches picked automatically (earliest expiry first)' : '');
            }
            unset($l['lot_spec']);
        }
        unset($l);
        acc_out(['adjustment' => $adj, 'lines' => $lines, 'can_decide' => $adj['status'] === 'Pending' && acc_allowed($pdo, 'inventory.adjustments.approve')
            && ((string) $adj['created_by'] !== $staff || (int) $company['allow_self_approval'] === 1)]);
    }
}
