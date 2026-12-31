<?php

declare(strict_types=1);

// Administration & Control: Approvals Inbox (v14). Everything waiting for the user's approval in the open company,
// approved or rejected here through the same actions as on each module page (so every rule and log still applies),
// one at a time or several together. The automatic approval limits are set here too.

require_once __DIR__ . '/ctl_lib.php';

if (acc_page_start($pdo, 'approvals')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('approvals', 'Approvals <em>inbox</em>', 'Everything waiting for your approval.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $sym = (string) $company['currency_symbol'];
    $canLimits = acc_allowed($pdo, 'control.approvals.settings');
    acc_hero('approvals', 'Approvals <em>inbox</em>',
        'Purchase orders, sales orders, requisitions and stock counts waiting for your decision, oldest first. Approve or reject here, or several at once; each decision is recorded exactly as on its own page.',
        $company, [], '');
    ?>
<style>
  .ap-row{display:grid;grid-template-columns:28px 40px 1fr auto auto;gap:12px;align-items:center;padding:12px 14px;border-bottom:1px solid #f1f5f9}
  .ap-row:hover{background:#fafbff}.ap-ic{width:40px;height:40px;display:grid;place-items:center;border-radius:12px;background:#eef0ff;color:#4338ca}
  .ap-row b{font-size:14px}.ap-meta{color:#64748b;font-size:12.5px}.ap-amt{font:800 15px "Plus Jakarta Sans",sans-serif;font-variant-numeric:tabular-nums;text-align:right}
  .ap-late{color:#b91c1c;font-weight:700}.ap-btns{display:flex;gap:6px}
  @media (max-width:760px){.ap-row{grid-template-columns:28px 1fr}.ap-ic,.ap-amt{display:none}.ap-btns{grid-column:2}}
  .dark .ap-row{border-color:#232842}.dark .ap-row:hover{background:#171b33}
</style>
<div class="npa-grid half" style="margin-top:20px;grid-template-columns:2fr 1fr">
  <section class="npa-card" style="margin:0">
    <div class="npa-card-h"><div><h2>Waiting for you</h2><p id="apSub">Loading…</p></div>
      <div class="npa-bar"><div class="npa-seg" id="apKinds"><label><input type="radio" name="ap_k" value="" checked><span>All</span></label><?php foreach (CTL_APPROVALS as $k => $a) : ?><label><input type="radio" name="ap_k" value="<?= e($k) ?>"><span><?= e($a[0]) ?>s</span></label><?php endforeach; ?></div></div></div>
    <div id="apOthers"></div>
    <div id="apList"></div>
    <div id="apBar" hidden style="position:sticky;bottom:10px;display:flex;align-items:center;gap:12px;margin-top:10px;padding:12px 16px;border-radius:14px;background:#0d0f24;color:#fff">
      <span id="apSel"></span><span style="flex:1"></span>
      <button class="npa-btn danger sm" type="button" id="apRejectSel"><i class="fa-solid fa-xmark"></i> Reject</button>
      <button class="npa-btn gold sm" type="button" id="apApproveSel"><i class="fa-solid fa-check"></i> Approve selected</button></div>
  </section>
  <section class="npa-card" style="margin:0">
    <div class="npa-card-h"><div><h2>Automatic approval</h2><p>Documents up to these totals are approved the moment they are submitted. 0 means every one needs an approver.</p></div></div>
    <form id="apLimits" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
      <div class="npa-field full"><label>Sales orders up to</label><input name="so_auto_approve_limit" data-money class="right" inputmode="decimal" value="<?= e(number_format((float) $company['so_auto_approve_limit'], 2)) ?>"<?= $canLimits ? '' : ' disabled' ?>></div>
      <div class="npa-field full"><label>Purchase orders up to</label><input name="po_auto_approve_limit" data-money class="right" inputmode="decimal" value="<?= e(number_format((float) $company['po_auto_approve_limit'], 2)) ?>"<?= $canLimits ? '' : ' disabled' ?>></div>
      <div class="npa-field full"><label>Requisitions up to (estimated)</label><input name="req_auto_approve_limit" data-money class="right" inputmode="decimal" value="<?= e(number_format((float) $company['req_auto_approve_limit'], 2)) ?>"<?= $canLimits ? '' : ' disabled' ?>></div>
      <div class="full npa-note"><i class="fa-solid fa-shield-halved"></i><span>Stock counts always need an approver. Approving your own documents is <?= (int) $company['allow_self_approval'] === 1 ? '<b>allowed</b> (flagged and logged)' : '<b>not allowed</b>' ?>: change it in Company › Security &amp; Controls.</span></div>
      <?php if ($canLimits) : ?><div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save limits</button></div><?php endif; ?>
    </form>
  </section>
</div>

<script>
(function () {
  var page = 'control/approvals.php', items = [], picked = {};
  var list = document.getElementById('apList');
  function kind() { return document.querySelector('[name=ap_k]:checked').value; }
  function render() {
    var k = kind(), shown = items.filter(function (x) { return !k || x.kind === k; }), waiting = items.filter(function (x) { return x.can_decide; });
    document.getElementById('apSub').textContent = waiting.length ? waiting.length + ' waiting for your decision, oldest first.' : 'Nothing is waiting for you.';
    if (!shown.length) { list.innerHTML = '<div class="npa-empty"><i class="fa-solid fa-inbox"></i><b>All clear</b><span>Nothing here is waiting for your approval.</span></div>'; bar(); return; }
    list.innerHTML = shown.map(function (x) {
      var i = items.indexOf(x);
      return '<div class="ap-row"><span>' + (x.can_decide ? '<input type="checkbox" data-pick="' + i + '"' + (picked[i] ? ' checked' : '') + '>' : '') + '</span><span class="ap-ic"><i class="fa-solid ' + x.icon + '"></i></span>' +
        '<div><b>' + NPA.esc(x.label) + ' <a href="#" data-open="' + i + '"><span class="npa-code">' + NPA.esc(x.no) + '</span></a></b><div class="ap-meta">' + NPA.esc(x.party) + (x.detail ? ' · ' + NPA.esc(x.detail) : '') + '</div>' +
        '<div class="ap-meta">From ' + NPA.esc(x.by) + ' · <span class="' + (x.days >= 3 ? 'ap-late' : '') + '">' + (x.days ? 'waiting ' + x.days + ' day' + (x.days === 1 ? '' : 's') : 'today') + '</span>' + (x.mine ? ' · <b>you raised this</b>' : '') + '</div></div>' +
        '<div class="ap-amt">' + (x.amount === null ? '' : NPA.money(x.amount, x.symbol)) + '</div>' +
        '<div class="ap-btns">' + (x.can_decide ? '<button class="npa-btn danger sm icon" type="button" title="Reject" data-rej="' + i + '"><i class="fa-solid fa-xmark"></i></button><button class="npa-btn sm" type="button" data-ok="' + i + '"><i class="fa-solid fa-check"></i> Approve</button>' : '<span class="npa-badge info" title="Someone else must approve what you raised">Needs another approver</span>') + '</div></div>';
    }).join('');
    bar();
  }
  function bar() { var n = Object.keys(picked).length; document.getElementById('apBar').hidden = !n; document.getElementById('apSel').innerHTML = '<b>' + n + '</b> selected'; }
  function data(x, approve, note) { var d = {decision: approve ? 'approve' : 'reject'}; d[x.id_field] = x.id; if (note) d.reason = note; return d; }
  function load() {
    NPA.post('ctl.approvals.list', {}).then(function (res) {
      if (res.status !== 'success') { list.innerHTML = '<div class="npa-note bad"><i class="fa-solid fa-triangle-exclamation"></i><span>' + NPA.esc(res.message) + '</span></div>'; return; }
      items = res.items; picked = {};
      document.getElementById('apOthers').innerHTML = res.others.length ? '<div class="npa-note" style="margin:0 0 10px"><i class="fa-solid fa-building"></i><span>Also waiting in other companies: ' + res.others.map(function (o) { return '<b>' + NPA.esc(o.name) + '</b> (' + o.count + ')'; }).join(', ') + '. Open that company to decide them.</span></div>' : '';
      render();
      if (window.npBellRefresh) window.npBellRefresh();
    });
  }
  function one(x, approve) {
    NPA.act(x.task, data(x, approve), approve
      ? {reason: true, optional: true, title: 'Approve ' + x.no + '?', text: x.label + ' for ' + x.party + (x.amount !== null ? ', ' + NPA.money(x.amount, x.symbol) : '') + '. Add a note if you like.', placeholder: 'Note (optional)', button: 'Approve', doneTitle: 'Approved', onSuccess: load}
      : {reason: true, danger: true, title: 'Reject ' + x.no + '?', text: 'Say why, so ' + x.by + ' can correct it and resubmit.', button: 'Reject', sound: false, doneTitle: 'Rejected', onSuccess: load});
  }
  // Several at once: the same action for each, one after another; a refusal on one does not stop the rest.
  function many(approve) {
    var sel = Object.keys(picked).map(function (i) { return items[+i]; });
    var go = function (note) {
      var done = 0, failed = [];
      (function next(i) {
        if (i >= sel.length) { NPA.alert(failed.length ? 'warning' : 'success', (approve ? 'Approved ' : 'Rejected ') + done + ' of ' + sel.length, failed.length ? failed.join(' · ') : 'Every decision is in the edit log.'); load(); return; }
        NPA.post(sel[i].task, data(sel[i], approve, note)).then(function (res) { if (res.status === 'success') done++; else failed.push(sel[i].no + ': ' + res.message); next(i + 1); });
      }(0));
    };
    if (approve) { NPA.confirm('Approve ' + sel.length + ' document' + (sel.length === 1 ? '' : 's') + '?', sel.map(function (x) { return x.no; }).join(', '), 'Approve all').then(function (ok) { if (ok) go(''); }); return; }
    Swal.fire({title: 'Reject ' + sel.length + ' document' + (sel.length === 1 ? '' : 's') + '?', input: 'text', inputLabel: 'Reason (sent to each maker)', showCancelButton: true, confirmButtonText: 'Reject all',
      inputValidator: function (v) { return (v || '').trim().length < 3 ? 'Give a short reason.' : undefined; }}).then(function (r) { if (r.isConfirmed) go(r.value.trim()); });
  }
  list.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ok],[data-rej],[data-open]'); if (!b) return; e.preventDefault();
    if (b.dataset.open !== undefined) return NPA.reload(items[+b.dataset.open].page);
    one(items[+(b.dataset.ok || b.dataset.rej)], b.dataset.ok !== undefined);
  });
  list.addEventListener('change', function (e) { var c = e.target.closest('[data-pick]'); if (!c) return; if (c.checked) picked[c.dataset.pick] = 1; else delete picked[c.dataset.pick]; bar(); });
  document.querySelectorAll('[name=ap_k]').forEach(function (r) { r.addEventListener('change', render); });
  document.getElementById('apApproveSel').addEventListener('click', function () { many(true); });
  document.getElementById('apRejectSel').addEventListener('click', function () { many(false); });
  var lf = document.getElementById('apLimits'); if (lf && lf.querySelector('[type=submit]')) NPA.bindForm(lf, 'ctl.limits.save', page, {successTitle: 'Limits saved'});
  load();
}());
</script>
    <?php
    acc_end();
}
