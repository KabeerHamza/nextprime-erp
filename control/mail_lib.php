<?php

declare(strict_types=1);

/*
 * NextPrime Email (v15, database/accounting_v15.sql).
 *   Sending: a small SMTP client (SSL on 465, STARTTLS when offered, AUTH LOGIN) using the server set in
 *   System Settings › Notifications. Every email is first written to np_mail (the outbox), then sent; failures are
 *   retried later (1, 5, 30 minutes, 2 and 6 hours) by the scheduler (ml_tick) and can be retried by hand.
 *   Customer emails: invoice / credit note with a private link to the document, statement of account, payment reminder.
 *   Staff emails: copies of approval requests and decisions for staff who switched them on (np_staff_pref).
 *   Attachments (v16): PDFs made by pdf/pdf_lib.php, stored on the email as references and made when it is sent.
 */

require_once __DIR__ . '/ctl_lib.php';
require_once __DIR__ . '/../administration/settings/settings_functions.php';

// ---------------------------------------------------------------- settings
// Read and written here without get_setting / save_setting: those run CREATE TABLE IF NOT EXISTS, and in MySQL any
// DDL silently commits an open transaction. Email is queued from inside document transactions, so it must not.

function ml_setting(PDO $pdo, string $key, string $default = ''): string
{
    $st = $pdo->prepare('SELECT setting_value, is_secret FROM settings WHERE setting_key = ? LIMIT 1');
    $st->execute([$key]);
    $row = $st->fetch();
    if (!$row) return $default;
    return (int) $row['is_secret'] === 1 ? decrypt_setting_value((string) $row['setting_value']) : (string) $row['setting_value'];
}

