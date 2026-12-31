<?php

declare(strict_types=1);

/*
 * NextPrime Data Management: tasks backup.* (2026-10-17). Included by accounting/actions.php inside its try block.
 * Backups cover the whole database, so they are not tied to the company being worked in.
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/backup_lib.php';

function backup_row(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_backup WHERE backup_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Backup not found.');
    }
    return $row;
}

switch ($task) {

    case 'backup.run': {
        acc_need($pdo, 'data.backups.manage');
        $b = np_backup_run($pdo, 'Manual');
        acc_out(['message' => 'Backup ' . $b['file_name'] . ' created (' . np_backup_size($b['size_bytes']) . ', ' . number_format((int) $b['row_count']) . ' rows in ' . $b['tables'] . ' tables).']);
    }

    case 'backup.auto': {
        // Called quietly after sign-in; runs the daily automatic backup only when it is due.
        if (!np_backup_due($pdo)) {
            acc_out(['ran' => false]);
        }
        session_write_close(); // do not hold the session while the dump runs
        $b = np_backup_run($pdo, 'Automatic');
        acc_out(['ran' => true, 'file' => $b['file_name']]);
    }

    case 'backup.settings': {
        acc_need($pdo, 'data.backups.manage');
        $on = ($_POST['auto_enabled'] ?? '0') === '1' ? '1' : '0';
        $keep = (int) ($_POST['keep_automatic'] ?? 14);
        if ($keep < 3 || $keep > 90) acc_fail('Keep between 3 and 90 automatic backups.');
        np_backup_save_setting($pdo, 'auto_enabled', $on);
        np_backup_save_setting($pdo, 'keep_automatic', (string) $keep);
        np_backup_event($pdo, null, '-', 'settings', 'Automatic daily backups ' . ($on === '1' ? 'on' : 'off') . ', keep ' . $keep);
        $pruned = $on === '1' ? np_backup_prune($pdo) : 0;
        acc_out(['message' => 'Automatic daily backups are ' . ($on === '1' ? 'on, keeping the newest ' . $keep . '.' : 'off. Remember to run backups by hand.') . ($pruned ? ' ' . $pruned . ' older automatic backup' . ($pruned === 1 ? ' was' : 's were') . ' removed.' : '')]);
    }

    case 'backup.verify': {
        if (!acc_allowed($pdo, 'data.backups.view')) acc_fail('You do not have permission for this action.', 403);
        $b = backup_row($pdo, (int) ($_POST['backup_id'] ?? 0));
        [$good, $message] = np_backup_verify($b);
        np_backup_event($pdo, (int) $b['backup_id'], (string) $b['file_name'], 'verify', ($good ? 'OK: ' : 'FAILED: ') . $message);
        acc_out(['status' => $good ? 'success' : 'error', 'message' => $message]);
    }

    case 'backup.delete': {
        acc_need($pdo, 'data.backups.manage');
        $b = backup_row($pdo, (int) ($_POST['backup_id'] ?? 0));
        $reason = in_str('reason', 200);
        if (mb_strlen($reason) < 3) acc_fail('Give a short reason for deleting the backup.');
        $total = (int) $pdo->query('SELECT COUNT(*) FROM np_backup')->fetchColumn();
        if ($total <= 1) acc_fail('This is the only backup. Make a new one before deleting it.');
        np_backup_delete($pdo, $b, 'deleted: ' . $reason);
        acc_out(['message' => $b['file_name'] . ' deleted.']);
    }
}
