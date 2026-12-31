<?php

declare(strict_types=1);

/*
 * Scheduled backup from the command line (does not need anyone to sign in).
 *   Windows Task Scheduler:  C:\xampp\php\php.exe C:\xampp\htdocs\nextPrime\data\backup_cli.php
 *   cron (daily at 01:30):   30 1 * * * /usr/bin/php /home/USER/public_html/nextPrime/data/backup_cli.php
 * Add --force to back up even when the daily backup has already run.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/backup_lib.php';

if (!in_array('--force', $argv, true) && !np_backup_due($pdo)) {
    echo "Not due: the last automatic backup is less than a day old (or automatic backups are off).\n";
    exit(0);
}

try {
    $b = np_backup_run($pdo, 'Automatic');
    echo 'Backup created: ' . $b['file_name'] . ' (' . np_backup_size($b['size_bytes']) . ")\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Backup failed: ' . $e->getMessage() . "\n");
    exit(1);
}