function ml_setting_save(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare("INSERT INTO settings (setting_key, setting_value, setting_group, is_secret) VALUES (?, ?, 'notifications', 0) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$key, $value]);
}

// ---------------------------------------------------------------- SMTP

function ml_config(PDO $pdo): array
{
    return ['host' => trim(ml_setting($pdo, 'mail.host')), 'port' => (int) ml_setting($pdo, 'mail.port', '587'), 'user' => ml_setting($pdo, 'mail.username'), 'pass' => ml_setting($pdo, 'mail.password'),
        'from' => trim(ml_setting($pdo, 'mail.from_address')), 'from_name' => ml_setting($pdo, 'mail.from_name', 'NextPrime'), 'security' => ml_setting($pdo, 'mail.encryption', 'auto') ?: 'auto', 'provider' => ml_setting($pdo, 'mail.provider', 'smtp')];
}

/** What is missing before email can be sent (empty when ready). */
function ml_config_problems(array $c): array
{
    $p = [];
    if ($c['provider'] !== 'smtp') $p[] = 'only SMTP sending is supported: set "Email provider" to SMTP (SendGrid, Mailgun and Microsoft 365 all offer SMTP)';
    if ($c['host'] === '' || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$|^localhost$|^\d{1,3}(\.\d{1,3}){3}$/i', $c['host'])) $p[] = 'the SMTP host is not set (e.g. smtp.gmail.com)';
    if ($c['port'] < 1 || $c['port'] > 65535) $p[] = 'the SMTP port is not valid (usually 587 or 465)';
    if (!filter_var($c['from'], FILTER_VALIDATE_EMAIL)) $p[] = 'the "From email address" is not set';
    if ($c['user'] !== '' && $c['pass'] === '') $p[] = 'the SMTP password is missing (or was saved on another installation: enter it again)';
    return $p;
}

function ml_header(string $text): string
{
    return preg_match('/[^\x20-\x7e]/', $text) ? '=?UTF-8?B?' . base64_encode($text) . '?=' : $text;
}

/** Sends one message. Throws RuntimeException with the server's reply when something fails. */
function ml_smtp_send(array $c, string $to, string $toName, string $subject, string $html, string $text, array $files = []): void
{
    $secure = $c['security'] === 'ssl' || ($c['security'] === 'auto' && $c['port'] === 465);
    $errno = 0;
    $errstr = '';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $fp = @stream_socket_client(($secure ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'], $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException('Cannot connect to ' . $c['host'] . ':' . $c['port'] . ' (' . ($errstr ?: 'no reply') . ')');
    stream_set_timeout($fp, 20);
    $read = static function () use ($fp): string {
        $all = '';
        while (($line = fgets($fp, 2048)) !== false) {
            $all .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $all;
    };
    $cmd = static function (?string $line, array $ok) use ($fp, $read): string {
        if ($line !== null) fwrite($fp, $line . "\r\n");
        $r = $read();
        if (!in_array((int) substr($r, 0, 3), $ok, true)) {
            throw new RuntimeException('Mail server said: ' . trim(preg_replace('/\s+/', ' ', $r) ?: 'nothing'));
        }
        return $r;
    };
    try {
        $cmd(null, [220]);
        $host = preg_replace('/[^a-z0-9.-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        $ehlo = $cmd('EHLO ' . $host, [250]);
        if (!$secure && $c['security'] !== 'none' && stripos($ehlo, 'STARTTLS') !== false) {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('Could not start a secure (TLS) connection.');
            $ehlo = $cmd('EHLO ' . $host, [250]);
        } elseif ($c['security'] === 'tls') {
            throw new RuntimeException('The server does not offer STARTTLS. Choose SSL/TLS on port 465, or "None".');
        }
        if ($c['user'] !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($c['user']), [334]);
            try {
                $cmd(base64_encode($c['pass']), [235]);
            } catch (RuntimeException $e) {
                throw new RuntimeException('The mail server refused the username or password.');
            }
        }
        $cmd('MAIL FROM:<' . $c['from'] . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $b = 'np' . bin2hex(random_bytes(8));
        $domain = substr(strrchr($c['from'], '@') ?: '@localhost', 1);
        $alt = '--' . $b . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) . "\r\n"
            . '--' . $b . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "\r\n--" . $b . "--\r\n";
        $msg = 'Date: ' . date('r') . "\r\n" . 'From: ' . ml_header($c['from_name'] ?: 'NextPrime') . ' <' . $c['from'] . ">\r\n" . 'To: ' . ($toName !== '' ? ml_header($toName) . ' ' : '') . '<' . $to . ">\r\n"
            . 'Subject: ' . ml_header($subject) . "\r\n" . 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . ">\r\nMIME-Version: 1.0\r\nX-Mailer: NextPrime\r\n";
        if ($files) {
            // multipart/mixed: the text and HTML versions, then each file.
            $m = 'nm' . bin2hex(random_bytes(8));
            $msg .= 'Content-Type: multipart/mixed; boundary="' . $m . "\"\r\n\r\n--" . $m . "\r\nContent-Type: multipart/alternative; boundary=\"" . $b . "\"\r\n\r\n" . $alt;
            foreach ($files as [$name, $mime, $bytes]) {
                $safe = str_replace(['"', "\r", "\n"], '', $name);
                $msg .= '--' . $m . "\r\nContent-Type: " . $mime . '; name="' . $safe . "\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . $safe . "\"\r\n\r\n" . chunk_split(base64_encode($bytes)) . "\r\n";
            }
            $msg .= '--' . $m . "--\r\n";
        } else {
            $msg .= 'Content-Type: multipart/alternative; boundary="' . $b . "\"\r\n\r\n" . $alt;
        }
        fwrite($fp, $msg . "\r\n.\r\n"); // base64 bodies never start a line with a dot, so no dot-stuffing is needed
        $cmd(null, [250]);
        fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

// ---------------------------------------------------------------- outbox

/** Absolute address of the portal for links in emails (remembered from the last web request, for the scheduler). */
function ml_base_url(PDO $pdo): string
{
    if (!empty($_SERVER['HTTP_HOST']) && PHP_SAPI !== 'cli') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $root = rtrim(str_replace('\\', '/', dirname(dirname((string) $_SERVER['SCRIPT_NAME']))), '/');
        $url = $scheme . '://' . $_SERVER['HTTP_HOST'] . $root . '/';
        if (ml_setting($pdo, 'mail.base_url') !== $url) ml_setting_save($pdo, 'mail.base_url', $url);
        return $url;
    }
    return ml_setting($pdo, 'mail.base_url', 'http://localhost/nextPrime/');
}

function ml_queue(PDO $pdo, ?int $cid, string $kind, string $to, string $toName, string $subject, string $html, string $text, ?string $refType = null, ?int $refId = null, array $attach = []): int
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('"' . $to . '" is not an email address.');
    $pdo->prepare('INSERT INTO np_mail (company_id, kind, to_email, to_name, subject, body_html, body_text, attachments, ref_type, ref_id, next_try_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)')
        ->execute([$cid, $kind, $to, mb_substr($toName, 0, 190) ?: null, mb_substr($subject, 0, 250), $html, $text, $attach ? json_encode(array_values($attach)) : null, $refType, $refId, current_staff_id()]);
    return (int) $pdo->lastInsertId();
}

/** Tries to send one queued email now; records the result. Returns true when sent. */
function ml_deliver(PDO $pdo, int $mailId): bool
{
    $st = $pdo->prepare("SELECT * FROM np_mail WHERE mail_id = ? AND status IN ('Queued', 'Failed')");
    $st->execute([$mailId]);
    $m = $st->fetch();
    if (!$m) return false;
    $cfg = ml_config($pdo);
    $problems = ml_config_problems($cfg);
    try {
        if ($problems) throw new RuntimeException('Email is not set up: ' . implode('; ', $problems) . '.');
        $files = [];
        if ($m['attachments'] && $m['company_id']) {
            require_once __DIR__ . '/../pdf/pdf_lib.php';
            $co = $pdo->prepare('SELECT * FROM np_company WHERE company_id = ?');
            $co->execute([$m['company_id']]);
            $company = $co->fetch();
            foreach (json_decode((string) $m['attachments'], true) ?: [] as $ref) {
                $p = pdf_from_ref($pdo, $company, $ref);
                $files[] = [$p['filename'], 'application/pdf', $p['bytes']];
            }
        }
        ml_smtp_send($cfg, $m['to_email'], (string) $m['to_name'], $m['subject'], $m['body_html'], (string) $m['body_text'], $files);
        $pdo->prepare("UPDATE np_mail SET status = 'Sent', sent_at = NOW(), attempts = attempts + 1, last_error = NULL, next_try_at = NULL WHERE mail_id = ?")->execute([$mailId]);
        return true;
    } catch (Throwable $e) {
        $tries = (int) $m['attempts'] + 1;
        $wait = [1, 5, 30, 120, 360][$tries - 1] ?? null; // minutes; after five tries it stays Failed until retried by hand
        $pdo->prepare("UPDATE np_mail SET status = 'Failed', attempts = ?, last_error = ?, next_try_at = " . ($wait && !$problems ? 'DATE_ADD(NOW(), INTERVAL ' . $wait . ' MINUTE)' : 'NULL') . ' WHERE mail_id = ?')
            ->execute([$tries, mb_substr($e->getMessage(), 0, 500), $mailId]);
        return false;
    }
}

/** Scheduler: sends what is due (at most $max) and runs the daily automatic reminders. Safe to call often. */
function ml_tick(PDO $pdo, int $max = 15): array
{
    $reminded = 0;
    foreach ($pdo->query("SELECT * FROM np_company WHERE is_active = 1 AND reminder_enabled = 1 AND (reminder_last_run IS NULL OR reminder_last_run < CURDATE())")->fetchAll() as $company) {
        $pdo->prepare('UPDATE np_company SET reminder_last_run = CURDATE() WHERE company_id = ?')->execute([$company['company_id']]);
        foreach (ml_reminder_candidates($pdo, $company) as $c) {
            if ($c['due_auto']) {
                try {
                    ml_queue_reminder($pdo, $company, $c, true);
                    $reminded++;
                } catch (Throwable $e) {
                    error_log('ml_tick reminder: ' . $e->getMessage());
                }
            }
        }
    }
    $sent = 0;
    $failed = 0;
    if (!ml_config_problems(ml_config($pdo))) {
        $ids = $pdo->query("SELECT mail_id FROM np_mail WHERE status IN ('Queued', 'Failed') AND next_try_at IS NOT NULL AND next_try_at <= NOW() ORDER BY next_try_at, mail_id LIMIT " . max(1, $max))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            ml_deliver($pdo, (int) $id) ? $sent++ : $failed++;
        }
    }
    return ['sent' => $sent, 'failed' => $failed, 'reminders' => $reminded];
}

// ---------------------------------------------------------------- email layout

/** The company's letterhead around a message body. $rows: [label, value] pairs shown as a summary table. */
function ml_layout(array $company, string $title, string $intro, array $rows = [], string $extraHtml = '', ?array $button = null, string $foot = ''): string
{
    $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $addr = implode(', ', array_filter([$company['address'] ?? '', $company['city'] ?? '', $company['state'] ?? '']));
    $contact = implode(' · ', array_filter([$company['phone'] ?? '', $company['email'] ?? '']));
    $h = '<!doctype html><html><body style="margin:0;padding:0;background:#eef0f6;font-family:Segoe UI,Arial,sans-serif;color:#0f172a">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef0f6;padding:24px 0"><tr><td align="center">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden">'
        . '<tr><td style="background:#0d0f24;padding:22px 28px;color:#ffffff"><div style="font-size:20px;font-weight:800">' . $e($company['mailing_name'] ?: ($company['legal_name'] ?: $company['name'])) . '</div>'
        . ($addr ? '<div style="font-size:12px;color:#c7cbff;margin-top:4px">' . $e($addr) . '</div>' : '') . '</td></tr>'
        . '<tr><td style="padding:26px 28px"><div style="font-size:18px;font-weight:800;margin-bottom:10px">' . $e($title) . '</div><div style="font-size:14px;line-height:1.6;color:#334155">' . $intro . '</div>';
    if ($rows) {
        $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;border:1px solid #e2e8f0;border-radius:10px;font-size:14px">';
        foreach ($rows as $i => [$k, $v]) {
            $h .= '<tr><td style="padding:9px 14px;color:#64748b;' . ($i ? 'border-top:1px solid #f1f5f9' : '') . '">' . $e($k) . '</td><td align="right" style="padding:9px 14px;font-weight:700;' . ($i ? 'border-top:1px solid #f1f5f9' : '') . '">' . $e($v) . '</td></tr>';
        }
        $h .= '</table>';
    }
    $h .= $extraHtml;
    if ($button) {
        $h .= '<div style="margin:22px 0 6px"><a href="' . $e($button[1]) . '" style="display:inline-block;padding:12px 22px;border-radius:10px;background:#4f46e5;color:#ffffff;font-weight:700;text-decoration:none">' . $e($button[0]) . '</a></div>';
    }
    $h .= ($foot !== '' ? '<div style="margin-top:18px;font-size:13px;color:#475569;line-height:1.6">' . $foot . '</div>' : '')
        . '</td></tr><tr><td style="padding:16px 28px;background:#f8fafc;font-size:11.5px;color:#94a3b8">' . $e($company['name']) . ($contact ? ' · ' . $e($contact) : '') . ($company['tax_id'] ? ' · TIN ' . $e($company['tax_id']) : '') . '<br>Sent with NextPrime</td></tr>'
        . '</table></td></tr></table></body></html>';
    return $h;
}

/** Plain-text version of an email from its title, sentences and rows. */
function ml_text(string $title, string $intro, array $rows = [], ?array $button = null, string $foot = ''): string
{
    $t = $title . "\n\n" . trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], "\n", $intro)), ENT_QUOTES, 'UTF-8')) . "\n\n";
    foreach ($rows as [$k, $v]) {
        $t .= $k . ': ' . $v . "\n";
    }
    if ($button) $t .= "\n" . $button[0] . ': ' . $button[1] . "\n";
    if ($foot !== '') $t .= "\n" . trim(html_entity_decode(strip_tags(str_replace('<br>', "\n", $foot)), ENT_QUOTES, 'UTF-8')) . "\n";
    return $t;
}

