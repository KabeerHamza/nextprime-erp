<?php

declare(strict_types=1);

/*
 * NextPrime Email: tasks mail.* (v15). Included by accounting/actions.php inside its try block.
 *   mail.invoice / statement / reminders.*   emails to customers (queued in the outbox, sent at once when possible)
 *   mail.outbox.*                            the outbox: list, preview, retry, cancel
 *   mail.settings.save / test                automatic reminders, test email
 *   mail.prefs.*                             a user's own email address and which copies they want
 *   mail.tick                                scheduler, called by the portal in the background (and data/mail_cli.php)
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/mail_lib.php';

/** Sends a just-queued email now and words the result for the user. */
function ml_send_now(PDO $pdo, int $id, string $what): array
{
    $ok = ml_deliver($pdo, $id);
    $st = $pdo->prepare('SELECT status, last_error, to_email FROM np_mail WHERE mail_id = ?');
    $st->execute([$id]);
    $m = $st->fetch();
    return ['mail_id' => $id, 'sent' => $ok, 'message' => $ok ? $what . ' sent to ' . $m['to_email'] . '.' : $what . ' is in the outbox but could not be sent yet: ' . $m['last_error'] . ' NextPrime will try again.'];
}

switch ($task) {

    case 'mail.invoice': {
        acc_need($pdo, 'control.mail.send');
        $company = acc_need_company_row($pdo);
        $to = in_str('to', 190);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) acc_fail("Enter the customer's email address.");
        $vid = (int) ($_POST['voucher_id'] ?? 0);
        $id = ml_queue_invoice($pdo, $company, $vid, $to, in_str('note', 1000), ($_POST['attach'] ?? '1') === '1');
        if (($_POST['save_email'] ?? '') === '1') {
            $v = acc_voucher($pdo, (int) $company['company_id'], $vid);
            $pdo->prepare("UPDATE np_customer SET email = ? WHERE customer_id = ? AND (email IS NULL OR email = '')")->execute([$to, $v['customer_id']]);
        }
        acc_log($pdo, $company, 'voucher', $vid, 'email', 'Emailed to ' . $to);
        acc_out(ml_send_now($pdo, $id, 'The document'));
    }

    case 'mail.document': {
        // Quotation / sales order to the customer, purchase order to the supplier, PDF attached.
        acc_need($pdo, 'control.mail.send');
        $company = acc_need_company_row($pdo);
        $doc = (string) ($_POST['doc'] ?? '');
        if (!in_array($doc, ['sales_doc', 'po'], true)) acc_fail('Unknown document.');
        if ($doc === 'po') acc_need($pdo, 'procurement.purchase_orders.view'); elseif (!acc_allowed($pdo, 'sales.orders.view') && !acc_allowed($pdo, 'sales.quotations.view')) acc_fail('You do not have permission for this action.', 403);
        $to = in_str('to', 190);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) acc_fail('Enter the email address.');
        $id = (int) ($_POST['id'] ?? 0);
        $mid = ml_queue_document($pdo, $company, $doc, $id, $to, in_str('note', 1000));
        acc_log($pdo, $company, $doc === 'po' ? 'purchase_order' : 'sales_doc', $id, 'email', 'Emailed to ' . $to . ' with the PDF');
        acc_out(ml_send_now($pdo, $mid, 'The document'));
    }

    case 'mail.statement': {
        acc_need($pdo, 'control.mail.send');
        $company = acc_need_company_row($pdo);
        $to = in_str('to', 190);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) acc_fail("Enter the customer's email address.");
        $cust = (int) ($_POST['customer_id'] ?? 0);
        $id = ml_queue_statement($pdo, $company, $cust, $to, in_str('note', 1000));
        acc_log($pdo, $company, 'customer', $cust, 'email', 'Statement emailed to ' . $to);
        acc_out(ml_send_now($pdo, $id, 'The statement'));
    }

    case 'mail.reminders.list': {
        acc_need($pdo, 'control.mail.view');
        $company = acc_need_company_row($pdo);
        acc_out(['customers' => ml_reminder_candidates($pdo, $company), 'symbol' => $company['currency_symbol'],
            'settings' => ['enabled' => (int) $company['reminder_enabled'], 'after' => (int) $company['reminder_after_days'], 'every' => (int) $company['reminder_every_days'], 'last_run' => $company['reminder_last_run']]]);
    }

    case 'mail.reminders.send': {
        acc_need($pdo, 'control.mail.send');
        $company = acc_need_company_row($pdo);
        $ids = array_map('intval', (array) ($_POST['customer_id'] ?? []));
        if (!$ids) acc_fail('Tick the customers to remind.');
        $sent = 0;
        $queued = 0;
        $skipped = [];
        foreach (ml_reminder_candidates($pdo, $company) as $c) {
            if (!in_array($c['customer_id'], $ids, true)) continue;
            if (!filter_var($c['email'], FILTER_VALIDATE_EMAIL)) { $skipped[] = $c['name'] . ' (no email)'; continue; }
            $id = ml_queue_reminder($pdo, $company, $c, false, in_str('note', 1000));
            ml_deliver($pdo, $id) ? $sent++ : $queued++;
        }
        acc_out(['message' => $sent . ' reminder' . ($sent === 1 ? '' : 's') . ' sent' . ($queued ? ', ' . $queued . ' waiting in the outbox (will retry)' : '') . ($skipped ? '. Skipped: ' . implode(', ', $skipped) : '') . '.']);
    }

    case 'mail.settings.save': {
        acc_need($pdo, 'control.mail.settings');
        $company = acc_need_company_row($pdo);
        $after = (int) ($_POST['reminder_after_days'] ?? 3);
        $every = (int) ($_POST['reminder_every_days'] ?? 7);
        if ($after < 1 || $after > 180 || $every < 1 || $every > 90) acc_fail('Days late: 1 to 180; repeat every 1 to 90 days.');
        $on = ($_POST['reminder_enabled'] ?? '') === '1' ? 1 : 0;
        $pdo->prepare('UPDATE np_company SET reminder_enabled = ?, reminder_after_days = ?, reminder_every_days = ? WHERE company_id = ?')->execute([$on, $after, $every, $company['company_id']]);
        acc_log($pdo, $company, 'company', (int) $company['company_id'], 'update', 'Automatic payment reminders ' . ($on ? 'on: ' . $after . ' days late, every ' . $every . ' days' : 'off'), null, null, true);
        acc_out(['message' => $on ? 'Automatic reminders are on. Customers with an email address are reminded once an invoice is ' . $after . ' days late, then every ' . $every . ' days until paid.' : 'Automatic reminders are off.']);
    }

    case 'mail.test': {
        acc_need($pdo, 'control.mail.settings');
        $company = acc_company($pdo) ?: ['company_id' => null, 'name' => 'NextPrime', 'mailing_name' => '', 'legal_name' => '', 'address' => '', 'city' => '', 'state' => '', 'phone' => '', 'email' => '', 'tax_id' => ''];
        $to = in_str('to', 190);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) acc_fail('Enter the address to send the test to.');
        $intro = 'This is a test from NextPrime. If you can read it, email is set up correctly.';
        $id = ml_queue($pdo, $company['company_id'] ? (int) $company['company_id'] : null, 'test', $to, '', 'NextPrime test email', ml_layout($company, 'Email works', $intro), ml_text('Email works', $intro));
        $res = ml_send_now($pdo, $id, 'The test email');
        if (!$res['sent']) $pdo->prepare('UPDATE np_mail SET next_try_at = NULL WHERE mail_id = ?')->execute([$id]); // a failed test is not retried
        acc_out($res + ['problems' => ml_config_problems(ml_config($pdo))]);
    }

    case 'mail.outbox.list': {
        acc_need($pdo, 'control.mail.view');
        $company = acc_company($pdo);
        $cid = (int) ($company['company_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['Queued', 'Sent', 'Failed', 'Cancelled'], true) ? (string) $_POST['status'] : null;
        $sql = 'SELECT m.mail_id, m.kind, m.to_email, m.to_name, m.subject, m.status, m.attempts, m.last_error, m.next_try_at, m.sent_at, m.created_at, s.staffname FROM np_mail m LEFT JOIN staff s ON s.staffID = m.created_by WHERE (m.company_id = ? OR m.company_id IS NULL)' . ($status ? ' AND m.status = ?' : '') . ' ORDER BY m.mail_id DESC LIMIT 300';
        $st = $pdo->prepare($sql);
        $st->execute($status ? [$cid, $status] : [$cid]);
        $counts = $pdo->prepare('SELECT status, COUNT(*) FROM np_mail WHERE company_id = ? OR company_id IS NULL GROUP BY status');
        $counts->execute([$cid]);
        $cfg = ml_config($pdo);
        acc_out(['mails' => $st->fetchAll(), 'counts' => $counts->fetchAll(PDO::FETCH_KEY_PAIR), 'problems' => ml_config_problems($cfg), 'server' => $cfg['host'] ? $cfg['host'] . ':' . $cfg['port'] : '', 'from' => $cfg['from']]);
    }

    case 'mail.outbox.view': {
        acc_need($pdo, 'control.mail.view');
        $company = acc_company($pdo);
        $st = $pdo->prepare('SELECT * FROM np_mail WHERE mail_id = ? AND (company_id = ? OR company_id IS NULL)');
        $st->execute([(int) ($_POST['mail_id'] ?? 0), (int) ($company['company_id'] ?? 0)]);
        $m = $st->fetch();
        if (!$m) acc_fail('Email not found.', 404);
        acc_out(['mail' => $m]);
    }

    case 'mail.outbox.retry':
    case 'mail.outbox.cancel': {
        acc_need($pdo, $task === 'mail.outbox.retry' ? 'control.mail.settings' : 'control.mail.send');
        $company = acc_company($pdo);
        $st = $pdo->prepare("SELECT * FROM np_mail WHERE mail_id = ? AND (company_id = ? OR company_id IS NULL) AND status IN ('Queued', 'Failed')");
        $st->execute([(int) ($_POST['mail_id'] ?? 0), (int) ($company['company_id'] ?? 0)]);
        $m = $st->fetch();
        if (!$m) acc_fail('Only waiting or failed emails can be ' . ($task === 'mail.outbox.retry' ? 'retried' : 'cancelled') . '.');
        if ($task === 'mail.outbox.cancel') {
            $pdo->prepare("UPDATE np_mail SET status = 'Cancelled', next_try_at = NULL WHERE mail_id = ?")->execute([$m['mail_id']]);
            acc_out(['message' => 'Email cancelled; it will not be sent.']);
        }
        acc_out(ml_send_now($pdo, (int) $m['mail_id'], 'The email'));
    }

    case 'mail.prefs.get': {
        if (current_staff_id() === null) acc_fail('Please sign in again.', 401);
        $st = $pdo->prepare('SELECT email, email_approvals, email_decisions FROM np_staff_pref WHERE staff_id = ?');
        $st->execute([current_staff_id()]);
        acc_out(['prefs' => $st->fetch() ?: ['email' => '', 'email_approvals' => 1, 'email_decisions' => 1]]);
    }

    case 'mail.prefs.save': {
        if (current_staff_id() === null) acc_fail('Please sign in again.', 401);
        $email = in_str('email', 190);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) acc_fail('Enter a valid email address, or leave it empty for no emails.');
        $a = ($_POST['email_approvals'] ?? '') === '1' ? 1 : 0;
        $d = ($_POST['email_decisions'] ?? '') === '1' ? 1 : 0;
        $pdo->prepare('INSERT INTO np_staff_pref (staff_id, email, email_approvals, email_decisions) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE email = VALUES(email), email_approvals = VALUES(email_approvals), email_decisions = VALUES(email_decisions)')
            ->execute([current_staff_id(), $email ?: null, $a, $d]);
        acc_out(['message' => $email === '' ? 'No emails will be sent to you; the bell still shows everything.' : 'Saved. Email copies go to ' . $email . '.']);
    }

    case 'mail.tick': {
        if (current_staff_id() === null) acc_fail('Please sign in again.', 401);
        // At most every two minutes for the whole system, whoever's browser asks.
        $last = (int) ml_setting($pdo, 'mail.last_tick', '0');
        if (time() - $last < 120 && ($_POST['force'] ?? '') !== '1') acc_out(['skipped' => true]);
        ml_setting_save($pdo, 'mail.last_tick', (string) time());
        ml_base_url($pdo);
        acc_out(['tick' => ml_tick($pdo)]);
    }
}
