<?php

declare(strict_types=1);

// Administration & Control: AI & Automation (v16). One place that shows everything NextPrime does by itself or with
// AI, whether each is on, when it last ran, and where to change it. Read live from the settings and the outbox.

require_once __DIR__ . '/mail_lib.php';
require_once __DIR__ . '/insights_lib.php';

if (acc_page_start($pdo, 'automation')) {
    $company = acc_company($pdo);
    $sym = (string) ($company['currency_symbol'] ?? '₦');
    $cid = (int) ($company['company_id'] ?? 0);
    $one = static function (string $sql, array $p = []) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchColumn(); };
    $cfg = ml_config($pdo);
    $mailOk = !ml_config_problems($cfg);
    $aiOn = get_setting($pdo, 'openai.enabled', '0') === '1';
    $aiKey = get_setting($pdo, 'openai.api_key', '') !== '';
    $aiReady = ins_ai_available($pdo);
    $lastTick = (int) ml_setting($pdo, 'mail.last_tick', '0');
    $lastBackup = $one("SELECT MAX(created_at) FROM np_backup WHERE kind = 'Automatic'");
    $failed = (int) $one("SELECT COUNT(*) FROM np_mail WHERE status = 'Failed'");
    $waiting = (int) $one("SELECT COUNT(*) FROM np_mail WHERE status = 'Queued'");
    $sentWeek = (int) $one("SELECT COUNT(*) FROM np_mail WHERE status = 'Sent' AND sent_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $findings = [];
    if ($company) {
        try {
            $findings = ins_run($pdo, $company, date('Y-m-d', strtotime('-90 days')), date('Y-m-d'));
        } catch (Throwable $e) {
            $findings = [];
        }
    }
    $high = count(array_filter($findings, static fn ($f) => $f['level'] === 'high'));
    $notif = (int) $one('SELECT COUNT(*) FROM np_notification WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)');
    $autoApproved = $cid ? (int) $one('SELECT (SELECT COUNT(*) FROM np_purchase_order WHERE company_id = ? AND auto_approved = 1) + (SELECT COUNT(*) FROM np_sales_doc WHERE company_id = ? AND auto_approved = 1) + (SELECT COUNT(*) FROM np_requisition WHERE company_id = ? AND auto_approved = 1)', [$cid, $cid, $cid]) : 0;
    $reminders = $cid ? (int) $one("SELECT COUNT(*) FROM np_mail WHERE company_id = ? AND kind = 'reminder'", [$cid]) : 0;
    $limits = $company ? array_filter(['Sales orders' => (float) $company['so_auto_approve_limit'], 'Purchase orders' => (float) $company['po_auto_approve_limit'], 'Requisitions' => (float) $company['req_auto_approve_limit']]) : [];
    $cli = 'C:\\xampp\\php\\php.exe ' . str_replace('/', '\\', dirname(__DIR__)) . '\\data\\mail_cli.php';

    // [group, icon, name, what it does, status (on|off|warn|info), status text, details, page, button]
    $cards = [
        ['AI', 'fa-wand-magic-sparkles', 'Smart Insights', 'Checks the books every time you open it for duplicate bills, sales below cost, bank-detail fraud patterns, negative cash or stock, credit risk, falling sales or margin, slow stock and more.',
            $company ? ($high ? 'warn' : 'on') : 'info', $company ? ($high ? $high . ' urgent finding' . ($high === 1 ? '' : 's') : 'Running, ' . count($findings) . ' finding' . (count($findings) === 1 ? '' : 's')) : 'Open a company', 'Last 90 days, ' . count($findings) . ' findings in all.', 'control/insights.php', 'Open Smart Insights'],
        ['AI', 'fa-robot', 'AI summary (OpenAI)', 'Turns the Smart Insights findings into a short, prioritised to-do list in plain English. Only the findings are sent, never the books, and only when someone presses the button.',
            $aiReady ? 'on' : ($aiOn ? 'warn' : 'off'), $aiReady ? 'Ready' : ($aiOn ? ($aiKey ? 'Key cannot be used' : 'Key not readable: enter it again') : 'Off'), $aiReady ? 'Model: ' . (get_setting($pdo, 'openai.model', '') ?: 'gpt-4o-mini') . '.' : 'An administrator enters the OpenAI key in System Settings › AI configuration and switches AI on.', 'administration/settings/settings.php', 'AI settings'],
        ['Approvals', 'fa-gavel', 'Automatic approval', 'Sales orders, purchase orders and requisitions up to the limits you set are approved the moment they are submitted, so managers only see the bigger ones.',
            $limits ? 'on' : 'off', $limits ? 'On' : 'Off: everything needs an approver', $limits ? implode(' · ', array_map(static fn ($k, $v) => $k . ' up to ' . acc_money($v, $sym), array_keys($limits), $limits)) . '. ' . $autoApproved . ' approved automatically so far.' : 'Set limits in the Approvals Inbox.', 'control/approvals.php', 'Approval limits'],
        ['Approvals', 'fa-bell', 'Notifications', 'Tells each person what waits for their approval, what happened to what they raised, and every morning what needs attention in their part of the business. Approval notices close by themselves once decided.',
            'on', 'Always on', $notif . ' notifications in the last 7 days. Staff can also get them by email.', 'control/notifications.php', 'Notifications'],
        ['Money', 'fa-envelope-circle-check', 'Automatic payment reminders', 'Emails customers a polite reminder with their overdue invoices attached once an invoice is a few days late, then again every few days until it is paid.',
            $company && (int) $company['reminder_enabled'] === 1 ? ($mailOk ? 'on' : 'warn') : 'off', $company && (int) $company['reminder_enabled'] === 1 ? ($mailOk ? 'On' : 'On, but email is not set up') : 'Off',
            $company && (int) $company['reminder_enabled'] === 1 ? 'After ' . (int) $company['reminder_after_days'] . ' days late, then every ' . (int) $company['reminder_every_days'] . ' days. Last run ' . ($company['reminder_last_run'] ? acc_date($company['reminder_last_run']) : 'not yet') . '. ' . $reminders . ' reminders sent so far.' : 'Switch on in Email › Payment reminders.', 'control/outbox.php', 'Reminder settings'],
        ['Money', 'fa-paper-plane', 'Email delivery and retries', 'Sends invoices, statements, quotations, purchase orders and reminders with the PDF attached; if the mail server is busy, tries again after 1, 5 and 30 minutes, 2 and 6 hours.',
            $mailOk ? ($failed ? 'warn' : 'on') : 'warn', $mailOk ? ($failed ? $failed . ' failed' : 'Ready') : 'Mail server not set up', $sentWeek . ' sent in the last 7 days, ' . $waiting . ' waiting. Last background run ' . ($lastTick ? date('d M H:i', $lastTick) : 'not yet') . '.', 'control/outbox.php', 'Open Email'],
        ['Data', 'fa-database', 'Daily automatic backup', 'A full copy of the database is made once a day when someone opens NextPrime, and old copies are pruned.',
            $lastBackup && strtotime((string) $lastBackup) > time() - 2 * 86400 ? 'on' : 'warn', $lastBackup ? 'Last ' . date('d M H:i', strtotime((string) $lastBackup)) : 'None yet', 'Download copies and keep one off this computer.', 'data/backups.php', 'Backups'],
        ['Stock', 'fa-boxes-stacked', 'Stock automation', 'Batches leave earliest-expiry first and expired ones are never sold; requisitions fill themselves with everything below reorder level; low stock and expired batches appear in Needs attention.',
            'on', 'Always on', 'Average cost is worked out on every receipt; transfers carry their batches and serial numbers.', 'inventory/lots.php', 'Batches & Serials'],
        ['Tax', 'fa-file-contract', 'Tax automation', 'VAT is worked out on every invoice and bill from the customer\'s tax profile; withholding tax is taken off supplier payments at the supplier\'s usual rate; the VAT return fills itself from the ledgers and marks late entries.',
            'on', 'Always on', 'File and pay in VAT Returns; remit WHT in Withholding Tax.', 'tax/vat_returns.php', 'VAT Returns'],
    ];
    acc_hero('automation', 'AI &amp; <em>automation</em>',
        'Everything NextPrime does by itself, and where AI helps: what is on, when it last ran, and where to change it. Green is working, orange needs a look, grey is switched off.',
        $company,
        [
            ['icon' => 'fa-circle-check', 'label' => 'Working', 'value' => (string) count(array_filter($cards, static fn ($c) => $c[4] === 'on')), 'tone' => 'good'],
            ['icon' => 'fa-triangle-exclamation', 'label' => 'Need a look', 'value' => (string) count(array_filter($cards, static fn ($c) => $c[4] === 'warn')), 'tone' => count(array_filter($cards, static fn ($c) => $c[4] === 'warn')) ? 'bad' : 'good'],
            ['icon' => 'fa-power-off', 'label' => 'Switched off', 'value' => (string) count(array_filter($cards, static fn ($c) => $c[4] === 'off'))],
        ],
        acc_allowed($pdo, 'control.mail.settings') ? '<button class="npa-btn gold" type="button" id="auRun"><i class="fa-solid fa-play"></i> Run the scheduler now</button>' : '');
    ?>
<style>
  .au-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr));gap:14px;margin-top:14px}
  .au-card{display:flex;flex-direction:column;gap:8px;padding:16px;border-radius:18px;background:#fff;border:1px solid #e8eaf3}
  .au-top{display:flex;align-items:center;gap:10px}.au-ic{width:40px;height:40px;display:grid;place-items:center;border-radius:12px;background:#eef0ff;color:#4338ca;font-size:17px}
  .au-card h3{margin:0;font:800 15px "Plus Jakarta Sans",sans-serif;flex:1}.au-card p{margin:0;color:#475569;font-size:13px;line-height:1.5}
  .au-st{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:800}
  .au-st.on{background:#ecfdf5;color:#047857}.au-st.warn{background:#fff7ed;color:#c2410c}.au-st.off{background:#f1f5f9;color:#64748b}.au-st.info{background:#eef0ff;color:#4338ca}
  .au-st i{width:7px;height:7px;border-radius:50%;background:currentColor}.au-det{font-size:12px;color:#64748b}.au-card .npa-btn{align-self:flex-start;margin-top:auto}
  .au-sec{margin:22px 0 0;font:800 13px "Plus Jakarta Sans",sans-serif;color:#64748b;letter-spacing:.06em;text-transform:uppercase}
  .dark .au-card{background:#12162b;border-color:#232842}.dark .au-card p{color:#cbd5e1}
</style>
<?php $groups = []; foreach ($cards as $c) { $groups[$c[0]][] = $c; } ?>
<?php foreach (['AI' => 'AI', 'Approvals' => 'Approvals & notifications', 'Money' => 'Getting paid & email', 'Data' => 'Data safety', 'Stock' => 'Stock', 'Tax' => 'Tax'] as $g => $label) : if (empty($groups[$g])) continue; ?>
<div class="au-sec"><?= e($label) ?></div>
<div class="au-grid">
  <?php foreach ($groups[$g] as [, $icon, $name, $what, $st, $stText, $det, $page, $btn]) : ?>
  <div class="au-card"><div class="au-top"><span class="au-ic"><i class="fa-solid <?= e($icon) ?>"></i></span><h3><?= e($name) ?></h3><span class="au-st <?= e($st) ?>"><i></i><?= e($stText) ?></span></div>
    <p><?= e($what) ?></p><div class="au-det"><?= e($det) ?></div>
    <a class="npa-btn ghost sm" href="#" data-goto="<?= e($page) ?>"><i class="fa-solid fa-arrow-right"></i> <?= e($btn) ?></a></div>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>
<section class="npa-card" style="margin-top:22px">
  <div class="npa-card-h"><div><h2>Running when nobody is signed in</h2><p>While anyone uses NextPrime, the scheduler runs in the background every few minutes. To send emails and reminders at night or over the weekend too, add this to Windows Task Scheduler (every 5 minutes):</p></div></div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><code id="auCli" style="padding:8px 12px;border-radius:10px;background:#0d0f24;color:#c7cbff;font-size:12.5px"><?= e($cli) ?></code><button class="npa-btn ghost sm" type="button" id="auCopy"><i class="fa-solid fa-copy"></i> Copy</button></div>
</section>
<script>
(function () {
  document.querySelectorAll('[data-goto]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); NPA.reload(a.dataset.goto, {}); }); });
  document.getElementById('auCopy').addEventListener('click', function () { var t = document.getElementById('auCli').textContent; (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { NPA.alert('success', 'Copied', 'Paste it into Task Scheduler › Create Basic Task › Start a program.'); }).catch(function () { NPA.alert('info', 'Copy this', t); }); });
  var run = document.getElementById('auRun');
  if (run) run.addEventListener('click', function () {
    run.disabled = true;
    NPA.post('mail.tick', {force: '1'}).then(function (res) {
      run.disabled = false;
      if (res.status !== 'success') return NPA.alert('error', 'Not run', res.message);
      var t = res.tick || {};
      NPA.alert('success', 'Scheduler ran', (t.sent || 0) + ' email(s) sent, ' + (t.failed || 0) + ' failed, ' + (t.reminders || 0) + ' automatic reminder(s) queued.');
    });
  });
}());
</script>
    <?php
    acc_end();
}
