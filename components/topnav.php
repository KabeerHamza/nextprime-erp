<?php

declare(strict_types=1);

$user = auth_user($pdo);
$displayName = (string) ($user['staffname'] ?? $user['fullname'] ?? $_SESSION['username'] ?? 'User');
?>
<header
    x-data="{menuToggle: false}"
    class="sticky top-0 z-99999 flex w-full border-gray-200 bg-white lg:border-b dark:border-gray-800 dark:bg-gray-900"
>
    <div class="flex grow flex-col items-center justify-between lg:flex-row lg:px-6">
        <div class="flex w-full items-center justify-between gap-2 border-b border-gray-200 px-3 py-3 sm:gap-4 lg:justify-normal lg:border-b-0 lg:px-0 lg:py-4 dark:border-gray-800">
            <button
                :class="sidebarToggle ? 'lg:bg-transparent dark:lg:bg-transparent bg-gray-100 dark:bg-gray-800' : ''"
                class="z-99999 flex h-10 w-10 items-center justify-center rounded-lg border-gray-200 text-gray-500 lg:h-11 lg:w-11 lg:border dark:border-gray-800 dark:text-gray-400"
                @click.stop="sidebarToggle = !sidebarToggle"
                aria-label="Toggle sidebar"
            >
                <iconify-icon icon="solar:hamburger-menu-linear" class="text-2xl"></iconify-icon>
            </button>

            <a href="<?= e(app_url('landingPage.php')) ?>" class="lg:hidden">
                <?php require_once __DIR__ . '/brand.php'; echo np_brand('full'); ?>
            </a>

            <button
                class="z-99999 flex h-10 w-10 items-center justify-center rounded-lg text-gray-700 hover:bg-gray-100 lg:hidden dark:text-gray-400 dark:hover:bg-gray-800"
                @click="menuToggle = !menuToggle"
                aria-label="Toggle top menu"
            >
                <iconify-icon icon="solar:menu-dots-bold" class="text-2xl"></iconify-icon>
            </button>

            <div class="hidden lg:block">
                <form>
                    <div class="relative">
                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400">
                            <iconify-icon icon="solar:magnifer-linear" class="text-xl"></iconify-icon>
                        </span>
                        <input
                            type="text"
                            id="search-input"
                            placeholder="Search or type command..."
                            class="dark:bg-dark-900 shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:focus:border-brand-800 h-11 w-full rounded-lg border border-gray-200 bg-transparent py-2.5 pl-12 pr-14 text-sm text-gray-800 placeholder:text-gray-400 focus:ring-3 focus:outline-hidden xl:w-[430px] dark:border-gray-800 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30"
                        >
                    </div>
                </form>
            </div>
        </div>

        <div
            :class="menuToggle ? 'flex' : 'hidden'"
            class="shadow-theme-md w-full items-center justify-between gap-4 px-5 py-4 lg:flex lg:justify-end lg:px-0 lg:shadow-none"
        >
            <div class="relative" id="npBellWrap">
            <button
                type="button" id="npBell"
                class="hover:text-dark-900 relative flex h-11 w-11 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white/90"
                aria-label="Notifications" aria-haspopup="true" aria-expanded="false"
            >
                <span id="npBellCount" hidden style="position:absolute;top:-4px;right:-4px;min-width:19px;height:19px;padding:0 5px;border-radius:999px;background:#f97316;color:#fff;font:700 11px/19px Inter,sans-serif;text-align:center;box-shadow:0 0 0 2px #fff"></span>
                <iconify-icon icon="solar:bell-linear" class="text-xl"></iconify-icon>
            </button>
            <div id="npBellPanel" hidden style="position:absolute;right:0;top:52px;width:380px;max-width:92vw;z-index:999999;border-radius:16px;background:#fff;border:1px solid #e5e7eb;box-shadow:0 24px 60px rgba(13,15,36,.18);overflow:hidden" class="dark:bg-gray-900">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 14px;border-bottom:1px solid #f1f5f9">
                    <b style="font:800 14px 'Plus Jakarta Sans',sans-serif">Notifications</b>
                    <span><button type="button" id="npBellAll" style="border:0;background:none;color:#4338ca;font:600 12px Inter,sans-serif;cursor:pointer">Mark all read</button></span>
                </div>
                <div id="npBellList" style="max-height:420px;overflow:auto"></div>
                <a href="#" id="npBellMore" style="display:block;padding:10px 14px;border-top:1px solid #f1f5f9;text-align:center;font:600 12.5px Inter,sans-serif;color:#4338ca">See all notifications</a>
            </div>
            </div>
            <script>
            // Notification bell (v14): polls every minute; each notification opens its page and is marked read.
            (function () {
                var btn = document.getElementById('npBell'), panel = document.getElementById('npBellPanel'), list = document.getElementById('npBellList'), badge = document.getElementById('npBellCount');
                var url = <?= json_encode(app_url('accounting/actions.php')) ?>, items = [];
                var tone = {bad: ['#fef2f2', '#b91c1c', 'solar:danger-triangle-linear'], warn: ['#fff7ed', '#c2410c', 'solar:bell-linear'], good: ['#ecfdf5', '#047857', 'solar:check-circle-linear'], info: ['#eef0ff', '#4338ca', 'solar:info-circle-linear']};
                function esc(t) { return String(t == null ? '' : t).replace(/[&<>"]/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]; }); }
                function ago(ts) { var d = (Date.now() - new Date(String(ts).replace(' ', 'T')).getTime()) / 60000; if (isNaN(d)) return ''; if (d < 1) return 'just now'; if (d < 60) return Math.round(d) + ' min ago'; if (d < 1440) return Math.round(d / 60) + ' h ago'; return Math.round(d / 1440) + ' d ago'; }
                function call(task, data) {
                    var m = document.querySelector('meta[name="csrf-token"]'), body = new FormData();
                    body.set('task', task); body.set('ajax', '1'); body.set('csrf_token', m ? m.getAttribute('content') : '');
                    Object.keys(data || {}).forEach(function (k) { body.set(k, data[k]); });
                    return fetch(url, {method: 'POST', body: body, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (r) { return r.json(); }).then(function (res) {
                        if (res && res.csrf && m) m.setAttribute('content', res.csrf);
                        return res;
                    });
                }
                function count(n) { badge.hidden = !n; badge.textContent = n > 99 ? '99+' : n; }
                function draw() {
                    if (!items.length) { list.innerHTML = '<div style="padding:28px 16px;text-align:center;color:#94a3b8;font-size:13px">Nothing new. Approvals, decisions and daily reminders appear here.</div>'; return; }
                    list.innerHTML = items.map(function (n, i) {
                        var t = tone[n.tone] || tone.info, unread = !n.read_at;
                        return '<a href="#" data-i="' + i + '" style="display:flex;gap:10px;padding:11px 14px;border-bottom:1px solid #f8fafc;text-decoration:none;color:inherit;background:' + (unread ? '#fafbff' : 'transparent') + '">' +
                            '<span style="width:32px;height:32px;flex:0 0 32px;display:grid;place-items:center;border-radius:10px;background:' + t[0] + ';color:' + t[1] + '"><iconify-icon icon="' + t[2] + '"></iconify-icon></span>' +
                            '<span style="flex:1;min-width:0"><b style="display:block;font-size:13px;font-weight:' + (unread ? 700 : 500) + '">' + esc(n.title) + '</b>' + (n.body ? '<span style="display:block;color:#64748b;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(n.body) + '</span>' : '') +
                            '<span style="color:#94a3b8;font-size:11px">' + esc(ago(n.created_at)) + (n.company ? ' · ' + esc(n.company) : '') + (n.resolved_at ? ' · done' : '') + '</span></span>' + (unread ? '<span style="width:8px;height:8px;margin-top:6px;border-radius:50%;background:#f97316;flex:0 0 8px"></span>' : '') + '</a>';
                    }).join('');
                }
                function feed(force) { return call('ctl.notif.feed', force ? {force: '1'} : {}).then(function (res) { if (!res || res.status !== 'success') return; items = res.items || []; count(res.unread || 0); draw(); }).catch(function () {}); }
                function go(page) { panel.hidden = true; btn.setAttribute('aria-expanded', 'false'); if (!page) return; if (window.loadPage) window.loadPage(page); else location.href = <?= json_encode(app_url('landingPage.php')) ?> + '?landing_page=' + encodeURIComponent(page); }
                btn.addEventListener('click', function (e) { e.stopPropagation(); panel.hidden = !panel.hidden; btn.setAttribute('aria-expanded', String(!panel.hidden)); if (!panel.hidden) feed(true); });
                document.addEventListener('click', function (e) { if (!panel.hidden && !e.target.closest('#npBellWrap')) { panel.hidden = true; btn.setAttribute('aria-expanded', 'false'); } });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { panel.hidden = true; btn.focus(); } });
                list.addEventListener('click', function (e) { var a = e.target.closest('[data-i]'); if (!a) return; e.preventDefault(); var n = items[+a.dataset.i]; call('ctl.notif.read', {id: n.notif_id}).then(function (res) { if (res && res.status === 'success') count(res.unread); }); go(n.link); });
                document.getElementById('npBellAll').addEventListener('click', function () { call('ctl.notif.read', {all: '1'}).then(function () { items.forEach(function (n) { n.read_at = n.read_at || 'now'; }); count(0); draw(); }); });
                document.getElementById('npBellMore').addEventListener('click', function (e) { e.preventDefault(); go('control/notifications.php'); });
                setTimeout(function () { feed(false); }, 1500);
                setInterval(function () { if (!document.hidden) feed(false); }, 60000);
                window.npBellRefresh = function () { feed(true); };
            }());
            </script>

            <div class="flex items-center gap-3">
                <span class="mr-1 h-11 w-11 overflow-hidden rounded-full">
                    <img src="<?= e(app_url('build/src/images/user/owner.jpg')) ?>" alt="<?= e($displayName) ?>">
                </span>
                <span class="block text-theme-sm font-medium text-gray-700 dark:text-gray-400"><?= e($displayName) ?></span>
                <a href="<?= e(app_url('auth/logout.php')) ?>" class="inline-flex items-center gap-2 rounded-lg bg-error-500 px-3 py-2 text-sm font-medium text-white hover:bg-error-600">
                    <iconify-icon icon="solar:logout-2-linear"></iconify-icon>
                    Logout
                </a>
            </div>
        </div>
    </div>
</header>