/** Private link to view, print or save a document without signing in (the token is random and only in the email). */
function ml_share_link(PDO $pdo, int $voucherId): string
{
    $st = $pdo->prepare('SELECT share_token FROM np_voucher WHERE voucher_id = ?');
    $st->execute([$voucherId]);
    $tok = (string) $st->fetchColumn();
    if ($tok === '') {
        $tok = bin2hex(random_bytes(20));
        $pdo->prepare('UPDATE np_voucher SET share_token = ? WHERE voucher_id = ?')->execute([$tok, $voucherId]);
    }
    return ml_base_url($pdo) . 'accounting/print_voucher.php?t=' . $tok;
}

/** How to pay: the company's bank ledgers that have an account number in their description, if any. */
function ml_pay_to(array $company): string
{
    return $company['email'] ? 'Questions? Reply to this email or write to ' . htmlspecialchars((string) $company['email'], ENT_QUOTES, 'UTF-8') . '.' : 'Questions? Simply reply to this email.';
}

// ---------------------------------------------------------------- customer emails

function ml_customer(PDO $pdo, int $cid, int $customerId): array
{
    $st = $pdo->prepare('SELECT * FROM np_customer WHERE customer_id = ? AND company_id = ?');
    $st->execute([$customerId, $cid]);
    $c = $st->fetch();
    if (!$c) throw new RuntimeException('Customer not found.');
    return $c;
}

