<?php

declare(strict_types=1);

// Administration & Control: Smart Insights (v14). Automatic checks for risks, mistakes and opportunities over a period
// (control/insights_lib.php), shown as cards with the documents behind them and where to act. Findings can be dismissed
// (per browser). With the OpenAI key set, "Summarise with AI" turns the findings into a short to-do list.

require_once __DIR__ . '/ctl_lib.php';

if (acc_page_start($pdo, 'insights')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('insights', 'Smart <em>insights</em>', 'Automatic checks on your books.', null);
        acc_need_company();
        acc_end();
        return;
    }

    acc_hero('insights', 'Smart <em>insights</em>',
        'NextPrime checks your books for things a sharp accountant would spot: duplicate bills, sales below cost, customers over their limit, cash below zero, bank-detail fraud patterns, slow stock, falling margins and more. Each finding shows the documents behind it.',
        $company, [], '');
    ?>
<style>
  .in-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin-top:20px}
  .in-sum{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-top:14px}
  .in-sum div{padding:14px;border-radius:16px;background:#fff;border:1px solid #e8eaf3;cursor:pointer}.in-sum div.on{outline:2px solid #4338ca}
  .in-sum small{display:block;color:#64748b;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}.in-sum b{font:800 24px "Plus Jakarta Sans",sans-serif}
  .in-card{position:relative;padding:16px 18px 14px 22px;border-radius:16px;background:#fff;border:1px solid #e8eaf3;margin-top:12px;overflow:hidden}
  .in-card:before{content:"";position:absolute;left:0;top:0;bottom:0;width:6px}
  .in-card.high:before{background:#dc2626}.in-card.medium:before{background:#f59e0b}.in-card.low:before{background:#94a3b8}.in-card.good:before{background:#10b981}
  .in-card h3{margin:2px 0 4px;font:800 15px "Plus Jakarta Sans",sans-serif}.in-card p{margin:0;color:#475569;font-size:13px}
  .in-tag{display:inline-block;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;margin-right:6px}
  .in-tag.high{background:#fef2f2;color:#b91c1c}.in-tag.medium{background:#fff7ed;color:#c2410c}.in-tag.low{background:#f1f5f9;color:#475569}.in-tag.good{background:#ecfdf5;color:#047857}
  .in-docs{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}.in-docs span,.in-docs a{padding:4px 9px;border-radius:9px;background:#f6f7fb;font-size:12px;text-decoration:none;color:inherit}
  .in-docs a:hover{background:#eef0ff}.in-act{display:flex;gap:8px;justify-content:flex-end;margin-top:10px}
  .in-ai{margin-top:14px;padding:16px 18px;border-radius:16px;background:linear-gradient(135deg,#eef0ff,#f5f3ff);border:1px solid #c7cbff}
  .in-ai ul{margin:8px 0 0 18px;padding:0}.in-ai li{margin:4px 0}
  @media (max-width:760px){.in-sum{grid-template-columns:repeat(2,1fr)}}
  .dark .in-sum div,.dark .in-card{background:#12162b;border-color:#232842}.dark .in-card p{color:#cbd5e1}.dark .in-docs span,.dark .in-docs a{background:#171b33}.dark .in-ai{background:#1e2250;border-color:#323a7a}
</style>
<div class="in-bar">
  <div class="npa-seg" id="inPeriod"><label><input type="radio" name="in_p" value="30"><span>Last 30 days</span></label><label><input type="radio" name="in_p" value="90" checked><span>Last 90 days</span></label><label><input type="radio" name="in_p" value="365"><span>Last 12 months</span></label></div>
  <span style="flex:1"></span>
  <label style="display:flex;gap:6px;align-items:center;font-size:13px"><input type="checkbox" id="inShowHidden"> Show dismissed</label>
  <button class="npa-btn ghost sm" type="button" id="inRerun"><i class="fa-solid fa-rotate"></i> Check again</button>
  <button class="npa-btn gold sm" type="button" id="inAi" hidden><i class="fa-solid fa-wand-magic-sparkles"></i> Summarise with AI</button>
</div>
<div class="in-sum" id="inSum"></div>
<div id="inAiBox"></div>
<div id="inList"></div>
<script>
(function () {
  var found = [], level = '', key = 'npIns_' + <?= (int) $company['company_id'] ?>, hidden = {}, period = null;
  try { hidden = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) {}
  var LV = {high: ['Act now', 'fa-circle-exclamation'], medium: ['Look soon', 'fa-triangle-exclamation'], low: ['Worth a look', 'fa-circle-info'], good: ['Good news', 'fa-thumbs-up']};
  function range() { var d = +document.querySelector('[name=in_p]:checked').value, t = new Date(), f = new Date(Date.now() - d * 86400000); var y = function (x) { return x.getFullYear() + '-' + String(x.getMonth() + 1).padStart(2, '0') + '-' + String(x.getDate()).padStart(2, '0'); }; return {from: y(f), to: y(t)}; }
  function render() {
    var show = document.getElementById('inShowHidden').checked, list = found.filter(function (f) { return (show || !hidden[f.id]) && (!level || f.level === level); }), counts = {high: 0, medium: 0, low: 0, good: 0};
    found.forEach(function (f) { if (!hidden[f.id]) counts[f.level]++; });
    document.getElementById('inSum').innerHTML = Object.keys(LV).map(function (k) { return '<div data-l="' + k + '" class="' + (level === k ? 'on' : '') + '"><small><i class="fa-solid ' + LV[k][1] + '"></i> ' + LV[k][0] + '</small><b>' + counts[k] + '</b></div>'; }).join('');
    document.getElementById('inList').innerHTML = list.length ? list.map(function (f, i) {
      var docs = (f.docs || []).map(function (d) { return d[1] ? '<a href="#" data-v="' + d[1] + '"><b>' + NPA.esc(d[0]) + '</b>' + (d[2] ? ' · ' + NPA.esc(d[2]) : '') + '</a>' : '<span><b>' + NPA.esc(d[0]) + '</b>' + (d[2] ? ' · ' + NPA.esc(d[2]) : '') + '</span>'; }).join('');
      return '<div class="in-card ' + f.level + '" style="' + (hidden[f.id] ? 'opacity:.55' : '') + '"><span class="in-tag ' + f.level + '">' + LV[f.level][0] + '</span><span class="muted" style="font-size:12px;font-weight:700">' + NPA.esc(f.area) + '</span>' +
        '<h3>' + NPA.esc(f.title) + '</h3><p>' + NPA.esc(f.detail) + '</p>' + (docs ? '<div class="in-docs">' + docs + '</div>' : '') +
        '<div class="in-act"><button class="npa-btn ghost sm" type="button" data-hide="' + NPA.esc(f.id) + '">' + (hidden[f.id] ? '<i class="fa-solid fa-eye"></i> Bring back' : '<i class="fa-solid fa-eye-slash"></i> Dismiss') + '</button>' + (f.page ? '<button class="npa-btn sm" type="button" data-go="' + NPA.esc(f.page) + '"><i class="fa-solid fa-arrow-right"></i> ' + NPA.esc(f.action || 'Open') + '</button>' : '') + '</div></div>';
    }).join('') : '<div class="npa-card" style="margin-top:12px"><div class="npa-empty"><i class="fa-solid fa-circle-check"></i><b>' + (found.length ? 'Nothing in this group' : 'All clear') + '</b><span>' + (found.length ? 'Choose another box above.' : 'The checks found nothing to worry about in this period.') + '</span></div></div>';
  }
  function load() {
    period = range();
    document.getElementById('inList').innerHTML = '<div class="npa-note" style="margin-top:12px"><i class="fa-solid fa-circle-notch fa-spin"></i><span>Checking the books…</span></div>';
    document.getElementById('inAiBox').innerHTML = '';
    NPA.post('ctl.insights.run', period).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      found = res.insights; document.getElementById('inAi').hidden = !res.ai; render();
    });
  }
  // AI text: a first sentence and "- " bullets; shown as text, never as HTML from the service.
  function aiHtml(t) {
    var lines = t.split(/\n+/).map(function (l) { return l.trim(); }).filter(Boolean), intro = [], bullets = [];
    lines.forEach(function (l) { if (/^([-*•]|\d+[.)])\s+/.test(l)) bullets.push(l.replace(/^([-*•]|\d+[.)])\s+/, '').replace(/\*\*/g, '')); else intro.push(l.replace(/\*\*/g, '')); });
    return '<b><i class="fa-solid fa-wand-magic-sparkles"></i> AI summary</b><p style="margin:6px 0 0">' + NPA.esc(intro.join(' ')) + '</p>' + (bullets.length ? '<ul>' + bullets.map(function (b) { return '<li>' + NPA.esc(b) + '</li>'; }).join('') + '</ul>' : '') + '<div class="muted" style="font-size:11.5px;margin-top:8px">Written by AI from the findings below; check before acting.</div>';
  }
  document.getElementById('inAi').addEventListener('click', function () {
    var box = document.getElementById('inAiBox');
    NPA.confirm('Send the findings to OpenAI?', 'The ' + found.length + ' findings (titles, names and amounts, not your books) are sent to OpenAI to write a short summary.', 'Send and summarise').then(function (ok) {
      if (!ok) return;
      box.innerHTML = '<div class="in-ai"><i class="fa-solid fa-circle-notch fa-spin"></i> Writing the summary…</div>';
      NPA.post('ctl.insights.ai', period).then(function (res) { box.innerHTML = res.status === 'success' ? '<div class="in-ai">' + aiHtml(res.summary) + '</div>' : '<div class="npa-note bad" style="margin-top:14px"><i class="fa-solid fa-triangle-exclamation"></i><span>' + NPA.esc(res.message) + '</span></div>'; });
    });
  });
  document.getElementById('inSum').addEventListener('click', function (e) { var d = e.target.closest('[data-l]'); if (!d) return; level = level === d.dataset.l ? '' : d.dataset.l; render(); });
  document.getElementById('inList').addEventListener('click', function (e) {
    var v = e.target.closest('[data-v]'), h = e.target.closest('[data-hide]'), g = e.target.closest('[data-go]');
    if (v) { e.preventDefault(); NPA.view(v.dataset.v); }
    if (h) { if (hidden[h.dataset.hide]) delete hidden[h.dataset.hide]; else hidden[h.dataset.hide] = 1; try { localStorage.setItem(key, JSON.stringify(hidden)); } catch (x) {} render(); }
    if (g) NPA.reload(g.dataset.go, {});
  });
  document.querySelectorAll('[name=in_p]').forEach(function (r) { r.addEventListener('change', load); });
  document.getElementById('inShowHidden').addEventListener('change', render);
  document.getElementById('inRerun').addEventListener('click', load);
  load();
}());
</script>
    <?php
    acc_end();
}
