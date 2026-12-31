<?php

declare(strict_types=1);

/*
 * NextPrime Administration & Control: tasks ctl.* (v14). Included by accounting/actions.php inside its try block.
 *   ctl.notif.feed / read / list   the bell and the Notifications page (the user's own notifications only)
 *   ctl.approvals.list             what waits for the user's approval, in the open company and the others
 *   ctl.limits.save                automatic approval limits
 *   ctl.insights.run / ai          Smart Insights (insights_lib.php)
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/ctl_lib.php';

switch ($task) {

    case 'ctl.notif.feed': {
        if (current_staff_id() === null) acc_fail('Please sign in again.', 401);
        try {
            ctl_sync($pdo, ($_POST['force'] ?? '') === '1');
        } catch (Throwable $e) {
            error_log('ctl.notif.feed sync: ' . $e->getMessage()); // the bell must never break a page
        }
        acc_out(['unread' => ctl_unread($pdo), 'items' => ctl_list($pdo, 12)]);
    }

    case 'ctl.notif.read': {
        if (current_staff_id() === null) acc_fail('Please sign in again.', 401);
        if (($_POST['all'] ?? '') === '1') {
            $pdo->prepare('UPDATE np_notification SET read_at = NOW() WHERE staff_id = ? AND read_at IS NULL')->execute([current_staff_id()]);
        } else {
            $pdo->prepare('UPDATE np_notification SET read_at = COALESCE(read_at, NOW()) WHERE staff_id = ? AND notif_id = ?')->execute([current_staff_id(), (int) ($_POST['id'] ?? 0)]);
        }
        acc_out(['unread' => ctl_unread($pdo)]);
    }

    case 'ctl.notif.list': {
        acc_need($pdo, 'control.notifications.view');
        $kind = in_array($_POST['kind'] ?? '', ['approval', 'decision', 'daily'], true) ? (string) $_POST['kind'] : null;
        acc_out(['items' => ctl_list($pdo, 300, ($_POST['unread'] ?? '') === '1', $kind), 'unread' => ctl_unread($pdo)]);
    }

    case 'ctl.approvals.list': {
        acc_need($pdo, 'control.approvals.view');
        $company = acc_need_company_row($pdo);
        $others = [];
        foreach (acc_companies($pdo) as $c) {
            if ((int) $c['company_id'] === (int) $company['company_id'] || (int) $c['is_active'] !== 1) continue;
            $n = count(array_filter(ctl_pending($pdo, $c), static fn ($p) => $p['can_decide']));
            if ($n) $others[] = ['company_id' => (int) $c['company_id'], 'name' => $c['name'], 'count' => $n];
        }
        acc_out(['items' => ctl_pending($pdo, $company), 'others' => $others, 'symbol' => $company['currency_symbol']]);
    }

    case 'ctl.limits.save': {
        acc_need($pdo, 'control.approvals.settings');
        $company = acc_need_company_row($pdo);
        $new = [];
        foreach (['so_auto_approve_limit', 'po_auto_approve_limit', 'req_auto_approve_limit'] as $k) {
            $v = in_amount($_POST[$k] ?? 0);
            if ($v < 0) acc_fail('A limit cannot be negative.');
            $new[$k] = $v;
        }
        $pdo->prepare('UPDATE np_company SET so_auto_approve_limit = ?, po_auto_approve_limit = ?, req_auto_approve_limit = ? WHERE company_id = ?')
            ->execute([$new['so_auto_approve_limit'], $new['po_auto_approve_limit'], $new['req_auto_approve_limit'], $company['company_id']]);
        acc_log($pdo, $company, 'company', (int) $company['company_id'], 'update', 'Automatic approval limits changed',
            array_intersect_key($company, $new), $new, true);
        acc_out(['message' => 'Approval limits saved. They apply to documents submitted from now on.']);
    }

    case 'ctl.insights.run':
    case 'ctl.insights.ai': {
        require_once __DIR__ . '/insights_lib.php';
        acc_need($pdo, 'control.insights.view');
        $company = acc_need_company_row($pdo);
        $to = acc_valid_date(in_str('to', 10)) ?? date('Y-m-d');
        $from = acc_valid_date(in_str('from', 10)) ?? date('Y-m-d', strtotime($to . ' -90 days'));
        if ($from > $to) acc_fail('"From" must be on or before "To".');
        $found = ins_run($pdo, $company, $from, $to);
        if ($task === 'ctl.insights.run') {
            acc_out(['insights' => $found, 'from' => $from, 'to' => $to, 'symbol' => $company['currency_symbol'], 'ai' => ins_ai_available($pdo)]);
        }
        acc_out(['summary' => ins_ai_summary($pdo, $company, $found, $from, $to)]);
    }
}