/** Invoice or credit note email. */
function ml_queue_invoice(PDO $pdo, array $company, int $voucherId, string $to, string $note, bool $attach = true): int
{
    $cid = (int) $company['company_id'];
    $v = acc_voucher($pdo, $cid, $voucherId);
    if (!$v || !in_array($v['voucher_type'], ['Sales', 'CreditNote'], true)) throw new RuntimeException('Only sales invoices and credit notes can be emailed to a customer.');
    if ($v['status'] !== 'Posted') throw new RuntimeException($v['voucher_no'] . ' is ' . strtolower($v['status']) . ' and cannot be sent.');
    $cust = ml_customer($pdo, $cid, (int) $v['customer_id']);
    $sym = (string) $company['currency_symbol'];
    $isCn = $v['voucher_type'] === 'CreditNote';
    $name = $cust['contact_person'] ?: $cust['name'];
    $outstanding = $isCn ? 0.0 : round((float) $v['total'] - (float) $v['paid'], 2);
    $rows = [[$isCn ? 'Credit note' : 'Invoice', $v['voucher_no']], ['Date', acc_date($v['voucher_date'])]];
    if (!$isCn && $v['due_date']) $rows[] = ['Due date', acc_date($v['due_date'])];
    $rows[] = ['Amount before tax', acc_money((float) $v['subtotal'] - (float) $v['discount'], $sym)];
    if ((float) $v['tax_amount'] > 0) $rows[] = ['VAT', acc_money($v['tax_amount'], $sym)];
    $rows[] = ['Total', acc_money($v['total'], $sym)];
    if (!$isCn) $rows[] = [$outstanding > 0.004 ? 'Still to pay' : 'Paid in full', acc_money(max($outstanding, 0), $sym)];
    $lines = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;margin-top:6px"><tr style="background:#f6f7fb"><td style="padding:7px 10px;font-weight:700">Item</td><td align="right" style="padding:7px 10px;font-weight:700">Qty</td><td align="right" style="padding:7px 10px;font-weight:700">Amount</td></tr>';
    foreach (array_slice($v['items'], 0, 30) as $it) {
        $lines .= '<tr><td style="padding:7px 10px;border-top:1px solid #f1f5f9">' . htmlspecialchars($it['description'], ENT_QUOTES, 'UTF-8') . '</td><td align="right" style="padding:7px 10px;border-top:1px solid #f1f5f9">' . rtrim(rtrim(number_format((float) $it['quantity'], 3), '0'), '.') . '</td><td align="right" style="padding:7px 10px;border-top:1px solid #f1f5f9">' . acc_money($it['amount'], '') . '</td></tr>';
    }
    $lines .= '</table>';
    $intro = 'Dear ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',<br><br>' . ($isCn ? 'Please find our credit note ' . $v['voucher_no'] . ' for ' . acc_money($v['total'], $sym) . ($v['reference'] ? ' against invoice ' . htmlspecialchars((string) $v['reference'], ENT_QUOTES, 'UTF-8') : '') . '.' : 'Thank you for your business. Here is invoice ' . $v['voucher_no'] . ' for ' . acc_money($v['total'], $sym) . ($v['due_date'] && $outstanding > 0.004 ? ', due on ' . acc_date($v['due_date']) : '') . '.')
        . ($note !== '' ? '<br><br>' . nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8')) : '');
    $btn = ['View, print or save the ' . ($isCn ? 'credit note' : 'invoice'), ml_share_link($pdo, $voucherId)];
    $title = ($isCn ? 'Credit note ' : 'Invoice ') . $v['voucher_no'];
    $html = ml_layout($company, $title, $intro, $rows, $lines, $btn, ml_pay_to($company));
    return ml_queue($pdo, $cid, $isCn ? 'credit_note' : 'invoice', $to, $cust['name'], $title . ' from ' . $company['name'], $html, ml_text($title, $intro, $rows, $btn, ml_pay_to($company)), 'voucher', $voucherId, $attach ? [['doc' => 'voucher', 'id' => $voucherId]] : []);
}

/** Quotation or sales order to the customer, or purchase order to the supplier, with the PDF attached. */
function ml_queue_document(PDO $pdo, array $company, string $doc, int $id, string $to, string $note): int
{
    require_once __DIR__ . '/../pdf/pdf_lib.php';
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    if ($doc === 'po') {
        require_once __DIR__ . '/../procurement/proc_lib.php';
        $p = proc_po($pdo, $cid, $id);
        if (!$p) throw new RuntimeException('Purchase order not found.');
        if (!in_array($p['status'], ['Approved', 'Partly received', 'Received'], true)) throw new RuntimeException($p['po_no'] . ' is ' . strtolower($p['status']) . ': only an approved order is sent to the supplier.');
        [$no, $name, $label, $total, $date] = [$p['po_no'], $p['supplier_name'], 'Purchase order', (float) $p['total'], $p['po_date']];
        $intro = 'Dear ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',<br><br>Please find attached our purchase order ' . $no . ' for ' . acc_money($total, $sym) . ($p['expected_date'] ? ', for delivery by ' . acc_date($p['expected_date']) : '') . ' to ' . htmlspecialchars($p['warehouse_name'], ENT_QUOTES, 'UTF-8') . '. Please quote ' . $no . ' on your delivery note and invoice.';
        $kind = 'po';
    } else {
        require_once __DIR__ . '/../sales/sales_lib.php';
        $d = sales_doc($pdo, $cid, $id);
        if (!$d) throw new RuntimeException('Document not found.');
        if ($d['status'] === 'Cancelled') throw new RuntimeException($d['doc_no'] . ' is cancelled.');
        $isQ = $d['doc_type'] === 'Quotation';
        [$no, $name, $label, $total, $date] = [$d['doc_no'], $d['customer_name'], $isQ ? 'Quotation' : 'Sales order', (float) $d['total'], $d['doc_date']];
        $intro = 'Dear ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',<br><br>' . ($isQ ? 'Thank you for your enquiry. Please find attached our quotation ' . $no . ' for ' . acc_money($total, $sym) . ($d['valid_until'] ? ', valid until ' . acc_date($d['valid_until']) : '') . '. To go ahead, simply reply to this email.' : 'Thank you for your order. Please find attached our sales order ' . $no . ' for ' . acc_money($total, $sym) . ' as confirmation.');
        $kind = $isQ ? 'quotation' : 'sales_order';
    }
    if ($note !== '') $intro .= '<br><br>' . nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8'));
    $rows = [[$label, $no], ['Date', acc_date($date)], ['Total', acc_money($total, $sym)]];
    $title = $label . ' ' . $no;
    return ml_queue($pdo, $cid, $kind, $to, $name, $title . ' from ' . $company['name'], ml_layout($company, $title, $intro, $rows, '', null, ml_pay_to($company)), ml_text($title, $intro, $rows, null, ml_pay_to($company)), $doc, $id, [['doc' => $doc, 'id' => $id]]);
}

/** Open invoices of a customer: [invoices, total, overdue]. */
function ml_open_invoices(PDO $pdo, int $cid, int $customerId): array
{
    $list = acc_invoices($pdo, $cid, ['customer_id' => $customerId, 'posted_only' => true, 'open_only' => true]);
    usort($list, static fn ($a, $b) => strcmp((string) ($a['due_date'] ?: $a['voucher_date']), (string) ($b['due_date'] ?: $b['voucher_date'])));
    $total = array_sum(array_column($list, 'outstanding'));
    $over = array_sum(array_map(static fn ($i) => ($i['due_date'] ?: $i['voucher_date']) < date('Y-m-d') ? $i['outstanding'] : 0, $list));
    return [$list, round($total, 2), round($over, 2)];
}

function ml_invoice_table(array $list, string $sym): string
{
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;margin-top:6px"><tr style="background:#f6f7fb"><td style="padding:7px 10px;font-weight:700">Invoice</td><td style="padding:7px 10px;font-weight:700">Due</td><td align="right" style="padding:7px 10px;font-weight:700">Unpaid</td></tr>';
    foreach (array_slice($list, 0, 40) as $i) {
        $due = $i['due_date'] ?: $i['voucher_date'];
        $late = $due < date('Y-m-d') ? (int) floor((time() - strtotime($due)) / 86400) : 0;
        $h .= '<tr><td style="padding:7px 10px;border-top:1px solid #f1f5f9">' . htmlspecialchars($i['voucher_no'], ENT_QUOTES, 'UTF-8') . ' · ' . acc_date($i['voucher_date']) . '</td><td style="padding:7px 10px;border-top:1px solid #f1f5f9;' . ($late ? 'color:#b91c1c;font-weight:700' : '') . '">' . acc_date($due) . ($late ? ' (' . $late . ' days late)' : '') . '</td><td align="right" style="padding:7px 10px;border-top:1px solid #f1f5f9">' . acc_money($i['outstanding'], $sym) . '</td></tr>';
    }
    return $h . '</table>';
}

/** Statement of account: balance and the open invoices (with links), optionally for a period's movements. */
function ml_queue_statement(PDO $pdo, array $company, int $customerId, string $to, string $note): int
{
    $cid = (int) $company['company_id'];
    $cust = ml_customer($pdo, $cid, $customerId);
    $sym = (string) $company['currency_symbol'];
    $bal = (float) (acc_accounts($pdo, $cid)[(int) $cust['account_id']]['balance'] ?? 0);
    [$list, $open, $over] = ml_open_invoices($pdo, $cid, $customerId);
    $name = $cust['contact_person'] ?: $cust['name'];
    $rows = [['Statement date', acc_date(date('Y-m-d'))], ['Balance', $bal >= 0 ? acc_money($bal, $sym) . ' owed to us' : acc_money(-$bal, $sym) . ' in your favour'], ['Open invoices', (string) count($list)]];
    if ($over > 0) $rows[] = ['Overdue', acc_money($over, $sym)];
    $intro = 'Dear ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',<br><br>Here is your statement of account with ' . htmlspecialchars($company['name'], ENT_QUOTES, 'UTF-8') . ' as at ' . acc_date(date('Y-m-d')) . '.' . ($note !== '' ? '<br><br>' . nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8')) : '');
    $extra = $list ? ml_invoice_table($list, $sym) : '<p style="font-size:14px;color:#047857;font-weight:700">Nothing is outstanding. Thank you!</p>';
    $title = 'Statement of account';
    $html = ml_layout($company, $title, $intro, $rows, $extra, null, ml_pay_to($company));
    return ml_queue($pdo, $cid, 'statement', $to, $cust['name'], 'Statement of account from ' . $company['name'], $html, ml_text($title, $intro, $rows, null, ml_pay_to($company)), 'customer', $customerId,
        [['doc' => 'statement', 'id' => $customerId, 'from' => acc_fy_start_for($company, date('Y-m-d')), 'to' => date('Y-m-d')]]);
}

