<?php

declare(strict_types=1);

/*
 * NextPrime Data Management: database backups (2026-10-17, database/accounting_v4.sql).
 * A backup is a gzip SQL dump of the whole NextPrime database, written by PHP (no mysqldump needed, so it works on
 * shared hosting). Files go to a folder outside the web root (NP_BACKUP_DIR in includes/config.php, else
 * ../../nextprime_backups next to htdocs/public_html); only if that cannot be created do they fall back to
 * storage/backups inside the app, protected by .htaccess. Each file's SHA-256 is kept so it can be verified later.
 * Automatic: one backup a day, started by the first signed-in page load after 24 hours (or by data/backup_cli.php
 * from Task Scheduler / cron); the last N automatic backups are kept. Restore is deliberately not an in-app action
 * (Tally document: restore is privileged and needs separate approval) — see the Backups page for the steps.
 */

require_once __DIR__ . '/../includes/functions.php';

function np_backup_setting(PDO $pdo, string $key, string $default): string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->execute(['backups.' . $key]);
    $value = $stmt->fetchColumn();
    return $value === false || $value === null || $value === '' ? $default : (string) $value;
}

function np_backup_save_setting(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare("INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, 'backups') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute(['backups.' . $key, $value]);
}

/** Backup folder and whether it is outside the web root. */
function np_backup_dir(): array
{
    $root = dirname(__DIR__);
    $candidates = [];
    if (defined('NP_BACKUP_DIR') && NP_BACKUP_DIR !== '') {
        $candidates[] = [rtrim((string) NP_BACKUP_DIR, '/\\'), true];
    }
    $candidates[] = [dirname($root, 2) . DIRECTORY_SEPARATOR . 'nextprime_erp_backups', true];
    foreach ($candidates as [$dir, $outside]) {
        if ((is_dir($dir) || @mkdir($dir, 0750, true)) && is_writable($dir)) {
            return ['path' => $dir, 'outside_web' => $outside];
        }
    }
    $dir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        @file_put_contents($dir . '/index.html', '');
    }
    return ['path' => $dir, 'outside_web' => false];
}

function np_backup_path(string $fileName): string
{
    if (!preg_match('/^nextprime_[0-9]{8}_[0-9]{6}_(manual|auto)\.sql\.gz$/', $fileName)) {
        throw new RuntimeException('Not a NextPrime backup file.');
    }
    return np_backup_dir()['path'] . DIRECTORY_SEPARATOR . $fileName;
}

function np_backup_event(PDO $pdo, ?int $backupId, string $fileName, string $action, ?string $detail = null): void
{
    // Times come from PHP (the clock the pages show), not the database server, which may run on another time zone.
    $pdo->prepare('INSERT INTO np_backup_event (backup_id, file_name, action, detail, staff_id, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$backupId, $fileName, $action, $detail === null ? null : mb_substr($detail, 0, 255), current_staff_id(), PHP_SAPI === 'cli' ? 'cli' : mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), date('Y-m-d H:i:s')]);
}

/** SQL literal for a value from PDO (NULL, numbers as text, binary-safe strings). */
function np_backup_literal(PDO $pdo, mixed $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }
    $s = (string) $value;
    if ($s !== '' && !mb_check_encoding($s, 'UTF-8')) {
        return '0x' . bin2hex($s);
    }
    return $pdo->quote($s);
}

/**
 * Writes a backup and records it. Only one backup runs at a time (MariaDB named lock). Returns the np_backup row.
 */
