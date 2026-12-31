<?php

declare(strict_types=1);

// Administration & Control: Notifications (v14). The signed-in user's own notifications: approvals waiting for them,
// decisions on what they raised, and the daily reminders. Filters and marking read happen in the browser.

require_once __DIR__ . '/ctl_lib.php';

if (acc_page_start($pdo, 'notifications')) {
    $company = acc_company($pdo);
    acc_hero('notifications', 'Your <em>notifications</em>',
        'What NextPrime wants you to know: documents waiting for your approval, decisions on what you raised, and each morning a reminder of what needs attention in your part of the business. The bell at the top shows the newest.',
        $company, [], '');
    ?>
<style>
  .nt-row{display:flex;gap:12px;align-items:flex-start;padding:13px 14px;border-bottom:1px solid #f1f5f9;cursor:pointer}
  .nt-row:hover{background:#fafbff}.nt-row.unread{background:#fafbff}.nt-row.unread b{font-weight:800}
  .nt-ic{width:36px;height:36px;flex:0 0 36px;display:grid;place-items:center;border-radius:11px}
  .nt-ic.bad{background:#fef2f2;color:#b91c1c}.nt-ic.warn{background:#fff7ed;color:#c2410c}.nt-ic.good{background:#ecfdf5;color:#047857}.nt-ic.info{background:#eef0ff;color:#4338ca}
  .nt-row .m{color:#64748b;font-size:12.5px}.nt-row .t{color:#94a3b8;font-size:11.5px}.nt-dot{width:9px;height:9px;border-radius:50%;background:#f97316;margin-top:6px}
  .nt-day{padding:10px 14px 6px;color:#94a3b8;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
  .dark .nt-row{border-color:#232842}.dark .nt-row:hover,.dark .nt-row.unread{background:#171b33}
</style>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Notifications</h2><p id="ntSub">Loading…</p></div>
    <div class="npa-bar">
      <div class="npa-seg" id="ntKinds"><?php foreach (['' => 'All', 'approval' => 'Approvals', 'decision' => 'Decisions', 'daily' => 'Daily reminders'] as $k => $l) : ?><label><input type="radio" name="nt_k" value="<?= $k ?>"<?= $k === '' ? ' checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></div>
      <label style="display:flex;gap:6px;align-items:center;font-size:13px"><input type="checkbox" id="ntUnread"> Unread only</label>
      <button class="npa-btn ghost sm" type="button" id="ntAll"><i class="fa-solid fa-check-double"></i> Mark all read</button></div></div>
  <div id="ntList"></div>
</section>
<section class="npa-card" style="margin-top:16px">
  <div class="npa-card-h"><div><h2>Email me a copy</h2><p>Get approval requests and decisions by email too, so nothing waits while you are away from NextPrime.</p></div></div>
  <form id="ntPrefs" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-field"><label>Your email address</label><input name="email" type="email" placeholder="you@company.com"><small>Leave empty for no emails.</small></div>
    <div class="npa-field"><label class="npa-check" style="display:flex;gap:8px;align-items:center;margin-top:24px"><input type="checkbox" name="email_approvals" value="1" style="width:auto"> When something needs my approval</label>
      <label class="npa-check" style="display:flex;gap:8px;align-items:center;margin-top:8px"><input type="checkbox" name="email_decisions" value="1" style="width:auto"> When what I raised is approved or rejected</label></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
  </form>
</section>
<script>
(function () {
  var pf = document.getElementById('ntPrefs');
  NPA.post('mail.prefs.get', {}).then(function (res) { if (res.status !== 'success') return; pf.email.value = res.prefs.email || ''; pf.email_approvals.checked = +res.prefs.email_approvals === 1; pf.email_decisions.checked = +res.prefs.email_decisions === 1; });
  NPA.bindForm(pf, 'mail.prefs.save', 'control/notifications.php', {successTitle: 'Saved', onSuccess: function (res) { NPA.alert('success', 'Saved', res.message); }});
}());
</script>
<script>
(function () {
  var items = [], icons = {approval: 'fa-inbox', decision: 'fa-gavel', daily: 'fa-sun'};
  function day(ts) { var d = new Date(String(ts).replace(' ', 'T')), t = new Date(); t.setHours(0, 0, 0, 0); var diff = Math.round((t - new Date(d.getFullYear(), d.getMonth(), d.getDate())) / 86400000); return diff === 0 ? 'Today' : diff === 1 ? 'Yesterday' : d.toLocaleDateString('en-GB', {weekday: 'long', day: 'numeric', month: 'short'}); }
  function time(ts) { return new Date(String(ts).replace(' ', 'T')).toLocaleTimeString('en-GB', {hour: '2-digit', minute: '2-digit'}); }
  function render() {
    var h = '', last = '';
    items.forEach(function (n, i) {
      var d = day(n.created_at); if (d !== last) { h += '<div class="nt-day">' + d + '</div>'; last = d; }
      h += '<div class="nt-row' + (n.read_at ? '' : ' unread') + '" data-i="' + i + '"><span class="nt-ic ' + n.tone + '"><i class="fa-solid ' + (icons[n.kind] || 'fa-bell') + '"></i></span><div style="flex:1;min-width:0"><b>' + NPA.esc(n.title) + '</b>' +
        (n.body ? '<div class="m">' + NPA.esc(n.body) + '</div>' : '') + '<div class="t">' + time(n.created_at) + (n.company ? ' · ' + NPA.esc(n.company) : '') + (n.resolved_at ? ' · decided' : '') + '</div></div>' + (n.read_at ? '' : '<span class="nt-dot"></span>') + '</div>';
    });
    document.getElementById('ntList').innerHTML = h || '<div class="npa-empty"><i class="fa-solid fa-bell-slash"></i><b>Nothing here</b><span>New approvals, decisions and reminders will appear here.</span></div>';
  }
  function load() {
    var k = document.querySelector('[name=nt_k]:checked').value;
    NPA.post('ctl.notif.list', {kind: k, unread: document.getElementById('ntUnread').checked ? '1' : ''}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      items = res.items; document.getElementById('ntSub').textContent = res.unread + ' unread · ' + items.length + ' shown';
      render();
    });
  }
  document.getElementById('ntList').addEventListener('click', function (e) {
    var r = e.target.closest('[data-i]'); if (!r) return;
    var n = items[+r.dataset.i];
    NPA.post('ctl.notif.read', {id: n.notif_id}).then(function () { if (window.npBellRefresh) window.npBellRefresh(); });
    if (n.link) NPA.reload(n.link, {}); else { n.read_at = 'now'; render(); }
  });
  document.querySelectorAll('[name=nt_k]').forEach(function (r) { r.addEventListener('change', load); });
  document.getElementById('ntUnread').addEventListener('change', load);
  document.getElementById('ntAll').addEventListener('click', function () { NPA.post('ctl.notif.read', {all: '1'}).then(function () { load(); if (window.npBellRefresh) window.npBellRefresh(); }); });
  NPA.post('ctl.notif.feed', {force: '1'}).then(load);
}());
</script>
    <?php
    acc_end();
}