/** Customers with overdue invoices: email, overdue amount, oldest days late, last reminder, and whether the automatic rule says send today. */
function ml_reminder_candidates(PDO $pdo, array $company): array
{
    $cid = (int) $company['company_id'];
    $out = [];
    $last = [];
    $st = $pdo->prepare("SELECT ref_id, MAX(created_at) FROM np_mail WHERE company_id = ? AND kind = 'reminder' AND status <> 'Cancelled' GROUP BY ref_id");
    $st->execute([$cid]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$id, $at]) {
        $last[(int) $id] = $at;
    }
    foreach ($pdo->query('SELECT * FROM np_customer WHERE is_active = 1 AND company_id = ' . $cid . ' ORDER BY name')->fetchAll() as $c) {
        [$list, $open, $over] = ml_open_invoices($pdo, $cid, (int) $c['customer_id']);
        if ($over <= 0.004) continue;
        $oldest = 0;
        foreach ($list as $i) {
            $due = $i['due_date'] ?: $i['voucher_date'];
            if ($due < date('Y-m-d')) $oldest = max($oldest, (int) floor((time() - strtotime($due)) / 86400));
        }
        $lastAt = $last[(int) $c['customer_id']] ?? null;
        $daysSince = $lastAt ? (int) floor((time() - strtotime($lastAt)) / 86400) : null;
        $due = filter_var((string) $c['email'], FILTER_VALIDATE_EMAIL) && $oldest >= (int) $company['reminder_after_days'] && ($daysSince === null || $daysSince >= (int) $company['reminder_every_days']);
        $out[] = ['customer_id' => (int) $c['customer_id'], 'name' => $c['name'], 'email' => (string) $c['email'], 'contact' => (string) $c['contact_person'], 'open' => $open, 'overdue' => $over, 'invoices' => count($list),
            'oldest_days' => $oldest, 'last_reminder' => $lastAt, 'due_auto' => $due];
    }
    usort($out, static fn ($a, $b) => $b['overdue'] <=> $a['overdue']);
    return $out;
}