function np_backup_run(PDO $pdo, string $kind): array
{
    $kind = $kind === 'Automatic' ? 'Automatic' : 'Manual';
    if ((int) $pdo->query("SELECT GET_LOCK('nextprime_backup', 0)")->fetchColumn() !== 1) {
        throw new RuntimeException('A backup is already running. Try again in a minute.');
    }
    @set_time_limit(600);
    $dir = np_backup_dir();
    $startedAt = date('Y-m-d H:i:s');
    $fileName = 'nextprime_' . date('Ymd_His') . '_' . ($kind === 'Automatic' ? 'auto' : 'manual') . '.sql.gz';
    $path = $dir['path'] . DIRECTORY_SEPARATOR . $fileName;
    $tmp = $path . '.part';
    try {
        $gz = gzopen($tmp, 'wb6');
        if (!$gz) {
            throw new RuntimeException('The backup folder is not writable.');
        }
        $db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        gzwrite($gz, "-- NextPrime ERP database backup\n-- Database: $db\n-- Created: " . date('Y-m-d H:i:s') . " ($kind" . (current_staff_id() ? ', by ' . current_staff_id() : '') . ")\n"
            . "-- Restore (administrators only): gunzip, then  mysql -u USER -p DATABASE < file.sql\n\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+00:00';\n\n");
        $pdo->exec("SET time_zone = '+00:00'");
        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        $rowCount = 0;
        foreach ($tables as [$table]) {
            $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(PDO::FETCH_NUM)[1];
            gzwrite($gz, "-- Table $table\nDROP TABLE IF EXISTS `$table`;\n$create;\n");
            $offset = 0;
            do {
                $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '` LIMIT 1000 OFFSET ' . $offset)->fetchAll(PDO::FETCH_NUM);
                if ($rows) {
                    $values = [];
                    foreach ($rows as $row) {
                        $values[] = '(' . implode(',', array_map(static fn ($v) => np_backup_literal($pdo, $v), $row)) . ')';
                    }
                    gzwrite($gz, "INSERT INTO `$table` VALUES\n" . implode(",\n", $values) . ";\n");
                    $rowCount += count($rows);
                }
                $offset += 1000;
            } while (count($rows) === 1000);
            gzwrite($gz, "\n");
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS = 1;\n-- Dump completed " . date('Y-m-d H:i:s') . "\n");
        gzclose($gz);
        $pdo->exec("SET time_zone = SYSTEM");
        if (!rename($tmp, $path)) {
            throw new RuntimeException('The backup file could not be saved.');
        }
        $hash = hash_file('sha256', $path);
        $size = (int) filesize($path);
        $pdo->prepare('INSERT INTO np_backup (file_name, size_bytes, tables, row_count, sha256, kind, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$fileName, $size, count($tables), $rowCount, $hash, $kind, current_staff_id(), $startedAt]);
        $id = (int) $pdo->lastInsertId();
        np_backup_event($pdo, $id, $fileName, 'create', $kind . ': ' . count($tables) . ' tables, ' . $rowCount . ' rows');
        if ($kind === 'Automatic') {
            np_backup_prune($pdo);
        }
        $stmt = $pdo->prepare('SELECT * FROM np_backup WHERE backup_id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    } catch (Throwable $e) {
        if (isset($gz) && is_resource($gz)) {
            @gzclose($gz);
        }
        @unlink($tmp);
        throw $e;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('nextprime_backup')")->fetchAll();
    }
}

/** Keeps the newest N automatic backups (manual ones stay until someone deletes them). */
function np_backup_prune(PDO $pdo): int
{
    $keep = max(1, (int) np_backup_setting($pdo, 'keep_automatic', '14'));
    $old = $pdo->query("SELECT * FROM np_backup WHERE kind = 'Automatic' ORDER BY created_at DESC, backup_id DESC LIMIT 100000 OFFSET $keep")->fetchAll();
    foreach ($old as $b) {
        np_backup_delete($pdo, $b, 'pruned (keeping the newest ' . $keep . ' automatic backups)');
    }
    return count($old);
}

function np_backup_delete(PDO $pdo, array $backup, string $why): void
{
    try {
        $path = np_backup_path((string) $backup['file_name']);
        if (is_file($path)) {
            @unlink($path);
        }
    } catch (RuntimeException) {
    }
    $pdo->prepare('DELETE FROM np_backup WHERE backup_id = ?')->execute([$backup['backup_id']]);
    np_backup_event($pdo, (int) $backup['backup_id'], (string) $backup['file_name'], 'delete', $why);
}

/** Checks the file is there, unchanged (SHA-256) and complete (gzip readable to the end marker). */
function np_backup_verify(array $backup): array
{
    try {
        $path = np_backup_path((string) $backup['file_name']);
    } catch (RuntimeException $e) {
        return [false, $e->getMessage()];
    }
    if (!is_file($path)) {
        return [false, 'The file is missing from the backup folder.'];
    }
    if ($backup['sha256'] && !hash_equals((string) $backup['sha256'], hash_file('sha256', $path))) {
        return [false, 'The file has changed since it was made (checksum differs). Do not rely on it.'];
    }
    $gz = gzopen($path, 'rb');
    if (!$gz) {
        return [false, 'The file cannot be opened.'];
    }
    $tail = '';
    while (!gzeof($gz)) {
        $chunk = gzread($gz, 1 << 20);
        if ($chunk === false) {
            gzclose($gz);
            return [false, 'The file is damaged (it cannot be decompressed).'];
        }
        $tail = substr($tail . $chunk, -200);
    }
    gzclose($gz);
    if (!str_contains($tail, '-- Dump completed')) {
        return [false, 'The file is incomplete (the end marker is missing).'];
    }
    return [true, 'The file is complete and unchanged since ' . date('d M Y H:i', strtotime((string) $backup['created_at'])) . '.'];
}

/** Last automatic backup is older than a day (or there is none) and automatic backups are on. */
function np_backup_due(PDO $pdo): bool
{
    if (np_backup_setting($pdo, 'auto_enabled', '1') !== '1') {
        return false;
    }
    $last = $pdo->query("SELECT MAX(created_at) FROM np_backup WHERE kind = 'Automatic'")->fetchColumn();
    return !$last || strtotime((string) $last) < time() - 86400 + 600; // ten minutes' slack so a daily run at the same hour is not skipped
}

function np_backup_size(int|string $bytes): string
{
    $b = (float) $bytes;
    foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
        if ($b < 1024 || $unit === 'GB') {
            return ($unit === 'B' ? (string) (int) $b : number_format($b, 1)) . ' ' . $unit;
        }
        $b /= 1024;
    }
    return (string) $bytes;
}
