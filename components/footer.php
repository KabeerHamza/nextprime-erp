        </div>
    </div>
</div>
<script defer src="<?= e(app_url('build/bundle.js')) ?>"></script>
<script src="<?= e(app_url('assets/js/app.js')) ?>?v=<?= e((string) filemtime(__DIR__ . '/../assets/js/app.js')) ?>"></script>
<script>
// Hide the start-up splash once the page (and the deferred Alpine bundle) is ready; a 4 s fallback never leaves it up.
(function () {
    var boot = document.getElementById('npBoot');
    if (!boot) return;
    function hide() { boot.classList.add('np-done'); setTimeout(function () { boot.remove(); }, 320); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { requestAnimationFrame(hide); }); else requestAnimationFrame(hide);
    setTimeout(hide, 4000);
}());
// Daily automatic backup (data/backup_lib.php): asks once per browser session, a few seconds after the portal opens.
// The server only runs it when the last automatic backup is more than a day old.
(function () {
    try { if (sessionStorage.getItem('npBackupAsked')) return; sessionStorage.setItem('npBackupAsked', '1'); } catch (e) { return; }
    setTimeout(function () {
        var m = document.querySelector('meta[name="csrf-token"]'), body = new FormData();
        if (!m) return;
        body.set('task', 'backup.auto'); body.set('ajax', '1'); body.set('csrf_token', m.getAttribute('content'));
        fetch('<?= e(app_url('accounting/actions.php')) ?>', {method: 'POST', body: body, headers: {'X-Requested-With': 'XMLHttpRequest'}}).catch(function () {});
    }, 8000);
}());
// Email outbox (control/mail_lib.php): asks the server to send what is waiting, every 3 minutes while the portal is open.
(function () {
    function tick() {
        var m = document.querySelector('meta[name="csrf-token"]'), body = new FormData();
        if (!m || document.hidden) return;
        body.set('task', 'mail.tick'); body.set('ajax', '1'); body.set('csrf_token', m.getAttribute('content'));
        fetch('<?= e(app_url('accounting/actions.php')) ?>', {method: 'POST', body: body, headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (r) { return r.json(); }).then(function (res) { if (res && res.csrf) m.setAttribute('content', res.csrf); }).catch(function () {});
    }
    setTimeout(tick, 20000);
    setInterval(tick, 180000);
}());
</script>
</body>
</html>
