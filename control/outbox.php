<?php

declare(strict_types=1);

// Administration & Control: Email (v15). Three tabs: Outbox (every email, preview, retry, cancel), Payment reminders
// (customers with overdue invoices, send by hand, automatic rule) and Setup (is email ready, test, scheduler).

require_once __DIR__ . '/mail_lib.php';

if (acc_page_start($pdo, 'outbox')) {
    $company = acc_company($pdo);
    $canSend = acc_allowed($pdo, 'control.mail.send');
    $canSet = acc_allowed($pdo, 'control.mail.settings');
    $cfg = ml_config($pdo);
    $problems = ml_config_problems($cfg);
    acc_hero('outbox', '<em>Email</em>',
        'Every email NextPrime sends: invoices and statements to customers, payment reminders, and approval notices to staff. If the mail server is busy or down, emails wait here and are sent again automatically.',
        $company, [], '');
    ?>
<style>
  .ob-tabs{display:flex;gap:6px;margin-top:20px}.ob-tabs button{padding:8px 14px;border-radius:12px;border:1px solid #e2e8f0;background:#fff;font:700 13px Inter,sans-serif;cursor:pointer}
  .ob-tabs button.on{background:#4338ca;border-color:#4338ca;color:#fff}.ob-tabs b{display:inline-block;min-width:18px;margin-left:6px;padding:0 5px;border-radius:999px;background:#fef2f2;color:#b91c1c;font-size:11px}
  .ob-st{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:800}.ob-st.Sent{background:#ecfdf5;color:#047857}.ob-st.Queued{background:#eef0ff;color:#4338ca}.ob-st.Failed{background:#fef2f2;color:#b91c1c}.ob-st.Cancelled{background:#f1f5f9;color:#64748b}
  .ob-err{color:#b91c1c;font-size:11.5px;max-width:420px;white-space:normal}
  .dark .ob-tabs button{background:#171b33;border-color:#232842;color:inherit}
</style>
<?php if ($problems) : ?>
<div class="npa-note warn" style="margin-top:20px"><i class="fa-solid fa-triangle-exclamation"></i><span><b>Email is not ready to send yet:</b> <?= e(implode('; ', $problems)) ?>. An administrator sets this in <a href="#" data-goto="administration/settings/settings.php">System Settings › Notifications</a>. Until then emails wait in the outbox.</span></div>
<?php endif; ?>
<div class="ob-tabs" id="obTabs"><button type="button" data-t="out" class="on"><i class="fa-solid fa-paper-plane"></i> Outbox<b id="obFailBadge" hidden></b></button><?php if ($company) : ?><button type="button" data-t="rem"><i class="fa-solid fa-bell"></i> Payment reminders</button><?php endif; ?><button type="button" data-t="set"><i class="fa-solid fa-gear"></i> Setup &amp; test</button></div>

<section class="npa-card" style="margin-top:12px" data-tab="out">
  <div class="npa-card-h"><div><h2>Outbox</h2><p id="obSub">Loading…</p></div>
    <div class="npa-bar"><div class="npa-seg" id="obStatus"><?php foreach (['' => 'All', 'Queued' => 'Waiting', 'Failed' => 'Failed', 'Sent' => 'Sent', 'Cancelled' => 'Cancelled'] as $k => $l) : ?><label><input type="radio" name="ob_s" value="<?= $k ?>"<?= $k === '' ? ' checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></div>
      <input type="search" id="obFind" placeholder="Search to / subject..." style="height:36px"></div></div>
  <div class="npa-table-wrap"><table class="npa-table" id="obTable"><thead><tr><th>When</th><th>To</th><th>Subject</th><th>Status</th><th></th></tr></thead><tbody></tbody></table></div>
</section>

<?php if ($company) : ?>
<section class="npa-card" style="margin-top:12px" data-tab="rem" hidden>
  <div class="npa-card-h"><div><h2>Customers with overdue invoices</h2><p>Tick and send a polite reminder listing what is overdue, with a link to each invoice.</p></div>
    <?php if ($canSend) : ?><div class="npa-bar"><button class="npa-btn gold sm" type="button" id="remSend" disabled><i class="fa-solid fa-paper-plane"></i> Send reminders</button></div><?php endif; ?></div>
  <div class="npa-table-wrap"><table class="npa-table" id="remTable"><thead><tr><th style="width:30px"><input type="checkbox" id="remAll"></th><th>Customer</th><th>Email</th><th class="r">Overdue</th><th class="r">Oldest</th><th>Last reminder</th></tr></thead><tbody></tbody></table></div>
  <form id="remForm" class="npa-form" data-no-ajax="true" style="margin-top:16px;padding-top:14px;border-top:1px solid #eef0f6"><?= csrf_field() ?>
    <div class="npa-field full"><label class="npa-check" style="display:flex;gap:8px;align-items:center;font-weight:700"><input type="checkbox" name="reminder_enabled" value="1" style="width:auto"<?= $canSet ? '' : ' disabled' ?>> Send reminders automatically</label><small id="remLast"></small></div>
    <div class="npa-field"><label>First reminder when an invoice is late by (days)</label><input name="reminder_after_days" class="right" inputmode="numeric"<?= $canSet ? '' : ' disabled' ?>></div>
    <div class="npa-field"><label>Then again every (days) until paid</label><input name="reminder_every_days" class="right" inputmode="numeric"<?= $canSet ? '' : ' disabled' ?>></div>
    <?php if ($canSet) : ?><div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save</button></div><?php endif; ?>
  </form>
</section>
<?php endif; ?>

<section class="npa-card" style="margin-top:12px" data-tab="set" hidden>
  <div class="npa-card-h"><div><h2>Setup</h2><p>NextPrime sends through your own mail server (SMTP), set in System Settings › Notifications.</p></div></div>
  <div class="npa-kv"><div><small>Mail server</small><b><?= e($cfg['host'] ? $cfg['host'] . ':' . $cfg['port'] : 'not set') ?></b></div><div><small>Security</small><b><?= e(['auto' => 'Automatic', 'ssl' => 'SSL/TLS', 'tls' => 'STARTTLS', 'none' => 'None'][$cfg['security']] ?? $cfg['security']) ?></b></div><div><small>Sent from</small><b><?= e(($cfg['from_name'] ? $cfg['from_name'] . ' ' : '') . ($cfg['from'] ? '<' . $cfg['from'] . '>' : 'not set')) ?></b></div><div><small>Status</small><b style="color:<?= $problems ? '#b91c1c' : '#047857' ?>"><?= $problems ? 'Needs setting up' : 'Ready' ?></b></div></div>
  <div class="npa-note" style="margin-top:12px"><i class="fa-solid fa-lightbulb"></i><span>Common settings: <b>Gmail / Google Workspace</b> smtp.gmail.com, port 587, your address and an <i>app password</i>; <b>Microsoft 365</b> smtp.office365.com, 587; <b>cPanel hosting</b> mail.yourdomain.com, 465 (SSL). Emails go out in the background every few minutes while anyone uses NextPrime; for sending when nobody is signed in, schedule <code>C:\xampp\php\php.exe <?= e(str_replace('/', '\\', dirname(__DIR__))) ?>\data\mail_cli.php</code> every 5 minutes in Windows Task Scheduler.</span></div>
  <?php if ($canSet) : ?>
  <form id="testForm" class="npa-form" data-no-ajax="true" style="margin-top:14px"><?= csrf_field() ?>
    <div class="npa-field"><label>Send a test email to</label><input name="to" type="email" required placeholder="you@example.com"></div>
    <div class="npa-field" style="display:flex;align-items:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-vial"></i> Send test</button></div>
  </form>
  <?php endif; ?>
</section>

<script>
(function () {
  var mails = [], rem = [];
  document.querySelectorAll('[data-goto]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); NPA.reload(a.dataset.goto); }); });
  document.querySelectorAll('#obTabs button').forEach(function (b) { b.addEventListener('click', function () {
    document.querySelectorAll('#obTabs button').forEach(function (x) { x.classList.toggle('on', x === b); });
    document.querySelectorAll('[data-tab]').forEach(function (s) { s.hidden = s.dataset.tab !== b.dataset.t; });
    if (b.dataset.t === 'rem') loadRem();
  }); });
  var kinds = {invoice: 'Invoice', credit_note: 'Credit note', statement: 'Statement', reminder: 'Reminder', approval: 'Approval request', decision: 'Decision', test: 'Test'};
  function loadOut() {
    NPA.post('mail.outbox.list', {status: document.querySelector('[name=ob_s]:checked').value}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      mails = res.mails; var c = res.counts || {};
      document.getElementById('obSub').textContent = (c.Sent || 0) + ' sent · ' + (c.Queued || 0) + ' waiting · ' + (c.Failed || 0) + ' failed';
      var fb = document.getElementById('obFailBadge'); fb.hidden = !c.Failed; fb.textContent = c.Failed || '';
      drawOut();
    });
  }
  function drawOut() {
    var q = document.getElementById('obFind').value.trim().toLowerCase(), list = mails.filter(function (m) { return !q || (m.to_email + ' ' + (m.to_name || '') + ' ' + m.subject).toLowerCase().indexOf(q) > -1; });
    document.querySelector('#obTable tbody').innerHTML = list.length ? list.map(function (m) {
      return '<tr><td class="num">' + NPA.esc(String(m.sent_at || m.created_at).slice(0, 16)) + '<div class="muted" style="font-size:11.5px">' + NPA.esc(kinds[m.kind] || m.kind) + (m.staffname ? ' · ' + NPA.esc(m.staffname) : '') + '</div></td>' +
        '<td>' + NPA.esc(m.to_name || '') + '<div class="muted" style="font-size:12px">' + NPA.esc(m.to_email) + '</div></td><td><a href="#" data-see="' + m.mail_id + '">' + NPA.esc(m.subject) + '</a>' + (m.last_error && m.status !== 'Sent' ? '<div class="ob-err">' + NPA.esc(m.last_error) + '</div>' : '') + '</td>' +
        '<td><span class="ob-st ' + m.status + '">' + {Queued: 'Waiting', Failed: 'Failed', Sent: 'Sent', Cancelled: 'Cancelled'}[m.status] + '</span>' + (m.attempts > 1 ? '<div class="muted" style="font-size:11px">' + m.attempts + ' tries</div>' : '') + (m.next_try_at && m.status !== 'Sent' ? '<div class="muted" style="font-size:11px">next ' + NPA.esc(String(m.next_try_at).slice(11, 16)) + '</div>' : '') + '</td>' +
        '<td><div class="npa-row-actions">' + (m.status === 'Failed' || m.status === 'Queued' ? <?= $canSet ? 'true' : 'false' ?> ? '<button class="npa-btn ghost sm" type="button" data-retry="' + m.mail_id + '"><i class="fa-solid fa-rotate"></i> Send now</button>' : '' : '') + (m.status === 'Failed' || m.status === 'Queued' ? '<button class="npa-btn ghost sm icon" type="button" title="Cancel" data-cancel="' + m.mail_id + '"><i class="fa-solid fa-xmark"></i></button>' : '') + '</div></td></tr>';
    }).join('') : '<tr><td colspan="5"><div class="npa-empty"><i class="fa-solid fa-envelope-open"></i><b>No emails here</b><span>Email an invoice from its view, a statement from Customers, or send payment reminders.</span></div></td></tr>';
  }
  document.querySelector('#obTable tbody').addEventListener('click', function (e) {
    var s = e.target.closest('[data-see]'), r = e.target.closest('[data-retry]'), c = e.target.closest('[data-cancel]');
    if (s) { e.preventDefault(); NPA.post('mail.outbox.view', {mail_id: s.dataset.see}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      var m = res.mail, d = NPA.openDialog('Email · ' + (kinds[m.kind] || m.kind), m.subject, 'To ' + m.to_email + ' · ' + m.status, '<iframe sandbox="" style="width:100%;height:60vh;border:1px solid #e2e8f0;border-radius:12px;background:#fff"></iframe>');
      d.querySelector('iframe').srcdoc = m.body_html; // sandboxed: no scripts, no links followed inside the preview
    }); }
    if (r) NPA.post('mail.outbox.retry', {mail_id: r.dataset.retry}).then(function (res) { NPA.alert(res.status !== 'success' ? 'error' : (res.sent ? 'success' : 'warning'), res.status !== 'success' ? 'Not sent' : (res.sent ? 'Sent' : 'Still not sent'), res.message); loadOut(); });
    if (c) NPA.act('mail.outbox.cancel', {mail_id: c.dataset.cancel}, {title: 'Cancel this email?', text: 'It will not be sent.', button: 'Cancel it', danger: true, sound: false, doneTitle: 'Cancelled', onSuccess: loadOut});
  });
  document.querySelectorAll('[name=ob_s]').forEach(function (r) { r.addEventListener('change', loadOut); });
  document.getElementById('obFind').addEventListener('input', drawOut);

  // Payment reminders
  var remForm = document.getElementById('remForm');
  function loadRem() {
    if (!remForm) return;
    NPA.post('mail.reminders.list', {}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      rem = res.customers; var s = res.settings;
      remForm.reminder_enabled.checked = !!s.enabled; remForm.reminder_after_days.value = s.after; remForm.reminder_every_days.value = s.every;
      document.getElementById('remLast').textContent = s.enabled ? 'Checked once a day' + (s.last_run ? '; last on ' + NPA.date(s.last_run) : '') + '. Only customers with an email address are reminded.' : 'Off: reminders go only when you send them here.';
      document.querySelector('#remTable tbody').innerHTML = rem.length ? rem.map(function (c, i) {
        var ok = /@/.test(c.email || '');
        return '<tr><td>' + (ok ? '<input type="checkbox" data-r="' + i + '">' : '') + '</td><td><b>' + NPA.esc(c.name) + '</b><div class="muted" style="font-size:12px">' + c.invoices + ' unpaid invoice' + (c.invoices === 1 ? '' : 's') + ' · ' + NPA.money(c.open, res.symbol) + ' in all</div></td>' +
          '<td>' + (ok ? NPA.esc(c.email) : '<span style="color:#b91c1c;font-weight:700">No email</span> <a href="#" data-goto="accounting/customers.php">add</a>') + '</td><td class="r num strong" style="color:#b91c1c">' + NPA.money(c.overdue, res.symbol) + '</td><td class="r num">' + c.oldest_days + ' days</td>' +
          '<td>' + (c.last_reminder ? NPA.esc(String(c.last_reminder).slice(0, 10)) : '<span class="muted">never</span>') + (c.due_auto && s.enabled ? '<div class="muted" style="font-size:11px">due today</div>' : '') + '</td></tr>';
      }).join('') : '<tr><td colspan="6"><div class="npa-empty"><i class="fa-solid fa-circle-check"></i><b>No overdue invoices</b><span>Every customer is up to date.</span></div></td></tr>';
      document.querySelectorAll('#remTable [data-goto]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); NPA.reload(a.dataset.goto); }); });
      picks();
    });
  }
  function picks() { var n = document.querySelectorAll('#remTable [data-r]:checked').length, b = document.getElementById('remSend'); if (b) { b.disabled = !n; b.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Send ' + (n ? n + ' reminder' + (n === 1 ? '' : 's') : 'reminders'); } }
  if (remForm) {
    document.querySelector('#remTable').addEventListener('change', picks);
    document.getElementById('remAll').addEventListener('change', function () { var on = this.checked; document.querySelectorAll('#remTable [data-r]').forEach(function (c) { c.checked = on; }); picks(); });
    var rs = document.getElementById('remSend');
    if (rs) rs.addEventListener('click', function () {
      var ids = Array.from(document.querySelectorAll('#remTable [data-r]:checked')).map(function (c) { return rem[+c.dataset.r].customer_id; });
      Swal.fire({title: 'Send ' + ids.length + ' reminder' + (ids.length === 1 ? '' : 's') + '?', input: 'textarea', inputLabel: 'Add a line (optional), e.g. our bank details', inputPlaceholder: 'Pay to GTBank 0123456789, Musa Traders Ltd', showCancelButton: true, confirmButtonText: 'Send', customClass: {popup: 'npa-swal'}}).then(function (r) {
        if (!r.isConfirmed) return;
        var data = {note: r.value || ''}; ids.forEach(function (id, i) { data['customer_id[' + i + ']'] = id; });
        NPA.post('mail.reminders.send', data).then(function (res) { NPA.alert(res.status === 'success' ? 'success' : 'error', res.status === 'success' ? 'Reminders' : 'Not sent', res.message); loadRem(); loadOut(); });
      });
    });
    if (remForm.querySelector('[type=submit]')) NPA.bindForm(remForm, 'mail.settings.save', 'control/outbox.php', {successTitle: 'Saved', onSuccess: function (res) { NPA.alert('success', 'Saved', res.message); loadRem(); }});
  }
  var tf = document.getElementById('testForm');
  if (tf) tf.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = tf.querySelector('[type=submit]'); btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Sending…';
    NPA.post('mail.test', {to: tf.to.value}).then(function (res) {
      btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-vial"></i> Send test';
      NPA.alert(res.status !== 'success' ? 'error' : (res.sent ? 'success' : 'error'), res.sent ? 'It works' : 'Not sent', res.message); loadOut();
    });
  });
  loadOut();
}());
</script>
    <?php
    acc_end();
}
