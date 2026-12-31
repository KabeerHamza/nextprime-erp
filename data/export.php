<?php

declare(strict_types=1);

/*
 * Downloads an export (data.export.run plus the list's own view right): ?kind=customers|...|all, from, to.
 * "all" is a ZIP with every list the user may export. Each download is written to the edit log.
 */

require_once __DIR__ . '/xfer_lib.php';

require_auth();

$company = acc_company($pdo);
if (!$company || !acc_allowed($pdo, 'data.export.run')) {
    http_response_code(403);
    exit('You do not have permission to export data, or no company is open.');
}
$kind = (string) ($_GET['kind'] ?? '');
$from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? acc_fy_start_for($company, date('Y-m-d'));
$to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
if ($from > $to) [$from, $to] = [$to, $from];
$slug = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $company['name']));
$kinds = $kind === 'all' ? array_keys(array_filter(XFER_EXPORTS, static fn ($x) => acc_allowed($pdo, $x[1]))) : [$kind];
if (!$kinds || ($kind !== 'all' && (!isset(XFER_EXPORTS[$kind]) || !acc_allowed($pdo, XFER_EXPORTS[$kind][1])))) {
    http_response_code(404);
    exit('Unknown export, or you may not see that list.');
}
acc_log($pdo, $company, 'export', null, 'export', 'Exported ' . implode(', ', $kinds) . ' (' . $from . ' to ' . $to . ')', null, null, true);

if ($kind !== 'all') {
    [$head, $rows] = xfer_export($pdo, $company, $kind, $from, $to);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $slug . '-' . $kind . (XFER_EXPORTS[$kind][2] ? '-' . $from . '-' . $to : '') . '.csv"');
    echo xfer_csv($head, $rows);
    exit;
}
$tmp = tempnam(sys_get_temp_dir(), 'npx');
$zip = new ZipArchive();
$zip->open($tmp, ZipArchive::OVERWRITE);
foreach ($kinds as $k) {
    [$head, $rows] = xfer_export($pdo, $company, $k, $from, $to);
    $zip->addFromString($k . '.csv', xfer_csv($head, $rows));
}
$zip->addFromString('README.txt', $company['name'] . " export from NextPrime\r\nCreated " . date('d M Y H:i') . "\r\nDocuments from " . $from . ' to ' . $to . "\r\nOpen the .csv files in Excel.\r\n");
$zip->close();
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $slug . '-export-' . date('Ymd') . '.zip"');
header('Content-Length: ' . filesize($tmp));
readfile($tmp);
unlink($tmp);
