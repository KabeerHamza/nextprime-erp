<?php

declare(strict_types=1);

/*
 * Sends waiting emails and the daily automatic payment reminders from the command line, for Windows Task Scheduler
 * or cron (e.g. every 5 minutes):  C:\xampp\php\php.exe C:\xampp\htdocs\nextPrime\data\mail_cli.php
 * The portal also does this in the background while anyone is signed in.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../control/mail_lib.php';
$r = ml_tick($pdo, 50);
echo date('Y-m-d H:i:s') . ' sent ' . $r['sent'] . ', failed ' . $r['failed'] . ', reminders queued ' . $r['reminders'] . PHP_EOL;
