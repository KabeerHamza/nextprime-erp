<?php

declare(strict_types=1);

/*
 * Downloads one backup file (permission data.backups.export). The file holds every record in NextPrime, so each
 * download is recorded in np_backup_event. Files are streamed from the backup folder, never linked directly.
 */

require_once __DIR__ . '/backup_lib.php';

require_auth();

if (!hasPermission($pdo, (string) current_staff_id(), 'data.backups.export')) {
    http_response_code(403);
    exit('You do not have permission to download backups.');
}

$stmt = $pdo->prepare('SELECT * FROM np_backup WHERE backup_id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$backup = $stmt->fetch();

try {
    $path = $backup ? np_backup_path((string) $backup['file_name']) : '';
} catch (RuntimeException) {
    $path = '';
}

if (!$backup || $path === '' || !is_file($path)) {
    http_response_code(404);
    exit('Backup file not found.');
}

np_backup_event($pdo, (int) $backup['backup_id'], (string) $backup['file_name'], 'download', 'Downloaded');

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/gzip');
header('Content-Disposition: attachment; filename="' . $backup['file_name'] . '"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