/** A polite payment reminder listing the overdue invoices with links. */
function ml_queue_reminder(PDO $pdo, array $company, array $cand, bool $auto, string $note = ''): int
{
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    [$list, $open, $over] = ml_open_invoices($pdo, $cid, $cand['customer_id']);
    $overdue = array_values(array_filter($list, static fn ($i) => ($i['due_date'] ?: $i['voucher_date']) < date('Y-m-d')));
    $name = $cand['contact'] ?: $cand['name'];
    $intro = 'Dear ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',<br><br>This is a friendly reminder that ' . (count($overdue) === 1 ? 'an invoice is' : count($overdue) . ' invoices are') . ' now past due, totalling <b>' . acc_money($over, $sym) . '</b>. If you have already paid, thank you, and please ignore this message (or send us the payment details so we can match it).'
        . ($note !== '' ? '<br><br>' . nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8')) : '');
    $rows = [['Overdue', acc_money($over, $sym)], ['Total outstanding', acc_money($open, $sym)]];
    $extra = ml_invoice_table($overdue, $sym);
    foreach (array_slice($overdue, 0, 5) as $i) {
        $extra .= '<div style="font-size:12.5px;margin-top:6px"><a href="' . htmlspecialchars(ml_share_link($pdo, (int) $i['voucher_id']), ENT_QUOTES, 'UTF-8') . '" style="color:#4f46e5">View ' . htmlspecialchars($i['voucher_no'], ENT_QUOTES, 'UTF-8') . '</a></div>';
    }
    $title = 'Payment reminder';
    $html = ml_layout($company, $title, $intro, $rows, $extra, null, ml_pay_to($company));
    $id = ml_queue($pdo, $cid, 'reminder', $cand['email'], $cand['name'], 'Payment reminder: ' . acc_money($over, $sym) . ' overdue · ' . $company['name'], $html, ml_text($title, $intro, $rows, null, ml_pay_to($company)), 'customer', $cand['customer_id'],
        array_map(static fn ($i) => ['doc' => 'voucher', 'id' => (int) $i['voucher_id']], array_slice($overdue, 0, 5)));
    acc_log($pdo, $company, 'customer', $cand['customer_id'], 'reminder', 'Payment reminder for ' . acc_money($over, $sym) . ' overdue queued to ' . $cand['email'] . ($auto ? ' (automatic)' : ''));
    return $id;
}

// ---------------------------------------------------------------- staff emails (approvals)

/** Staff who should get an email copy: active, with the permission, may open the company, email set and switched on. */
function ml_staff_for(PDO $pdo, array $company, string $perm, string $prefCol, array $exclude = []): array
{
    $setupPerm = acc_step_info('company')['perm'];
    $rows = $pdo->query("SELECT s.staffID, s.staffname, p.email, p.email_approvals, p.email_decisions FROM staff s JOIN np_staff_pref p ON p.staff_id = s.staffID WHERE s.status = 'ACTIVE' AND p.email IS NOT NULL AND p.email <> ''")->fetchAll();
    $access = $pdo->prepare('SELECT COUNT(*) FROM np_company_access WHERE company_id = ? AND staff_id = ?');
    $out = [];
    foreach ($rows as $r) {
        if ((int) $r[$prefCol] !== 1 || in_array((string) $r['staffID'], $exclude, true)) continue;
        if (!hasPermission($pdo, $r['staffID'], $perm)) continue;
        if ((int) $company['uac_enabled'] === 1 && !hasPermission($pdo, $r['staffID'], $setupPerm)) {
            $access->execute([$company['company_id'], $r['staffID']]);
            if (!(int) $access->fetchColumn()) continue;
        }
        $out[] = $r;
    }
    return $out;
}

/** Queues "please approve" emails for a document that has just been submitted. */
function ml_notify_approvers(PDO $pdo, array $company, string $kind, int $id): int
{
    try {
        $a = CTL_APPROVALS[$kind];
        $st = $pdo->prepare('SELECT * FROM ' . $a[1] . ' WHERE ' . $a[2] . ' = ?');
        $st->execute([$id]);
        $doc = $st->fetch();
        if (!$doc) return 0;
        $maker = (string) ($doc['submitted_by'] ?? $doc['created_by'] ?? '');
        $exclude = (int) $company['allow_self_approval'] === 1 ? [] : array_filter([$maker, (string) ($doc['created_by'] ?? '')]);
        $item = null;
        foreach (ctl_pending_raw($pdo, $company, $kind, $id) as $p) $item = $p;
        $names = $pdo->query('SELECT staffID, staffname FROM staff')->fetchAll(PDO::FETCH_KEY_PAIR);
        $sym = (string) $company['currency_symbol'];
        $n = 0;
        foreach (ml_staff_for($pdo, $company, $a[5], 'email_approvals', $exclude) as $s) {
            $title = $a[0] . ' ' . $doc[$a[3]] . ' needs your approval';
            $rows = [['Company', $company['name']], [$a[0], $doc[$a[3]]], ['Raised by', $names[$maker] ?? $maker]];
            if ($item && $item['party']) $rows[] = [$kind === 'po' ? 'Supplier' : ($kind === 'so' ? 'Customer' : ($kind === 'adj' ? 'Warehouse' : 'For')), $item['party']];
            if ($item && $item['amount'] !== null) $rows[] = ['Amount', acc_money($item['amount'], $sym)];
            $btn = ['Open the Approvals Inbox', ml_base_url($pdo) . 'landingPage.php?landing_page=' . rawurlencode('control/approvals.php')];
            $intro = 'Hello ' . htmlspecialchars((string) $s['staffname'], ENT_QUOTES, 'UTF-8') . ',<br><br>A ' . strtolower($a[0]) . ' is waiting for your decision.';
            ml_queue($pdo, (int) $company['company_id'], 'approval', $s['email'], (string) $s['staffname'], $title, ml_layout($company, $title, $intro, $rows, '', $btn, 'You get this because you approve ' . strtolower($a[0]) . 's. Switch these emails off in NextPrime › Notifications.'), ml_text($title, $intro, $rows, $btn), $kind, $id);
            $n++;
        }
        return $n;
    } catch (Throwable $e) {
        error_log('ml_notify_approvers: ' . $e->getMessage()); // an email copy must never stop the document
        return 0;
    }
}

/** Queues "approved / rejected" emails to whoever raised the document. */
function ml_notify_decision(PDO $pdo, array $company, string $kind, int $id): int
{
    try {
        $a = CTL_APPROVALS[$kind];
        $st = $pdo->prepare('SELECT * FROM ' . $a[1] . ' WHERE ' . $a[2] . ' = ?');
        $st->execute([$id]);
        $doc = $st->fetch();
        if (!$doc || !in_array($doc['status'], ['Approved', 'Rejected'], true)) return 0;
        $makers = array_values(array_unique(array_filter([(string) ($doc['created_by'] ?? ''), (string) ($doc['submitted_by'] ?? '')])));
        $decider = (string) ($doc['decided_by'] ?? '');
        $names = $pdo->query('SELECT staffID, staffname FROM staff')->fetchAll(PDO::FETCH_KEY_PAIR);
        $n = 0;
        foreach ($pdo->query("SELECT p.*, s.staffname FROM np_staff_pref p JOIN staff s ON s.staffID = p.staff_id WHERE s.status = 'ACTIVE' AND p.email_decisions = 1 AND p.email <> ''")->fetchAll() as $s) {
            if (!in_array((string) $s['staff_id'], $makers, true) || (string) $s['staff_id'] === $decider) continue;
            $ok = $doc['status'] === 'Approved';
            $title = $a[0] . ' ' . $doc[$a[3]] . ' was ' . strtolower($doc['status']);
            $rows = [['Company', $company['name']], [$a[0], $doc[$a[3]]], ['Decision', $doc['status']], ['By', $names[$decider] ?? $decider]];
            if ($doc['decision_note']) $rows[] = ['Note', (string) $doc['decision_note']];
            $btn = ['Open it in NextPrime', ml_base_url($pdo) . 'landingPage.php?landing_page=' . rawurlencode($a[6])];
            $intro = 'Hello ' . htmlspecialchars((string) $s['staffname'], ENT_QUOTES, 'UTF-8') . ',<br><br>' . ($ok ? 'Good news: your ' . strtolower($a[0]) . ' was approved.' : 'Your ' . strtolower($a[0]) . ' was rejected. Correct it and submit it again.');
            ml_queue($pdo, (int) $company['company_id'], 'decision', $s['email'], (string) $s['staffname'], $title, ml_layout($company, $title, $intro, $rows, '', $btn, 'Switch these emails off in NextPrime › Notifications.'), ml_text($title, $intro, $rows, $btn), $kind, $id);
            $n++;
        }
        return $n;
    } catch (Throwable $e) {
        error_log('ml_notify_decision: ' . $e->getMessage());
        return 0;
    }
}

/** One pending document as ctl_pending shows it (party, amount), without the permission filter. */
function ctl_pending_raw(PDO $pdo, array $company, string $kind, int $id): array
{
    $sql = [
        'po' => 'SELECT s.name party, p.total amount FROM np_purchase_order p JOIN np_supplier s ON s.supplier_id = p.supplier_id WHERE p.po_id = ?',
        'so' => 'SELECT c.name party, d.total amount FROM np_sales_doc d JOIN np_customer c ON c.customer_id = d.customer_id WHERE d.doc_id = ?',
        'req' => 'SELECT COALESCE(r.department, r.purpose) party, r.est_total amount FROM np_requisition r WHERE r.req_id = ?',
        'adj' => 'SELECT w.name party, NULL amount FROM np_stock_adjustment a JOIN np_warehouse w ON w.warehouse_id = a.warehouse_id WHERE a.adjustment_id = ?',
    ][$kind];
    $st = $pdo->prepare($sql);
    $st->execute([$id]);
    return array_map(static fn ($r) => ['party' => (string) $r['party'], 'amount' => $r['amount'] === null ? null : (float) $r['amount']], $st->fetchAll());
}
