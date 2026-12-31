<?php

declare(strict_types=1);

// Data Management: Backups. History, status, run now, automatic daily backups and retention, verify, download.
// Restore is intentionally not a button here (Tally document: restore is privileged and needs separate approval).

require_once __DIR__ . '/../accounting/acc_lib.php';
require_once __DIR__ . '/backup_lib.php';

if (acc_page_start($pdo, 'backups')) {
    $company = acc_company($pdo);
    $canManage = acc_allowed($pdo, 'data.backups.manage');
    $canExport = acc_allowed($pdo, 'data.backups.export');
    $dir = np_backup_dir();
    $backups = $pdo->query('SELECT b.*, s.staffname FROM np_backup b LEFT JOIN staff s ON s.staffID = b.created_by ORDER BY b.created_at DESC, b.backup_id DESC')->fetchAll();
    $events = $pdo->query('SELECT e.*, s.staffname FROM np_backup_event e LEFT JOIN staff s ON s.staffID = e.staff_id ORDER BY e.event_id DESC LIMIT 25')->fetchAll();
    $auto = np_backup_setting($pdo, 'auto_enabled', '1') === '1';
    $keep = (int) np_backup_setting($pdo, 'keep_automatic', '14');
    $last = $backups[0] ?? null;
    $ageHours = $last ? (time() - strtotime((string) $last['created_at'])) / 3600 : null;
    $tone = $ageHours === null || $ageHours > 48 ? 'bad' : 'good';
    $total = array_sum(array_column($backups, 'size_bytes'));
    $root = dirname(__DIR__);

    acc_hero('backups', 'Data <em>backups</em>',
        'A copy of everything in NextPrime: companies, books, stock, users and settings. Keep a recent copy somewhere safe, away from this server.',
        $company,
        [
            ['icon' => 'fa-clock-rotate-left', 'label' => 'Last backup', 'value' => $last ? ($ageHours < 1 ? 'Just now' : ($ageHours < 48 ? (int) round($ageHours) . ' h ago' : (int) round($ageHours / 24) . ' days ago')) : 'Never', 'tone' => $tone, 'note' => $last ? date('d M Y H:i', strtotime((string) $last['created_at'])) : 'Run one now'],
            ['icon' => 'fa-robot', 'label' => 'Automatic daily', 'value' => $auto ? 'On' : 'Off', 'tone' => $auto ? 'good' : 'bad', 'note' => $auto ? 'Keeping the newest ' . $keep : 'Backups only when run by hand'],
            ['icon' => 'fa-database', 'label' => 'Backups kept', 'value' => (string) count($backups), 'note' => np_backup_size($total) . ' in all'],
            ['icon' => 'fa-shield-halved', 'label' => 'Stored', 'value' => $dir['outside_web'] ? 'Outside web folder' : 'Inside app (protected)', 'tone' => $dir['outside_web'] ? 'good' : 'bad'],
        ],
        $canManage ? '<button class="npa-btn gold" type="button" id="bkRun"><i class="fa-solid fa-play"></i> Back up now</button>' : ''
    );
    ?>
<div class="npa-grid two">
  <section class="npa-card">
    <div class="npa-card-h"><div><h2>Backups</h2><p>Newest first. Verify checks the file is complete and unchanged since it was made.</p></div></div>
    <?php if (!$backups) : ?>
      <div class="npa-empty"><i class="fa-solid fa-database"></i><b>No backups yet</b><span>Run the first backup now. After that, an automatic backup is made each day.</span></div>
    <?php else : ?>
    <div class="npa-table-wrap"><table class="npa-table">
      <thead><tr><th>Backup</th><th>Type</th><th class="r">Size</th><th class="r">Rows</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($backups as $b) : ?>
        <tr><td><b class="num"><?= e(date('d M Y, H:i', strtotime((string) $b['created_at']))) ?></b><div class="muted" style="font-size:11.5px;font-family:ui-monospace,Consolas,monospace"><?= e($b['file_name']) ?></div></td>
          <td><span class="npa-badge <?= $b['kind'] === 'Automatic' ? 'info' : 'mute' ?>"><?= e($b['kind']) ?></span><div class="muted" style="font-size:11.5px"><?= e((string) ($b['staffname'] ?? ($b['created_by'] ?: 'Scheduler'))) ?></div></td>
          <td class="r num"><?= e(np_backup_size($b['size_bytes'])) ?></td>
          <td class="r num"><?= number_format((int) $b['row_count']) ?><div class="muted" style="font-size:11.5px"><?= (int) $b['tables'] ?> tables</div></td>
          <td><div class="npa-row-actions">
            <button class="npa-btn ghost sm icon" type="button" title="Verify" data-verify="<?= (int) $b['backup_id'] ?>"><i class="fa-solid fa-stethoscope"></i></button>
            <?php if ($canExport) : ?><a class="npa-btn ghost sm icon" title="Download" href="data/backup_download.php?id=<?= (int) $b['backup_id'] ?>" data-no-ajax="true" download><i class="fa-solid fa-download"></i></a><?php endif; ?>
            <?php if ($canManage) : ?><button class="npa-btn danger sm icon" type="button" title="Delete" data-delete="<?= (int) $b['backup_id'] ?>" data-name="<?= e($b['file_name']) ?>"><i class="fa-solid fa-trash"></i></button><?php endif; ?>
          </div></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <div style="display:grid;gap:18px">
    <?php if ($canManage) : ?>
    <section class="npa-card">
      <div class="npa-card-h"><div><h2>Automatic backups</h2><p>Made once a day by the first person to sign in, or by the scheduler below.</p></div></div>
      <form class="npa-card-b npa-form" id="bkSettings" data-no-ajax="true"><?= csrf_field() ?>
        <div class="npa-field full"><label class="npa-check" style="text-transform:none;letter-spacing:0;font-size:13.5px"><input type="checkbox" name="auto_enabled" value="1"<?= $auto ? ' checked' : '' ?>> Make an automatic backup every day</label></div>
        <div class="npa-field full"><label>Keep the newest</label><select name="keep_automatic"><?php foreach ([7, 14, 30, 60, 90] as $n) : ?><option value="<?= $n ?>"<?= $keep === $n ? ' selected' : '' ?>><?= $n ?> automatic backups</option><?php endforeach; ?></select><small>Older automatic ones are deleted. Manual backups are kept until you delete them.</small></div>
        <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save</button></div>
      </form>
    </section>
    <?php endif; ?>

    <section class="npa-card">
      <div class="npa-card-h"><div><h2>Where backups are kept</h2></div></div>
      <div class="npa-card-b" style="display:grid;gap:10px">
        <div class="npa-note <?= $dir['outside_web'] ? 'good' : 'warn' ?>"><i class="fa-solid fa-folder-closed"></i><span><b><?= e($dir['path']) ?></b><br><?= $dir['outside_web'] ? 'Outside the web folder: the files cannot be opened from a browser.' : 'Inside the app folder, blocked by .htaccess. Set NP_BACKUP_DIR in includes/config.php to a folder outside the web root.' ?></span></div>
        <div class="npa-note warn"><i class="fa-solid fa-triangle-exclamation"></i><span>A backup on the same server is lost if the server is. Download one each week and keep it on another device or cloud drive.</span></div>
        <details><summary style="cursor:pointer;font-weight:700;font-size:13px">Schedule backups without anyone signing in</summary>
          <div style="font-size:12.5px;line-height:1.6;margin-top:8px">Windows Task Scheduler, daily:<br><code style="font-size:11.5px"><?= e(PHP_BINARY) ?> <?= e($root . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'backup_cli.php') ?></code><br>Linux hosting (cron), 01:30 daily:<br><code style="font-size:11.5px">30 1 * * * php <?= e(str_replace('\\', '/', $root)) ?>/data/backup_cli.php</code></div></details>
        <details><summary style="cursor:pointer;font-weight:700;font-size:13px">How a backup is restored</summary>
          <div style="font-size:12.5px;line-height:1.6;margin-top:8px">Restoring replaces <b>all</b> current data, so it is not a button here. An administrator with server access, after written approval:<br>
            1. Takes a fresh backup of the current state first.<br>2. Unzips the chosen file (.sql.gz to .sql).<br>3. Imports it into an empty test database and checks it.<br>4. Imports it into the live database: <code>mysql -u USER -p DATABASE &lt; file.sql</code><br>5. Records the restore and the approval in the change log.</div></details>
      </div>
    </section>

    <section class="npa-card">
      <div class="npa-card-h"><div><h2>Activity</h2><p>Who made, downloaded, verified or deleted backups.</p></div></div>
      <?php if (!$events) : ?><div class="npa-empty" style="padding:24px"><span>No activity yet.</span></div><?php else : ?>
      <div class="npa-table-wrap" style="max-height:320px;overflow:auto"><table class="npa-table"><tbody>
        <?php foreach ($events as $ev) : ?>
          <tr><td class="num" style="white-space:nowrap"><?= e(date('d M H:i', strtotime((string) $ev['created_at']))) ?></td>
            <td><b><?= e(ucfirst((string) $ev['action'])) ?></b> <span class="muted"><?= e((string) ($ev['detail'] ?? '')) ?></span><div class="muted" style="font-size:11.5px"><?= e((string) ($ev['staffname'] ?? ($ev['staff_id'] ?: 'Scheduler'))) ?><?= $ev['file_name'] !== '-' ? ' · ' . e($ev['file_name']) : '' ?></div></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </section>
  </div>
</div>

<script>
(function () {
  var page = 'data/backups.php';
  var run = document.getElementById('bkRun');
  if (run) run.addEventListener('click', function () {
    run.disabled = true; var html = run.innerHTML; run.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Backing up...';
    NPA.post('backup.run', {}).then(function (res) {
      run.disabled = false; run.innerHTML = html;
      if (res.status !== 'success') return NPA.alert('error', 'Backup failed', res.message);
      NPA.chime(); NPA.alert('success', 'Backup complete', res.message); NPA.reload(page);
    });
  });
  document.querySelectorAll('[data-verify]').forEach(function (b) {
    b.addEventListener('click', function () {
      NPA.post('backup.verify', {backup_id: b.dataset.verify}).then(function (res) { NPA.alert(res.status === 'success' ? 'success' : 'error', res.status === 'success' ? 'Backup is good' : 'Problem found', res.message); });
    });
  });
  document.querySelectorAll('[data-delete]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.act('backup.delete', {backup_id: b.dataset.delete}, {reason: true, danger: true, title: 'Delete this backup?', text: b.dataset.name + ' will be removed from the server for good.', button: 'Delete', page: page, sound: false, doneTitle: 'Deleted'}); });
  });
  var settings = document.getElementById('bkSettings');
  if (settings) NPA.bindForm(settings, 'backup.settings', page, {successTitle: 'Saved'});
}());
</script>
    <?php
    acc_end();
}
