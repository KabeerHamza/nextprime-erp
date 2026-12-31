<?php

declare(strict_types=1);

require_once __DIR__ . '/../permissions/permission_functions.php';

// Review permission and role administration events.
guarded_page_start($pdo, 'permission.audit.log');

$auditData = audit_get_data($pdo);
$auditExists = $auditData['exists'];
$stats = $auditData['stats'];
$logs = $auditData['logs'];

function audit_excel_column_name(int $index): string
{
    $name = '';

    while ($index >= 0) {
        $name = chr(($index % 26) + 65) . $name;
        $index = intdiv($index, 26) - 1;
    }

    return $name;
}

function audit_xml(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
}

function audit_excel_cell(int $column, int $row, string $value, int $style): string
{
    $reference = audit_excel_column_name($column) . $row;

    return '<c r="' . $reference . '" s="' . $style . '" t="inlineStr"><is><t>' . audit_xml($value) . '</t></is></c>';
}

function audit_download_xlsx(array $logs, array $columns): never
{
    $headers = audit_export_headers();
    $lastColumn = audit_excel_column_name(max(0, count($columns) - 1));
    $generated = date('M j, Y g:i A');
    $rows = [];

    $rows[] = '<row r="1" ht="28" customHeight="1">' . audit_excel_cell(0, 1, 'Permission Audit Log Report', 1) . '</row>';
    $rows[] = '<row r="2">' . audit_excel_cell(0, 2, 'Generated: ' . $generated, 2) . '</row>';

    $headerCells = [];
    foreach ($columns as $excelColumn => $sourceColumn) {
        $headerCells[] = audit_excel_cell($excelColumn, 4, $headers[$sourceColumn], 3);
    }
    $rows[] = '<row r="4">' . implode('', $headerCells) . '</row>';

    $rowNumber = 5;
    foreach ($logs as $log) {
        $values = audit_row_export_values($log);
        $cells = [];

        foreach ($columns as $excelColumn => $sourceColumn) {
            $cells[] = audit_excel_cell($excelColumn, $rowNumber, $values[$sourceColumn] ?? '', 4);
        }

        $rows[] = '<row r="' . $rowNumber . '">' . implode('', $cells) . '</row>';
        $rowNumber++;
    }

    $columnWidths = '';
    foreach ($columns as $excelColumn => $sourceColumn) {
        $width = match ($sourceColumn) {
            0 => 22,
            1 => 28,
            2, 3 => 26,
            4 => 34,
            default => 52,
        };
        $columnWidths .= '<col min="' . ($excelColumn + 1) . '" max="' . ($excelColumn + 1) . '" width="' . $width . '" customWidth="1"/>';
    }

    $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<cols>' . $columnWidths . '</cols>'
        . '<sheetData>' . implode('', $rows) . '</sheetData>'
        . '<mergeCells count="2"><mergeCell ref="A1:' . $lastColumn . '1"/><mergeCell ref="A2:' . $lastColumn . '2"/></mergeCells>'
        . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="16"/><color rgb="FF0F172A"/><name val="Calibri"/></font><font><sz val="11"/><color rgb="FF64748B"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF465FFF"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FF6B7280"/></left><right style="thin"><color rgb="FF6B7280"/></right><top style="thin"><color rgb="FF6B7280"/></top><bottom style="thin"><color rgb="FF6B7280"/></bottom><diagonal/></border><border><left style="medium"><color rgb="FF334155"/></left><right style="medium"><color rgb="FF334155"/></right><top style="medium"><color rgb="FF334155"/></top><bottom style="medium"><color rgb="FF334155"/></bottom><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf><xf numFmtId="0" fontId="2" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf><xf numFmtId="0" fontId="3" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $tempFile = tempnam(sys_get_temp_dir(), 'audit_xlsx_');
    $zip = new ZipArchive();

    if ($tempFile === false || $zip->open($tempFile, ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        exit('Unable to create Excel report.');
    }

    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Audit Log" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $worksheet);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>Permission Audit Log Report</dc:title><dc:creator>TailAdmin</dc:creator><cp:lastModifiedBy>TailAdmin</cp:lastModifiedBy></cp:coreProperties>');
    $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>TailAdmin</Application></Properties>');
    $zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="permission-audit-log.xlsx"');
    header('Cache-Control: max-age=0');
    header('Content-Length: ' . filesize($tempFile));
    readfile($tempFile);
    unlink($tempFile);
    exit;
}

if (defined('AUDIT_EXPORT') && AUDIT_EXPORT === true) {
    audit_download_xlsx(audit_filtered_logs($logs, $_GET), audit_visible_columns($_GET));
}

admin_header('Permission Audit Log', 'permission.audit.log');
?>
<style>
  .audit-stat-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:28px; margin-bottom:22px; }
  .audit-stat {
    min-height:142px;
    padding:34px 36px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:18px;
    border:1px solid #eef2f7;
    border-bottom:1px solid var(--audit-accent);
    border-radius:10px;
    background:#fff;
    box-shadow:0 14px 34px rgba(15,23,42,.05);
  }
  .audit-stat strong { display:block; color:#0f172a; font-size:30px; line-height:1; font-weight:500; letter-spacing:0; }
  .audit-stat span { display:block; margin-top:8px; color:var(--audit-accent); font-size:16px; font-weight:500; letter-spacing:0; }
  .audit-stat iconify-icon { color:var(--audit-accent); font-size:38px; flex:0 0 auto; }
  .audit-toolbar { display:grid; grid-template-columns:minmax(260px,1fr) 180px 160px 140px; gap:12px; margin-bottom:16px; }
  .audit-actions { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:14px; }
  .audit-export-buttons { display:flex; flex-wrap:wrap; gap:8px; }
  .audit-export-btn {
    min-height:38px;
    display:inline-flex;
    align-items:center;
    gap:7px;
    padding:0 12px;
    border:1px solid #d7dde8;
    border-radius:9px;
    background:#fff;
    color:#334155;
    font-size:13px;
    font-weight:800;
    cursor:pointer;
    transition:background-color 160ms ease, color 160ms ease, border-color 160ms ease;
  }
  .audit-export-btn:hover { border-color:#465fff; background:#eef2ff; color:#465fff; }
  .audit-export-btn iconify-icon { font-size:17px; }
  .audit-column-menu { position:relative; }
  .audit-column-panel {
    position:absolute;
    top:calc(100% + 8px);
    right:0;
    z-index:30;
    width:230px;
    display:none;
    padding:10px;
    border:1px solid #e5e7eb;
    border-radius:12px;
    background:#fff;
    box-shadow:0 18px 45px rgba(15,23,42,.12);
  }
  .audit-column-panel.open { display:grid; gap:8px; }
  .audit-column-panel label { display:flex; align-items:center; gap:8px; color:#334155; font-size:13px; font-weight:700; }
  .audit-table-wrap { overflow:auto; border:1px solid #e5e7eb; border-radius:12px; }
  .audit-table { min-width:1080px; }
  .audit-table th[data-sort] { cursor:pointer; user-select:none; }
  .audit-table th[data-sort]::after { content:""; display:inline-block; width:0; height:0; margin-left:8px; border-left:4px solid transparent; border-right:4px solid transparent; border-top:5px solid #94a3b8; vertical-align:middle; opacity:.75; }
  .audit-badge { display:inline-flex; align-items:center; min-height:26px; padding:0 10px; border-radius:999px; font-size:12px; font-weight:800; text-transform:capitalize; }
  .audit-badge-success { background:#dcfce7; color:#15803d; }
  .audit-badge-danger { background:#fee2e2; color:#b91c1c; }
  .audit-badge-warning { background:#fef3c7; color:#b45309; }
  .audit-badge-info { background:#eaf7ff; color:#2563eb; }
  .audit-muted { color:#64748b; font-size:12px; }
  .audit-pagination { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:16px; color:#64748b; font-size:13px; }
  .audit-page-buttons { display:flex; flex-wrap:wrap; gap:6px; justify-content:flex-end; }
  .audit-page-btn { min-width:34px; min-height:34px; padding:0 10px; border:1px solid #d7dde8; border-radius:9px; background:#fff; color:#334155; font-weight:800; cursor:pointer; }
  .audit-page-btn.active { border-color:#465fff; background:#465fff; color:#fff; }
  .audit-page-btn:disabled { opacity:.45; cursor:not-allowed; }
  @media (max-width:1100px) { .audit-stat-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .audit-toolbar { grid-template-columns:1fr 1fr; } .audit-actions { align-items:flex-start; flex-direction:column; } }
  @media (max-width:640px) { .audit-stat-grid, .audit-toolbar { grid-template-columns:1fr; } }
</style>

<?php if (!$auditExists) : ?>
    <div class="admin-alert" style="background:#fef2f2;color:#dc2626;">The permission audit log table does not exist yet.</div>
<?php endif; ?>

<section class="audit-stat-grid">
    <div class="audit-stat" style="--audit-accent:#4f7cff;">
        <div><strong><?= e((string) $stats['total']) ?></strong><span>Total Events</span></div>
        <iconify-icon icon="solar:document-text-linear"></iconify-icon>
    </div>
    <div class="audit-stat" style="--audit-accent:#6d72ff;">
        <div><strong><?= e((string) $stats['today']) ?></strong><span>Today</span></div>
        <iconify-icon icon="solar:clipboard-list-linear"></iconify-icon>
    </div>
    <div class="audit-stat" style="--audit-accent:#00c9a7;">
        <div><strong><?= e((string) $stats['grants']) ?></strong><span>Grant Events</span></div>
        <iconify-icon icon="solar:card-recive-linear"></iconify-icon>
    </div>
    <div class="audit-stat" style="--audit-accent:#ff7f6e;">
        <div><strong><?= e((string) $stats['revokes']) ?></strong><span>Revoke Events</span></div>
        <iconify-icon icon="solar:chart-pie-3-linear"></iconify-icon>
    </div>
</section>

<section class="admin-card">
    <div class="admin-card-body">
        <div class="audit-actions">
            <div class="audit-export-buttons" aria-label="Audit table export actions">
                <button class="audit-export-btn" type="button" data-audit-export="copy"><iconify-icon icon="solar:copy-linear"></iconify-icon>Copy</button>
                <button class="audit-export-btn" type="button" data-audit-export="csv"><iconify-icon icon="solar:file-text-linear"></iconify-icon>CSV</button>
                <button class="audit-export-btn" type="button" data-audit-export="excel"><iconify-icon icon="solar:file-smile-linear"></iconify-icon>Excel</button>
                <button class="audit-export-btn" type="button" data-audit-export="pdf"><iconify-icon icon="solar:file-download-linear"></iconify-icon>PDF</button>
                <button class="audit-export-btn" type="button" data-audit-export="print"><iconify-icon icon="solar:printer-linear"></iconify-icon>Print</button>
            </div>
            <div class="audit-column-menu">
                <button class="audit-export-btn" id="auditColumnToggle" type="button"><iconify-icon icon="solar:settings-linear"></iconify-icon>Column Visibility</button>
                <div class="audit-column-panel" id="auditColumnPanel" aria-label="Column visibility"></div>
            </div>
        </div>

        <div class="audit-toolbar">
            <input class="admin-input" id="auditSearch" type="search" placeholder="Search actor, target, action, permission...">
            <select class="admin-select" id="auditActionFilter">
                <option value="">All actions</option>
                <?php foreach (array_values(array_unique(array_map(static fn ($row) => (string) $row['action'], $logs))) as $action) : ?>
                    <option value="<?= e(strtolower($action)) ?>"><?= e($action) ?></option>
                <?php endforeach; ?>
            </select>
            <select class="admin-select" id="auditDateFilter">
                <option value="">All dates</option>
                <option value="today">Today</option>
                <option value="7">Last 7 days</option>
                <option value="30">Last 30 days</option>
            </select>
            <select class="admin-select" id="auditPageSize">
                <option value="10">10 rows</option>
                <option value="25" selected>25 rows</option>
                <option value="50">50 rows</option>
                <option value="100">100 rows</option>
            </select>
        </div>

        <div class="audit-table-wrap">
            <table class="admin-table audit-table" id="permissionAuditTable">
                <thead>
                    <tr>
                        <th data-sort="created">Date</th>
                        <th data-sort="action">Action</th>
                        <th data-sort="actor">Actor</th>
                        <th data-sort="target">Target</th>
                        <th data-sort="permission">Permission / Role</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $row) : ?>
                        <?php
                        $created = (string) $row['created_at'];
                        $actor = audit_actor_label($row, 'actor');
                        $target = audit_actor_label($row, 'target');
                        $permission = (string) ($row['permission_label'] ?? '');
                        $permissionKey = (string) ($row['permission_key'] ?? '');
                        $roleName = (string) ($row['roleName'] ?? '');
                        [$roleDisplay, $roleMeta] = audit_permission_role_label($row);
                        $search = strtolower(trim($created . ' ' . $row['action'] . ' ' . $actor . ' ' . $target . ' ' . $permission . ' ' . $permissionKey . ' ' . $roleName . ' ' . $roleDisplay . ' ' . $row['details']));
                        ?>
                        <tr
                            data-search="<?= e($search) ?>"
                            data-action="<?= e(strtolower((string) $row['action'])) ?>"
                            data-created="<?= e($created) ?>"
                        >
                            <td>
                                <strong><?= e(date('M j, Y', strtotime($created))) ?></strong><br>
                                <span class="audit-muted"><?= e(date('g:i A', strtotime($created))) ?></span>
                            </td>
                            <td><span class="<?= e(audit_action_class((string) $row['action'])) ?>"><?= e($row['action']) ?></span></td>
                            <td><strong><?= e($actor) ?></strong><br><span class="audit-muted"><?= e((string) ($row['actor_userID'] ?? '-')) ?></span></td>
                            <td><strong><?= e($target) ?></strong><br><span class="audit-muted"><?= e((string) ($row['target_userID'] ?? '-')) ?></span></td>
                            <td>
                                <strong><?= e($roleDisplay) ?></strong><br>
                                <span class="audit-muted"><?= e($roleMeta) ?></span>
                            </td>
                            <td><?= e((string) ($row['details'] ?? '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="audit-pagination">
            <span id="auditInfo">Showing 0 records</span>
            <div class="audit-page-buttons" id="auditPagination"></div>
        </div>
    </div>
</section>

<script src="<?= e(app_url('administration/audit/js/audit.js')) ?>?v=<?= e((string) filemtime(__DIR__ . '/js/audit.js')) ?>"></script>
<?php admin_footer(); ?>
