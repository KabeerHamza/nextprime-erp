<?php

declare(strict_types=1);

/*
 * NextPrime Accounting: shared look (2026-10-16). Same midnight-indigo language as the sign-in page:
 * aurora hero with a seven-step workflow rail, white cards, Plus Jakarta Sans headings. Dark mode follows the
 * portal's body.dark. window.NPA holds the shared client helpers (post to actions.php, confirm, view voucher).
 */

function acc_assets(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
.npa{--ink:#0f172a;--muted:#64748b;--faint:#94a3b8;--line:#e8ebf3;--card:#fff;--soft:#f6f7fb;--indigo:#5b57f2;--indigo-2:#7c5cff;--violet:#a06bff;--cyan:#22b8d6;--gold:#c9a05a;
  --good:#059669;--good-bg:#ecfdf5;--bad:#dc2626;--bad-bg:#fef2f2;--warn:#b45309;--warn-bg:#fffbeb;--display:"Plus Jakarta Sans","Segoe UI",Arial,sans-serif;
  padding:20px clamp(14px,2.2vw,28px) 40px;color:var(--ink);font-size:14px}
.npa *{box-sizing:border-box}
.npa h1,.npa h2,.npa h3{font-family:var(--display);letter-spacing:-.02em;margin:0}
.npa .num{font-variant-numeric:tabular-nums;white-space:nowrap}
.npa .muted{color:var(--muted)}
/* hero */
.npa-hero{position:relative;isolation:isolate;overflow:hidden;border-radius:26px;padding:26px clamp(20px,3vw,34px) 22px;color:#fff;
  background:radial-gradient(60% 120% at 100% 0,rgba(160,107,255,.45),transparent 60%),radial-gradient(50% 100% at 0 100%,rgba(34,184,214,.28),transparent 60%),linear-gradient(140deg,#0d0f24 0%,#1b1b4b 50%,#2f2a8a 100%);
  box-shadow:0 24px 60px rgba(27,27,75,.28)}
.npa-hero:before{content:"";position:absolute;inset:0;z-index:-1;opacity:.5;background-image:linear-gradient(rgba(255,255,255,.05) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.05) 1px,transparent 1px);background-size:40px 40px;mask-image:radial-gradient(70% 90% at 70% 20%,#000,transparent);-webkit-mask-image:radial-gradient(70% 90% at 70% 20%,#000,transparent)}
.npa-hero:after{content:"";position:absolute;left:12%;right:12%;top:0;height:1px;background:linear-gradient(90deg,transparent,rgba(233,201,139,.8),transparent)}
.npa-hero-top{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:18px}
.npa-crumb{display:flex;align-items:center;gap:10px;color:#c7c9ff;font-size:11px;font-weight:700;letter-spacing:.22em;text-transform:uppercase}
.npa-crumb i{color:#e9c98b}
.npa-hero h1{margin:10px 0 6px;font-size:clamp(26px,3vw,38px);font-weight:800;line-height:1.08;color:#fff}
.npa-hero h1 em{font-family:"Instrument Serif",Georgia,serif;font-style:italic;font-weight:400;color:#e2d4ff}
.npa-hero p.lead{margin:0;max-width:640px;color:rgba(226,230,255,.75);font-size:14.5px;line-height:1.6}
.npa-company{display:inline-flex;align-items:center;gap:10px;padding:8px 14px 8px 8px;border:1px solid rgba(255,255,255,.16);border-radius:14px;background:rgba(255,255,255,.07);color:#fff;font-size:13px;backdrop-filter:blur(8px)}
.npa-company b{display:grid;place-items:center;width:30px;height:30px;border-radius:9px;background:linear-gradient(135deg,#f2d9a6,#c9a05a);color:#2a1c05;font-family:var(--display);font-size:13px}
.npa-company small{display:block;color:rgba(226,230,255,.6);font-size:11px}
.npa-actions{display:flex;flex-wrap:wrap;gap:8px}
.npa-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin-top:20px}
.npa-stat{padding:13px 15px;border:1px solid rgba(255,255,255,.12);border-radius:16px;background:linear-gradient(180deg,rgba(255,255,255,.1),rgba(255,255,255,.03))}
.npa-stat small{display:flex;align-items:center;gap:7px;color:rgba(226,230,255,.65);font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase}
.npa-stat small i{color:#e9c98b}
.npa-stat strong{display:block;margin-top:5px;font-family:var(--display);font-size:21px;font-weight:800;letter-spacing:-.02em}
.npa-stat span{display:block;margin-top:2px;color:rgba(226,230,255,.55);font-size:11.5px}
.npa-stat.good strong{color:#7ef0c2}.npa-stat.bad strong{color:#ffb4ac}
/* workflow rail */
.npa-rail{display:flex;gap:6px;margin-top:18px;padding-top:16px;border-top:1px solid rgba(255,255,255,.1);overflow-x:auto;scrollbar-width:none}
.npa-rail::-webkit-scrollbar{display:none}
.npa-rail a{flex:1 0 auto;display:flex;align-items:center;gap:9px;padding:8px 12px;border-radius:12px;color:rgba(226,230,255,.62);font-size:12.5px;font-weight:600;text-decoration:none;white-space:nowrap;transition:background .2s,color .2s}
.npa-rail a:hover{background:rgba(255,255,255,.07);color:#fff}
.npa-rail a b{display:grid;place-items:center;width:22px;height:22px;border-radius:7px;background:rgba(255,255,255,.08);font-size:11px}
.npa-rail a.on{background:rgba(255,255,255,.12);color:#fff;box-shadow:inset 0 0 0 1px rgba(255,255,255,.18)}
.npa-rail a.on b{background:linear-gradient(135deg,#7c79ff,#a06bff);color:#fff}
.npa-rail a.off{pointer-events:none;opacity:.4}
/* buttons */
.npa-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:42px;padding:0 16px;border:0;border-radius:12px;cursor:pointer;font:600 13.5px/1 inherit;font-family:inherit;text-decoration:none;white-space:nowrap;
  color:#fff;background:linear-gradient(110deg,#5b57f2,#7c5cff 55%,#a06bff);box-shadow:0 10px 22px rgba(91,87,242,.28);transition:transform .15s,box-shadow .15s,opacity .15s}
.npa-btn:hover{transform:translateY(-1px);box-shadow:0 14px 28px rgba(91,87,242,.36)}
.npa-btn:disabled{opacity:.6;cursor:wait;transform:none}
.npa-btn.ghost{color:var(--ink);background:var(--card);border:1px solid var(--line);box-shadow:0 1px 2px rgba(15,23,42,.04)}
.npa-btn.ghost:hover{border-color:#c9cbf5;color:var(--indigo)}
.npa-btn.glass{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.22);box-shadow:none;color:#fff}
.npa-btn.gold{background:linear-gradient(135deg,#f2d9a6,#c9a05a);color:#2a1c05;box-shadow:0 10px 22px rgba(201,160,90,.3)}
.npa-btn.danger{background:var(--card);color:var(--bad);border:1px solid #f3c9c9;box-shadow:none}
.npa-btn.sm{height:32px;padding:0 11px;border-radius:9px;font-size:12.5px}
.npa-btn.icon{width:32px;padding:0}
/* layout */
.npa-grid{display:grid;gap:18px;margin-top:20px}
.npa-grid.two{grid-template-columns:minmax(0,1.6fr) minmax(300px,1fr);align-items:start}
.npa-grid.half{grid-template-columns:repeat(2,minmax(0,1fr))}
.npa-card{border:1px solid var(--line);border-radius:22px;background:var(--card);box-shadow:0 1px 2px rgba(15,23,42,.04),0 12px 32px rgba(15,23,42,.05)}
.npa-card-h{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:18px 22px;border-bottom:1px solid var(--line)}
.npa-card-h h2{font-size:16.5px;font-weight:800}
.npa-card-h p{margin:3px 0 0;color:var(--muted);font-size:12.5px}
.npa-card-b{padding:20px 22px}
.npa-sticky{position:sticky;top:16px}
/* forms */
.npa-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 16px}
.npa-form .full{grid-column:1/-1}
.npa-field label{display:block;margin-bottom:6px;color:#334155;font-size:11.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
.npa-field label .req{color:var(--indigo)}
.npa-field small{display:block;margin-top:5px;color:var(--faint);font-size:12px}
.npa input:not([type=checkbox]):not([type=radio]),.npa select,.npa textarea{width:100%;height:44px;padding:0 13px;border:1px solid #dfe3ee;border-radius:12px;background:#fff;color:var(--ink);font:inherit;font-size:14px;outline:none;transition:border-color .15s,box-shadow .15s}
.npa textarea{height:auto;min-height:74px;padding:11px 13px;resize:vertical}
.npa input:focus,.npa select:focus,.npa textarea:focus{border-color:var(--indigo);box-shadow:0 0 0 4px rgba(91,87,242,.12)}
.npa input.right{text-align:right}
.npa-seg{display:inline-flex;flex:0 0 auto;padding:3px;border:1px solid #dfe3ee;border-radius:11px;background:var(--soft);white-space:nowrap}
.npa-seg label{white-space:nowrap}
.npa-seg label{margin:0;padding:7px 14px;border-radius:8px;color:var(--muted);font-size:12.5px;font-weight:700;letter-spacing:0;text-transform:none;cursor:pointer}
.npa-seg input{display:none}
.npa-seg input:checked+span{color:#fff}
.npa-seg label:has(input:checked){background:linear-gradient(110deg,#5b57f2,#7c5cff);color:#fff}
.npa-check{display:inline-flex;align-items:center;gap:8px;color:#334155;font-size:13.5px;font-weight:600;cursor:pointer}
.npa-check input,.npa .npa-check input[type=checkbox]{width:17px!important;height:17px!important;min-width:0!important;margin:0;padding:0;border-radius:4px;appearance:auto;-webkit-appearance:checkbox;accent-color:#5b57f2}
/* tables */
.npa-table-wrap{overflow-x:auto}
.npa-table{width:100%;border-collapse:separate;border-spacing:0;font-size:13.5px}
.npa-table th{position:sticky;top:0;padding:11px 14px;background:var(--soft);color:var(--muted);font-size:11px;font-weight:700;letter-spacing:.08em;text-align:left;text-transform:uppercase;white-space:nowrap;border-bottom:1px solid var(--line)}
.npa-table td{padding:12px 14px;border-bottom:1px solid #f0f2f7;vertical-align:middle}
.npa-table tr:last-child td{border-bottom:0}
.npa-table tbody tr:hover td{background:#fafbff}
.npa-table .r{text-align:right}
.npa-table .c{text-align:center}
.npa-table tfoot td{padding:13px 14px;background:var(--soft);font-weight:800;border-top:1px solid var(--line)}
.npa-table td.strong,.npa-table .strong{font-weight:700}
.npa-table .sub td{color:var(--muted);font-size:12.5px}
.npa-code{display:inline-block;padding:2px 7px;border-radius:6px;background:#eef0ff;color:#4338ca;font:600 11.5px/1.5 ui-monospace,Consolas,monospace}
.npa-badge{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700;white-space:nowrap}
.npa-badge.good{background:var(--good-bg);color:var(--good)}.npa-badge.bad{background:var(--bad-bg);color:var(--bad)}.npa-badge.warn{background:var(--warn-bg);color:var(--warn)}
.npa-badge.info{background:#eef0ff;color:#4338ca}.npa-badge.mute{background:#f1f5f9;color:#64748b}
.npa-row-actions{display:flex;justify-content:flex-end;gap:6px}
.npa-empty{display:grid;place-items:center;gap:8px;padding:46px 20px;color:var(--muted);text-align:center}
.npa-empty i{display:grid;place-items:center;width:54px;height:54px;border-radius:16px;background:#eef0ff;color:var(--indigo);font-size:20px}
.npa-empty b{color:var(--ink);font-family:var(--display);font-size:16px}
.npa-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.npa-toolbar input,.npa-toolbar select{height:38px!important;width:auto!important;min-width:150px;font-size:13px!important}
.npa-note{display:flex;gap:10px;padding:12px 14px;border-radius:14px;background:#f5f6ff;color:#3730a3;font-size:13px;line-height:1.5}
.npa-note.warn{background:var(--warn-bg);color:var(--warn)}.npa-note a{color:inherit;text-decoration:underline}.npa-note.bad{background:var(--bad-bg);color:var(--bad)}.npa-note.good{background:var(--good-bg);color:var(--good)}
.npa-note i{margin-top:2px}
/* summary card (dark) */
.npa-summary{overflow:hidden;border-radius:22px;color:#fff;background:radial-gradient(80% 60% at 100% 0,rgba(160,107,255,.4),transparent 60%),linear-gradient(160deg,#16163d,#0d0f24);box-shadow:0 24px 50px rgba(13,15,36,.3)}
.npa-summary .top{padding:20px 22px 14px;border-bottom:1px solid rgba(255,255,255,.1)}
.npa-summary .top small{color:#e9c98b;font-size:11px;font-weight:700;letter-spacing:.18em;text-transform:uppercase}
.npa-summary .top h3{margin-top:6px;font-size:18px;color:#fff}
.npa-summary .top p{margin:3px 0 0;color:rgba(226,230,255,.6);font-size:12.5px}
.npa-summary .lines{padding:10px 22px}
.npa-summary .ln{display:flex;justify-content:space-between;gap:10px;padding:8px 0;color:rgba(226,230,255,.78);font-size:13.5px}
.npa-summary .ln b{color:#fff;font-variant-numeric:tabular-nums}
.npa-summary .ln.total{margin-top:6px;padding-top:14px;border-top:1px dashed rgba(255,255,255,.2);font-size:15px}
.npa-summary .ln.total b{font-family:var(--display);font-size:24px;font-weight:800}
.npa-summary .foot{padding:6px 22px 22px}
.npa-summary .foot .npa-btn{width:100%;height:50px;font-size:15px}
.npa-summary .msg{margin:10px 0 0;color:#ffd0c8;font-size:12.5px;text-align:center;min-height:16px}
.npa-summary .pill{display:inline-flex;align-items:center;gap:6px;margin-top:10px;padding:4px 10px;border-radius:999px;background:rgba(255,255,255,.12);font-size:12px}
.npa-summary .pill.good{background:rgba(62,230,160,.18);color:#7ef0c2}.npa-summary .pill.bad{background:rgba(255,120,110,.2);color:#ffb4ac}
/* line editor */
.npa-lines td{padding:8px 6px!important;vertical-align:top}
.npa-lines input,.npa-lines select{height:40px!important;border-radius:10px!important}
.npa-lines .rm{display:grid;place-items:center;width:36px;height:40px;border:0;border-radius:10px;background:transparent;color:var(--faint);cursor:pointer}
.npa-lines .rm:hover{background:var(--bad-bg);color:var(--bad)}
/* dialog */
.npa-dialog{width:min(820px,calc(100vw - 24px));max-height:calc(100vh - 40px);padding:0;border:0;border-radius:24px;background:#fff;color:#0f172a;box-shadow:0 40px 100px rgba(13,15,36,.4)}
.npa-dialog::backdrop{background:rgba(13,15,36,.55);backdrop-filter:blur(4px)}
.npa-dialog .dh{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:20px 24px;color:#fff;background:linear-gradient(140deg,#0d0f24,#2f2a8a)}
.npa-dialog .dh small{color:#e9c98b;font-size:11px;font-weight:700;letter-spacing:.18em;text-transform:uppercase}
.npa-dialog .dh h3{margin-top:4px;font-family:"Plus Jakarta Sans",sans-serif;font-size:20px;color:#fff}
.npa-dialog .dh p{margin:3px 0 0;color:rgba(226,230,255,.7);font-size:12.5px}
.npa-dialog .db{padding:18px 24px 22px;overflow:auto;max-height:calc(100vh - 170px)}
.npa-dialog .x{display:grid;place-items:center;width:34px;height:34px;border:0;border-radius:10px;background:rgba(255,255,255,.1);color:#fff;cursor:pointer}
.npa-kv{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:16px}
.npa-kv div{padding:10px 12px;border-radius:12px;background:#f6f7fb}
.npa-kv small{display:block;color:#64748b;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
.npa-kv b{display:block;margin-top:3px;font-size:14px}
/* tree */
.npa-tree-group td{background:#fafbff;font-weight:700}
.npa-tree-group.primary td{background:#f3f4fd;color:#312e81;font-family:var(--display);font-weight:800}
.npa-indent{display:inline-block}
/* dark mode */
.dark .npa{--ink:#e5e7f5;--muted:#9aa3b8;--faint:#6b7488;--line:#232842;--card:#12152a;--soft:#171b33}
.dark .npa input:not([type=checkbox]):not([type=radio]),.dark .npa select,.dark .npa textarea{background:#0f1226;border-color:#2a3050;color:#e5e7f5}
.dark .npa .npa-field label,.dark .npa .npa-check{color:#c7cbe0}
.dark .npa-table tbody tr:hover td{background:#161a33}.dark .npa-table td{border-color:#1d2140}
.dark .npa-tree-group td{background:#151935}.dark .npa-tree-group.primary td{background:#1a1f45;color:#c7c9ff}
.dark .npa-note{background:#1a1f45;color:#c7c9ff}
/* compact header (owner: "the height of the header can be reduced") */
.npa-hero{padding:16px clamp(18px,2.6vw,28px) 12px;border-radius:20px}
.npa-hero-top{align-items:center}
.npa-crumb{font-size:10px;letter-spacing:.2em}
.npa-hero h1{margin:4px 0 2px;font-size:clamp(21px,2.1vw,27px)}
.npa-hero p.lead{max-width:760px;font-size:13px;line-height:1.5;display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden}
.npa-company{padding:6px 12px 6px 6px;font-size:12.5px}.npa-company b{width:26px;height:26px;font-size:12px}
.npa-stats{gap:8px;margin-top:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}
.npa-stat{padding:8px 12px;border-radius:12px}
.npa-stat small{font-size:10px}
.npa-stat strong{margin-top:2px;font-size:16.5px}
.npa-stat span{font-size:11px}
.npa-rail{margin-top:10px;padding-top:9px}
.npa-rail a{padding:5px 10px;font-size:12px}.npa-rail a b{width:19px;height:19px;font-size:10px}
.npa-btn.sm.glass,.npa-hero .npa-btn{height:36px}
.npa-sound{position:absolute;top:12px;right:14px;display:grid;place-items:center;width:30px;height:30px;border:1px solid rgba(255,255,255,.16);border-radius:9px;background:rgba(255,255,255,.06);color:rgba(226,230,255,.8);font-size:12px;cursor:pointer}
.npa-sound:hover{background:rgba(255,255,255,.14);color:#fff}
.npa-hero-top>div:last-child{padding-right:40px}
/* full-width list toolbars */
.npa-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
/* forms in a SweetAlert modal (NPA.modal) */
/* above the portal sidebar (z 9999) and top bar, below the start-up splash */
body .swal2-container{z-index:2147482000!important}
.npa-swal{padding:0!important;border-radius:22px!important;overflow:hidden}
.npa-swal .swal2-title{padding:20px 26px 0!important;font-family:"Plus Jakarta Sans","Segoe UI",sans-serif;font-size:20px!important;font-weight:800;letter-spacing:-.02em;text-align:left!important;color:#0f172a}
.npa-swal .swal2-html-container{margin:0!important;padding:14px 26px 24px!important;text-align:left!important;max-height:calc(100vh - 150px);overflow:auto!important}
.npa-swal .swal2-close{margin-top:8px}
.npa-swal .swal2-validation-message{margin:0 26px 18px!important;border-radius:12px;background:#fef2f2;color:#b91c1c;font-size:13.5px;justify-content:flex-start}
.npa.npa-in-modal{padding:0}
.npa-modal-sub{margin:-4px 0 14px;color:#64748b;font-size:13px}
@media(max-width:1100px){.npa-grid.two,.npa-grid.half{grid-template-columns:minmax(0,1fr)}.npa-sticky{position:static}}
@media(max-width:640px){.npa-form{grid-template-columns:minmax(0,1fr)}.npa-hero{border-radius:20px}.npa-card-h,.npa-card-b{padding-left:16px;padding-right:16px}}
@media print{.npa-hero .npa-rail,.npa-hero .npa-actions,.npa-noprint{display:none!important}.npa-card{box-shadow:none}}
</style>
<script>
window.NPA = (function () {
  // CSRF token: the page header's, or (if a page has none) the one in the form itself (every form has csrf_field()).
  function csrf() { var m = document.querySelector('meta[name="csrf-token"]'), t = m ? m.getAttribute('content') : ''; if (!t) { var f = document.querySelector('input[name="csrf_token"]'); t = f ? f.value : ''; } return t; }
  function syncCsrf(t) { if (!t) return; var m = document.querySelector('meta[name="csrf-token"]'); if (m) m.setAttribute('content', t); document.querySelectorAll('input[name="csrf_token"]').forEach(function (f) { f.value = t; }); }
  function alertBox(icon, title, text) {
    if (window.Swal) return Swal.fire({icon: icon, title: title, text: text, confirmButtonColor: '#5b57f2', timer: icon === 'success' ? 2200 : undefined, showConfirmButton: icon !== 'success'});
    window.alert(title + (text ? '\n' + text : '')); return Promise.resolve();
  }
  function post(task, data) {
    var body = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData) && data) Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
    body.set('task', task); body.set('ajax', '1'); body.set('csrf_token', csrf());
    return fetch('accounting/actions.php', {method: 'POST', body: body, headers: {'X-Requested-With': 'XMLHttpRequest'}})
      .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return {status: 'error', message: r.status === 401 ? 'Your session has expired. Please sign in again.' : 'Unexpected server response.'}; } }); })
      .then(function (res) { syncCsrf(res.csrf); return res; })
      .catch(function () { return {status: 'error', message: 'Could not reach the server.'}; });
  }
  function confirmBox(title, text, button) {
    if (!window.Swal) return Promise.resolve(window.confirm(title + '\n' + (text || '')));
    return Swal.fire({icon: 'warning', title: title, text: text, showCancelButton: true, confirmButtonText: button || 'Yes, continue', confirmButtonColor: '#5b57f2', cancelButtonText: 'Back'}).then(function (r) { return r.isConfirmed; });
  }
  function promptReason(title, text) {
    if (!window.Swal) { var v = window.prompt(title); return Promise.resolve(v ? v : null); }
    return Swal.fire({icon: 'warning', title: title, text: text, input: 'text', inputPlaceholder: 'Reason', showCancelButton: true, confirmButtonText: 'Reverse it', confirmButtonColor: '#dc2626', cancelButtonText: 'Keep it',
      inputValidator: function (v) { return v && v.trim().length >= 3 ? undefined : 'Give a short reason.'; }}).then(function (r) { return r.isConfirmed ? r.value.trim() : null; });
  }
  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[c]; }); }
  // Company number style (set by acc_hero from the company's base-currency settings).
  var fmt = {dec: 2, millions: true, suffix: false, space: false};
  function setFmt(f) { if (f) fmt = f; }
  function number(v) { return Math.abs(Number(v || 0)).toLocaleString(fmt.millions ? 'en-US' : 'en-IN', {minimumFractionDigits: fmt.dec, maximumFractionDigits: fmt.dec}); }
  function withSym(t, sym) { if (!sym) return t; var gap = fmt.space ? ' ' : ''; return fmt.suffix ? t + gap + sym : sym + gap + t; }
  function money(v, sym) { var n = Number(v || 0); return (n < 0 ? '-' : '') + withSym(number(n), sym); }
  function drcr(v, sym) { var n = Number(v || 0); return Math.abs(n) < .005 ? withSym(number(0), sym) : withSym(number(n), sym) + (n > 0 ? ' Dr' : ' Cr'); }
  function date(d) { if (!d) return ''; var p = String(d).slice(0, 10).split('-'); var m = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']; return p[2] + ' ' + m[Number(p[1]) - 1] + ' ' + p[0]; }
  // Reloads an accounting page inside the portal; params become $_GET on the page (the front controller keeps them).
  function reload(page, params) {
    var target = document.getElementById('main-content');
    if (!params || !target) { if (window.loadPage) window.loadPage(page); else window.location.reload(); return; }
    var qs = new URLSearchParams(params); qs.set('ajax', '1'); qs.set('landing_page', page);
    target.style.opacity = '.55';
    fetch('landingPage.php?' + qs.toString(), {headers: {'X-Requested-With': 'XMLHttpRequest'}})
      .then(function (r) { return r.json(); })
      .then(function (res) {
        target.style.opacity = '';
        syncCsrf(res.csrf);
        target.innerHTML = res.html || '';
        target.querySelectorAll('script').forEach(function (s) { var n = document.createElement('script'); Array.from(s.attributes).forEach(function (a) { n.setAttribute(a.name, a.value); }); n.text = s.textContent || ''; s.replaceWith(n); });
      })
      .catch(function () { target.style.opacity = ''; if (window.loadPage) window.loadPage(page); });
  }
  function dialog() {
    var d = document.getElementById('npa-view');
    if (!d) { d = document.createElement('dialog'); d.id = 'npa-view'; d.className = 'npa-dialog'; document.body.appendChild(d); d.addEventListener('click', function (e) { if (e.target === d) d.close(); }); }
    return d;
  }
  function openDialog(kicker, title, sub, html) {
    var d = dialog();
    d.innerHTML = '<div class="dh"><div><small>' + esc(kicker) + '</small><h3>' + esc(title) + '</h3><p>' + esc(sub) + '</p></div><button class="x" type="button" aria-label="Close"><i class="fa-solid fa-xmark"></i></button></div><div class="db">' + html + '</div>';
    d.querySelector('.x').addEventListener('click', function () { d.close(); });
    if (!d.open) d.showModal();
    return d;
  }
  // Voucher detail: header facts, items (sales), ledger lines, settlements.
  function view(id) {
    post('voucher.get', {voucher_id: id}).then(function (res) {
      if (res.status !== 'success') return alertBox('error', 'Not available', res.message);
      var v = res.voucher, s = res.symbol, h = '';
      h += '<div class="npa-kv"><div><small>Date</small><b>' + date(v.voucher_date) + '</b></div>';
      if (v.customer_name) h += '<div><small>Customer</small><b>' + esc(v.customer_name) + '</b></div>';
      if (v.supplier_name) h += '<div><small>Supplier</small><b>' + esc(v.supplier_name) + '</b></div>';
      h += '<div><small>Amount</small><b class="num">' + money(v.total, s) + '</b></div>';
      h += '<div><small>Status</small><b>' + statusBadge(v) + '</b></div>';
      if (v.reference) h += '<div><small>Reference</small><b>' + esc(v.reference) + '</b></div>';
      if (v.voucher_type === 'Purchase') h += '<div><small>Due</small><b>' + date(v.due_date) + '</b></div><div><small>Unpaid</small><b class="num">' + money(v.status === 'Posted' ? v.total - v.paid : 0, s) + '</b></div>';
      if (v.voucher_type === 'Sales') h += '<div><small>Payment</small><b>' + esc(v.payment_mode || 'Credit') + '</b></div><div><small>Outstanding</small><b class="num">' + money(v.status === 'Posted' ? v.total - v.paid : 0, s) + '</b></div>';
      if (Number(v.wht_amount) > 0) h += '<div><small>WHT ' + esc(String(Number(v.wht_rate))) + '% on ' + money(v.wht_base, s) + '</small><b class="num">' + money(v.wht_amount, s) + '</b></div><div><small>Paid out</small><b class="num">' + money(v.total - v.wht_amount, s) + '</b></div>';
      h += '</div>';
      if (v.items && v.items.length) {
        h += '<h3 style="font-size:14px;margin:6px 0 8px">Items</h3><div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Description</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead><tbody>';
        v.items.forEach(function (i) { h += '<tr><td>' + (i.stock_code ? '<span class="npa-code">' + esc(i.stock_code) + '</span> ' : '') + esc(i.description) + (i.warehouse_name ? '<div class="muted" style="font-size:11.5px">from ' + esc(i.warehouse_name) + '</div>' : '') + (i.lots_text ? '<div class="muted" style="font-size:11.5px"><i class="fa-solid fa-barcode"></i> ' + esc(i.lots_text) + '</div>' : '') + '</td><td class="r num">' + Number(i.quantity) + '</td><td class="r num">' + money(i.rate, s) + '</td><td class="r num">' + money(i.amount, s) + '</td></tr>'; });
        h += '</tbody></table></div>';
      }
      h += '<h3 style="font-size:14px;margin:16px 0 8px">Ledger entries</h3><div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Account</th><th>Narration</th><th class="r">Debit</th><th class="r">Credit</th></tr></thead><tbody>';
      var dr = 0, cr = 0;
      v.lines.forEach(function (l) { dr += Number(l.debit); cr += Number(l.credit); h += '<tr><td><span class="npa-code">' + esc(l.code) + '</span> ' + esc(l.account_name) + '</td><td class="muted">' + esc(l.narration || '') + '</td><td class="r num">' + (Number(l.debit) ? money(l.debit, s) : '') + '</td><td class="r num">' + (Number(l.credit) ? money(l.credit, s) : '') + '</td></tr>'; });
      h += '</tbody><tfoot><tr><td colspan="2">Total</td><td class="r num">' + money(dr, s) + '</td><td class="r num">' + money(cr, s) + '</td></tr></tfoot></table></div>';
      if (v.allocations && v.allocations.length) {
        h += '<h3 style="font-size:14px;margin:16px 0 8px">' + ({Sales: 'Payments & credits received', Purchase: 'Payments made', Receipt: 'Invoices settled', Payment: 'Bills settled', CreditNote: 'Invoice settled'}[v.voucher_type] || 'Settlements') + '</h3><div class="npa-table-wrap"><table class="npa-table"><tbody>';
        v.allocations.forEach(function (a) { h += '<tr><td><span class="npa-code">' + esc(a.voucher_no) + '</span></td><td>' + date(a.voucher_date) + '</td><td class="r num">' + money(a.amount, s) + '</td></tr>'; });
        h += '</tbody></table></div>';
      }
      if (v.narration) h += '<div class="npa-note" style="margin-top:14px"><i class="fa-solid fa-quote-left"></i><span>' + esc(v.narration) + '</span></div>';
      if (v.status === 'Reversed') h += '<div class="npa-note warn" style="margin-top:10px"><i class="fa-solid fa-rotate-left"></i><span>Reversed by <a href="#" data-v="' + v.reversed_by + '"><b>' + esc(v.reversed_by_no || 'reversal') + '</b></a>' + (v.cancel_reason ? ': ' + esc(v.cancel_reason) : '') + '. Both vouchers stay on record.</span></div>';
      if (v.status === 'Cancelled') h += '<div class="npa-note bad" style="margin-top:10px"><i class="fa-solid fa-ban"></i><span>Cancelled' + (v.cancel_reason ? ': ' + esc(v.cancel_reason) : '') + '</span></div>';
      if (v.voucher_type === 'Reversal' && v.reversal_of) h += '<div class="npa-note" style="margin-top:10px"><i class="fa-solid fa-rotate-left"></i><span>Reverses <a href="#" data-v="' + v.reversal_of + '"><b>' + esc(v.reference || 'the original') + '</b></a>.</span></div>';
      var canMail = res.can_email && v.status === 'Posted' && (v.voucher_type === 'Sales' || v.voucher_type === 'CreditNote');
      if (res.emails && res.emails.length) h += '<div class="npa-note" style="margin-top:10px"><i class="fa-solid fa-envelope"></i><span>Emailed: ' + res.emails.map(function (m) { return esc(m.to_email) + ' (' + esc(m.status.toLowerCase()) + ', ' + esc(String(m.at).slice(0, 16)) + ')'; }).join('; ') + '</span></div>';
      h += '<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px">' + (canMail ? '<button class="npa-btn" type="button" data-mail><i class="fa-solid fa-envelope"></i> Email to customer</button>' : '') + (Number(v.wht_amount) > 0 ? '<a class="npa-btn ghost" target="_blank" href="tax/print_wht.php?id=' + v.voucher_id + '"><i class="fa-solid fa-file-shield"></i> WHT credit note</a>' : '') + '<a class="npa-btn ghost" href="pdf/download.php?doc=voucher&id=' + v.voucher_id + '"><i class="fa-solid fa-file-pdf"></i> PDF</a><a class="npa-btn ghost" target="_blank" href="accounting/print_voucher.php?id=' + v.voucher_id + '"><i class="fa-solid fa-print"></i> Print</a></div>';
      var d = openDialog({Sales: 'Sales invoice', Receipt: 'Customer receipt', Journal: 'Journal voucher', Reversal: 'Reversing entry', Purchase: 'Purchase invoice', Payment: 'Supplier payment', CreditNote: 'Credit note', Refund: 'Customer refund', VatReturn: 'VAT return settlement', TaxPayment: 'Tax payment'}[v.voucher_type] || 'Voucher', v.voucher_no, 'Posted by ' + (v.created_by_name || v.created_by || 'staff'), h);
      d.querySelectorAll('[data-v]').forEach(function (l) { l.addEventListener('click', function (e) { e.preventDefault(); view(l.dataset.v); }); });
      var mb = d.querySelector('[data-mail]'); if (mb) mb.addEventListener('click', function () { d.close(); emailDoc(v); });
    });
  }
  // Shared email dialog (v16): o = {title, intro, to, task, data, pdf (label of the attachment), saveEmail}.
  function mailDoc(o) {
    Swal.fire({title: o.title, width: 560, showCancelButton: true, confirmButtonText: '<i class="fa-solid fa-paper-plane"></i> Send', customClass: {popup: 'npa-swal'},
      html: '<div style="text-align:left;font-size:14px"><p class="muted" style="margin:0 0 10px">' + esc(o.intro) + '</p>' +
        '<label style="font-weight:700;font-size:12.5px">To</label><input id="npaMailTo" type="email" class="swal2-input" style="margin:4px 0 10px;width:100%" value="' + esc(o.to || '') + '" placeholder="name@example.com">' +
        '<label style="font-weight:700;font-size:12.5px">Message (optional)</label><textarea id="npaMailNote" class="swal2-textarea" style="margin:4px 0 8px;width:100%;height:80px" placeholder="e.g. Thank you for your business."></textarea>' +
        (o.pdf ? '<label style="display:flex;gap:6px;align-items:center;font-size:13px"><input type="checkbox" id="npaMailPdf" checked' + (o.pdfFixed ? ' disabled' : '') + '> <i class="fa-solid fa-file-pdf" style="color:#dc2626"></i> Attach ' + esc(o.pdf) + '</label>' : '') +
        (o.saveEmail && !o.to ? '<label style="display:flex;gap:6px;align-items:center;font-size:13px;margin-top:6px"><input type="checkbox" id="npaMailSave" checked> Save this address</label>' : '') + '</div>',
      preConfirm: function () { var to = document.getElementById('npaMailTo').value.trim(); if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(to)) { Swal.showValidationMessage('Enter the email address.'); return false; } var pf = document.getElementById('npaMailPdf'), sv = document.getElementById('npaMailSave'); return {to: to, note: document.getElementById('npaMailNote').value, attach: !pf || pf.checked ? '1' : '0', save_email: sv && sv.checked ? '1' : ''}; }
    }).then(function (r) {
      if (!r.isConfirmed) return;
      Swal.fire({title: 'Sending…', html: 'Making the PDF and sending the email.', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); }, customClass: {popup: 'npa-swal'}});
      post(o.task, Object.assign({}, o.data, r.value)).then(function (res) {
        if (res.status !== 'success') return alertBox('error', 'Not sent', res.message);
        alertBox(res.sent ? 'success' : 'warning', res.sent ? 'Sent' : 'In the outbox', res.message);
      });
    });
  }
  // Email an invoice / credit note (v15): the address is filled from the customer; a note can be added.
  function emailDoc(v) {
    var isCn = v.voucher_type === 'CreditNote';
    return mailDoc({title: 'Email ' + v.voucher_no, intro: 'To ' + v.customer_name + ': the ' + (isCn ? 'credit note' : 'invoice') + ' summary, a private link to view it online and the PDF.', to: v.customer_email, task: 'mail.invoice', data: {voucher_id: v.voucher_id}, pdf: v.voucher_no + '.pdf', saveEmail: true});
  }

  function statusBadge(v) {
    if (v.voucher_type === 'Reversal') return '<span class="npa-badge warn"><i class="fa-solid fa-rotate-left"></i> Reversal</span>';
    return {Posted: '<span class="npa-badge good">Posted</span>', Reversed: '<span class="npa-badge warn">Reversed</span>', Cancelled: '<span class="npa-badge bad">Cancelled</span>'}[v.status] || esc(v.status);
  }
  // Reverse: posts a reversing voucher dated today; the original and the reversal both stay on record.
  function cancel(id, label, page) {
    promptReason('Reverse ' + label + '?', 'A reversing entry is posted today with debits and credits swapped. The original stays on record.').then(function (reason) {
      if (!reason) return;
      post('voucher.reverse', {voucher_id: id, reason: reason}).then(function (res) {
        if (res.status !== 'success') return alertBox('error', 'Not reversed', res.message);
        chime();
        alertBox('success', 'Reversed', res.message); reload(page);
      });
    });
  }
  function newToken() { return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'np-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12) + Math.random().toString(36).slice(2, 12); }
  // Wires a [data-npa-form] form: posts its fields to a task, then reloads the page.
  // Success chime for notable tasks (posting a voucher, a reversal, creating a company or customer). Generated with
  // Web Audio, so there is no file to load. The speaker button in the header turns it off per browser (localStorage).
  var audio = null;
  function soundOn() { try { return localStorage.getItem('npaSound') !== 'off'; } catch (e) { return true; } }
  function primeSound() {
    try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); if (audio.state === 'suspended') audio.resume(); } catch (e) {}
  }
  function chime() {
    if (!soundOn()) return;
    try {
      primeSound();
      var t = audio.currentTime + 0.02;
      [[783.99, 0], [1046.5, 0.12], [1318.51, 0.24]].forEach(function (n) {
        var o = audio.createOscillator(), g = audio.createGain();
        o.type = 'sine'; o.frequency.value = n[0];
        g.gain.setValueAtTime(0.0001, t + n[1]);
        g.gain.exponentialRampToValueAtTime(0.16, t + n[1] + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, t + n[1] + 0.5);
        o.connect(g); g.connect(audio.destination);
        o.start(t + n[1]); o.stop(t + n[1] + 0.55);
      });
    } catch (e) {}
  }
  function toggleSound(btn) {
    var on = !soundOn();
    try { localStorage.setItem('npaSound', on ? 'on' : 'off'); } catch (e) {}
    if (btn) { btn.querySelector('i').className = 'fa-solid ' + (on ? 'fa-volume-high' : 'fa-volume-xmark'); btn.title = on ? 'Success sound on' : 'Success sound off'; }
    if (on) chime();
  }
  // Currency formatter for amount fields: groups digits while typing (1,250,000), at most 2 decimals, tidies to
  // 1,250,000.00 on leaving the field, and keeps the cursor in place. Follows the company's millions / lakhs setting.
  // The server strips the commas (in_amount), and every calculation here reads values through num(), which does too.
  var MONEY = 'input[name=opening_balance],input[name=credit_limit],input[name="item_rate[]"],input[name=discount],'
    + 'input[name="line_debit[]"],input[name="line_credit[]"],input[name=amount],input[data-alloc],input[data-money]';
  function groupDigits(int) {
    if (fmt.millions) return int.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    if (int.length <= 3) return int;
    return int.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + int.slice(-3);
  }
  function moneyText(raw, finish) {
    var v = String(raw == null ? '' : raw).replace(/[^0-9.]/g, '');
    if (v === '') return '';
    var dot = v.indexOf('.'), int = dot < 0 ? v : v.slice(0, dot), frac = dot < 0 ? null : v.slice(dot + 1).replace(/\./g, '').slice(0, 2);
    int = int.replace(/^0+(?=\d)/, '') || '0';
    if (finish) return groupDigits(int) + '.' + ((frac || '') + '00').slice(0, 2);
    return groupDigits(int) + (frac !== null ? '.' + frac : '');
  }
  function formatMoneyInput(el, finish) {
    var before = el.value, caret = el.selectionStart == null ? before.length : el.selectionStart;
    var digitsLeft = before.slice(0, caret).replace(/[^0-9.]/g, '').length;
    var after = moneyText(before, finish);
    if (after === before) return;
    el.value = after;
    if (document.activeElement === el && !finish) {
      var pos = 0, seen = 0;
      while (pos < after.length && seen < digitsLeft) { if (/[0-9.]/.test(after[pos])) seen++; pos++; }
      try { el.setSelectionRange(pos, pos); } catch (e) {}
    }
  }
  function formatMoneyIn(root) { (root || document).querySelectorAll(MONEY).forEach(function (el) { if (el.value !== '') formatMoneyInput(el, true); }); }
  if (!document.npaNewKey) {
    document.npaNewKey = true;
    document.addEventListener('keydown', function (e) {
      if ((e.key !== 'n' && e.key !== 'N') || e.ctrlKey || e.metaKey || e.altKey || /^(input|textarea|select)$/i.test(e.target.tagName || '') || e.target.isContentEditable) return;
      if ((window.Swal && Swal.isVisible()) || document.querySelector('dialog[open]')) return;
      var btn = document.querySelector('.npa-hero .npa-actions .npa-btn.gold');
      if (btn && btn.offsetParent !== null) { e.preventDefault(); btn.click(); }
    });
  }
  if (!document.npaMoneyBound) {
    document.npaMoneyBound = true;
    document.addEventListener('input', function (e) { var el = e.target; if (el.matches && el.matches(MONEY)) formatMoneyInput(el, false); }, true);
    document.addEventListener('blur', function (e) { var el = e.target; if (el.matches && el.matches(MONEY) && el.value !== '') { formatMoneyInput(el, true); el.dispatchEvent(new Event('input', {bubbles: true})); } }, true);
    document.addEventListener('keydown', function (e) {
      var el = e.target;
      if (!el.matches || !el.matches(MONEY) || e.ctrlKey || e.metaKey || e.altKey || e.key.length !== 1) return;
      if (!/[0-9.]/.test(e.key) || (e.key === '.' && el.value.indexOf('.') > -1 && el.value.slice(el.selectionStart, el.selectionEnd).indexOf('.') < 0)) e.preventDefault();
    }, true);
  }
  // Opens a hidden form wrapper (e.g. <div id="x" hidden><form>…</form></div>) inside a SweetAlert modal. The wrapper is
  // moved in, so its form handlers keep working, and moved back to its place when the modal closes.
  function modal(wrapId, o) {
    o = o || {};
    var wrap = document.getElementById(wrapId);
    if (!wrap) return;
    if (!window.Swal) { wrap.hidden = false; wrap.scrollIntoView({behavior: 'smooth'}); return; }
    var mark = document.createComment('npa-modal-home');
    wrap.parentNode.insertBefore(mark, wrap);
    Swal.fire({
      titleText: o.title || '', html: '<div class="npa npa-in-modal" id="npaModalSlot"></div>', width: o.width || 720,
      showConfirmButton: false, showCloseButton: true, focusConfirm: false, returnFocus: false, customClass: {popup: 'npa-swal'},
      didOpen: function () {
        // The popup may already have been replaced by another one (opened in quick succession): nothing to fill then.
        var slot = document.getElementById('npaModalSlot');
        if (!slot) { if (mark.parentNode) mark.remove(); return; }
        slot.appendChild(wrap);
        wrap.hidden = false;
        formatMoneyIn(wrap);
        if (o.onOpen) o.onOpen(wrap);
        var first = wrap.querySelector('input:not([type=hidden]):not([disabled]):not([readonly]), select, textarea');
        if (first) setTimeout(function () { first.focus(); }, 60);
      },
      willClose: function () {
        wrap.hidden = true;
        if (mark.parentNode) { mark.parentNode.insertBefore(wrap, mark); mark.remove(); }
        if (o.onClose) o.onClose(wrap);
      }
    });
  }
  function bindForm(form, task, page, opts) {
    opts = opts || {};
    if (!form.querySelector('input[name="csrf_token"]')) { var tk = document.createElement('input'); tk.type = 'hidden'; tk.name = 'csrf_token'; tk.value = csrf(); form.insertBefore(tk, form.firstChild); }
    var inModal = function () { return !!form.closest('.swal2-popup'); };
    // In a modal, messages stay inside the modal (SweetAlert shows one popup at a time); elsewhere they are alerts.
    var fail = function (title, message) {
      if (inModal() && window.Swal) { Swal.showValidationMessage(message); return; }
      alertBox('error', title, message);
    };
    form.addEventListener('input', function () { if (inModal() && window.Swal) Swal.resetValidationMessage(); });
    // Posting forms carry one token for their lifetime: a double click or resend reaches the server with the same token
    // and is refused there. A fresh token comes with the reloaded page after a successful post.
    var token = opts.posting ? newToken() : null;
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      primeSound(); // the click unlocks audio for the success chime that follows the save
      var v = opts.validate ? opts.validate(form) : true;
      if (v === false) return;
      if (typeof v === 'string') { fail(opts.errorTitle || 'Check the form', v); return; }
      var btn = form.querySelector('[type=submit]'), html = btn ? btn.innerHTML : '';
      if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Saving...'; }
      var data = new FormData(form);
      if (token) data.set('post_token', token);
      if (opts.extend) opts.extend(data, form);
      post(task, data).then(function (res) {
        if (btn) { btn.disabled = false; btn.innerHTML = html; }
        if (res.status !== 'success') return fail(opts.errorTitle || 'Not saved', res.message);
        if (inModal() && window.Swal) Swal.close();
        if (opts.posting || opts.sound === true || (typeof opts.sound === 'function' && opts.sound(res))) chime();
        alertBox('success', opts.successTitle || 'Saved', res.message);
        if (opts.onSuccess) opts.onSuccess(res); else reload(page);
      });
    });
  }
  function filterTable(input, table) {
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase();
      table.querySelectorAll('tbody tr').forEach(function (tr) { tr.style.display = !q || tr.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none'; });
    });
  }
  // Ledger statement with running balance (opening, entries, closing) and its own date filter.
  function statement(accountId, from, to) {
    var data = {account_id: accountId}; if (from) data.from = from; if (to) data.to = to;
    post('account.statement', data).then(function (res) {
      if (res.status !== 'success') return alertBox('error', 'Not available', res.message);
      var st = res.statement, a = st.account, s = res.symbol, h = '';
      h += '<form class="npa-toolbar npa-st-filter" style="margin-bottom:14px"><input type="date" name="from" value="' + esc(res.from) + '"><input type="date" name="to" value="' + esc(res.to) + '"><button class="npa-btn sm" type="submit"><i class="fa-solid fa-filter"></i> Apply</button></form>';
      h += '<div class="npa-kv"><div><small>Opening</small><b class="num">' + drcr(st.opening, s) + '</b></div><div><small>Entries</small><b>' + st.entries.length + '</b></div><div><small>Closing</small><b class="num">' + drcr(st.closing, s) + '</b></div></div>';
      if (!st.entries.length) h += '<div class="npa-empty"><i class="fa-solid fa-book-open"></i><b>No entries in this period</b></div>';
      else {
        h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Date</th><th>Voucher</th><th>Against</th><th class="r">Debit</th><th class="r">Credit</th><th class="r">Balance</th></tr></thead><tbody>';
        st.entries.forEach(function (e) {
          h += '<tr><td class="num">' + date(e.voucher_date) + '</td><td><a href="#" data-v="' + e.voucher_id + '"><span class="npa-code">' + esc(e.voucher_no) + '</span></a><div class="muted" style="font-size:11.5px">' + esc(e.voucher_type) + '</div></td><td>' + esc(e.against || '') + (e.narration ? '<div class="muted" style="font-size:11.5px">' + esc(e.narration) + '</div>' : '') + '</td>' +
            '<td class="r num">' + (Number(e.debit) ? money(e.debit, s) : '') + '</td><td class="r num">' + (Number(e.credit) ? money(e.credit, s) : '') + '</td><td class="r num strong">' + drcr(e.balance, s) + '</td></tr>';
        });
        h += '</tbody></table></div>';
      }
      var d = openDialog(a.group_name, a.code + ' · ' + a.name, date(res.from) + ' to ' + date(res.to), h);
      d.querySelector('.npa-st-filter').addEventListener('submit', function (e) { e.preventDefault(); statement(accountId, this.from.value, this.to.value); });
      d.querySelectorAll('[data-v]').forEach(function (l) { l.addEventListener('click', function (e) { e.preventDefault(); view(l.dataset.v); }); });
    });
  }
  // Runs a task after a confirmation (or a reason prompt when opts.reason), then reloads the page.
  function act(task, data, opts) {
    opts = opts || {};
    var ask = opts.reason
      ? (window.Swal ? Swal.fire({icon: 'warning', title: opts.title, text: opts.text, input: 'text', inputPlaceholder: opts.placeholder || 'Reason', showCancelButton: true, confirmButtonText: opts.button || 'Continue', confirmButtonColor: opts.danger ? '#dc2626' : '#5b57f2', cancelButtonText: 'Back',
          inputValidator: function (v) { return opts.optional || (v && v.trim().length >= 3) ? undefined : 'Give a short reason.'; }}).then(function (r) { return r.isConfirmed ? (r.value || '').trim() || ' ' : null; })
        : Promise.resolve(window.prompt(opts.title)))
      : confirmBox(opts.title, opts.text, opts.button).then(function (ok) { return ok ? '' : null; });
    return ask.then(function (reason) {
      if (reason === null) return;
      var d = Object.assign({}, data || {}); if (opts.reason) d.reason = reason.trim();
      return post(task, d).then(function (res) {
        if (res.status !== 'success') return alertBox('error', opts.failTitle || 'Not done', res.message);
        if (opts.sound !== false) chime();
        alertBox('success', opts.doneTitle || 'Done', res.message);
        if (opts.onSuccess) opts.onSuccess(res); else reload(opts.page);
      });
    });
  }
  return {mailDoc: mailDoc, act: act, newToken: newToken, moneyText: moneyText, formatMoneyIn: formatMoneyIn, chime: chime, toggleSound: toggleSound, soundOn: soundOn, modal: modal, setFmt: setFmt, statusBadge: statusBadge, statement: statement, post: post, alert: alertBox, confirm: confirmBox, esc: esc, money: money, drcr: drcr, date: date, reload: reload, view: view, cancel: cancel, bindForm: bindForm, openDialog: openDialog, filterTable: filterTable};
}());
</script>
<?php
}

/** Premium page header with the company badge, optional stats/actions and the workflow rail. */
function acc_hero(string $step, string $title, string $lead, ?array $company, array $stats = [], string $actions = ''): void
{
    acc_assets();
    $info = acc_step_info($step);
    $steps = $info['steps'];
    $index = array_search($step, array_keys($steps), true);
    $needsCompany = $info['module'] !== 'Administration & Control';
    ?>
<div class="npa">
<section class="npa-hero">
  <div class="npa-hero-top">
    <div>
      <div class="npa-crumb"><i class="fa-solid fa-diamond"></i> <?= e($info['module']) ?><?= count($steps) > 1 ? ' · Step ' . ((int) $index + 1) . ' of ' . count($steps) : '' ?></div>
      <h1><?= $title ?></h1>
      <p class="lead"><?= e($lead) ?></p>
    </div>
    <div style="display:flex;flex-direction:column;align-items:flex-end;gap:10px">
      <button type="button" class="npa-sound" title="Success sound" onclick="NPA.toggleSound(this)"><i class="fa-solid fa-volume-high"></i></button>
      <script>(function (b) { if (b && !NPA.soundOn()) { b.querySelector('i').className = 'fa-solid fa-volume-xmark'; b.title = 'Success sound off'; } }(document.currentScript.previousElementSibling));</script>
      <?php if ($company) : $f = acc_fmt(); ?>
        <script>NPA.setFmt(<?= json_encode(['dec' => $f['dec'], 'millions' => $f['millions'], 'suffix' => $f['suffix'], 'space' => $f['space']]) ?>);</script>
        <span class="npa-company"><b><?= e(strtoupper(mb_substr((string) $company['name'], 0, 1))) ?></b><span><?= e($company['name']) ?><small><?= e($company['currency_code']) ?> · FY from <?= e(date('j M', strtotime((string) $company['fy_start']))) ?><?= (int) $company['vault_enabled'] === 1 ? ' · <i class="fa-solid fa-lock-open"></i> unlocked' : '' ?></small></span></span>
      <?php endif; ?>
      <?php if ($actions !== '') : ?><div class="npa-actions" title="Shortcut: press N"><?= $actions ?></div><?php endif; ?>
    </div>
  </div>
  <?php if ($stats) : ?>
    <div class="npa-stats">
      <?php foreach ($stats as $stat) : ?>
        <div class="npa-stat <?= e($stat['tone'] ?? '') ?>"><small><i class="fa-solid <?= e($stat['icon'] ?? 'fa-circle') ?>"></i><?= e($stat['label']) ?></small><strong class="num"><?= e($stat['value']) ?></strong><?php if (!empty($stat['note'])) : ?><span><?= e($stat['note']) ?></span><?php endif; ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if (count($steps) > 1) : ?>
  <nav class="npa-rail" aria-label="<?= e($info['module']) ?> workflow">
    <?php $i = 0; foreach ($steps as $key => [$label, $path, $icon]) : $i++; ?>
      <a href="landingPage.php?landing_page=<?= e(rawurlencode($path)) ?>" data-load-page="<?= e($path) ?>" class="<?= $key === $step ? 'on' : '' ?><?= $needsCompany && !$company && $key !== 'company' ? ' off' : '' ?>"><b><?= $i ?></b><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
</section>
    <?php
}

function acc_end(): void
{
    echo '</div>';
}

/** Shown on steps 2-7 until a company exists, or the unlock box when the chosen company has a password. */
function acc_need_company(): void
{
    $locked = acc_locked_company();
    if ($locked) {
        acc_unlock_box($locked);
        return;
    }
    ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-building"></i><b>Create your company first</b>
  <span>Every ledger, customer and voucher belongs to a company. Start with step 1.</span>
  <a class="npa-btn" href="landingPage.php?landing_page=accounting%2Fcompany.php" data-load-page="accounting/company.php" style="margin-top:8px"><i class="fa-solid fa-plus"></i> Create company</a></div></div>
    <?php
}

/** Company password prompt (like TallyVault). Unlocks the company for the rest of this sign-in. */
function acc_unlock_box(array $company): void
{
    ?>
<div class="npa-card" style="margin-top:20px;max-width:560px">
  <div class="npa-empty" style="padding:36px 26px">
    <i class="fa-solid fa-lock"></i><b><?= e($company['name']) ?> is locked</b>
    <span>This company is protected with a company password. Enter it to open the books for this sign-in.</span>
    <form id="npaUnlockForm" data-no-ajax="true" autocomplete="off" style="display:flex;gap:8px;width:100%;max-width:380px;margin-top:10px"><?= csrf_field() ?>
      <input type="password" name="vault_password" placeholder="Company password" required autocomplete="off">
      <button class="npa-btn" type="submit"><i class="fa-solid fa-unlock"></i> Unlock</button>
    </form>
    <a href="#" data-load-page="accounting/company.php" style="margin-top:6px;font-size:12.5px">Work in another company</a>
  </div>
</div>
<script>
(function () {
  var form = document.getElementById('npaUnlockForm');
  NPA.bindForm(form, 'company.unlock', null, {
    extend: function (d) { d.set('company_id', <?= (int) $company['company_id'] ?>); },
    successTitle: 'Unlocked', errorTitle: 'Not unlocked',
    onSuccess: function () { var p = document.querySelector('.menu-dropdown-item-active'); NPA.reload(p ? p.dataset.loadPage : '__home'); }
  });
}());
</script>
    <?php
}

/** <option> list of accounts grouped by account group. */
function acc_account_options(array $accounts, array $groups, ?int $selected = null, bool $skipCustomers = false): string
{
    $by = [];
    foreach ($accounts as $acc) {
        if ((int) $acc['is_active'] !== 1 || ($skipCustomers && $acc['customer_id'])) {
            continue;
        }
        $by[acc_group_path($groups, (int) $acc['group_id'])][] = $acc;
    }
    ksort($by);
    $html = '';
    foreach ($by as $group => $list) {
        $html .= '<optgroup label="' . e($group) . '">';
        foreach ($list as $acc) {
            $html .= '<option value="' . (int) $acc['account_id'] . '"' . ((int) $acc['account_id'] === $selected ? ' selected' : '') . '>' . e($acc['code'] . ' · ' . $acc['name']) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}
