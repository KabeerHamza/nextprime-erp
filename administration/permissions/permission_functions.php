<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';

// Permission, delegation, and permission-audit helpers.
function permissions_get_all(PDO $pdo): array
{
    return $pdo->query(
        'SELECT *
         FROM permission
         ORDER BY category, sort_order, link'
    )->fetchAll();
}

function permissions_get_categories(PDO $pdo): array
{
    return $pdo->query(
        "SELECT DISTINCT category
         FROM permission
         WHERE category IS NOT NULL AND category <> ''
         ORDER BY category"
    )->fetchAll(PDO::FETCH_COLUMN);
}

function permissions_icon_options(PDO $pdo): array
{
    $defaults = [
        'icon-admin', 'icon-audit', 'icon-company', 'icon-customer', 'icon-estimate', 'icon-expense',
        'icon-inventory', 'icon-invoice', 'icon-partner', 'icon-payment', 'icon-purchase', 'icon-report',
        'icon-sales', 'icon-settings', 'icon-staff', 'icon-vendor', 'icon-menu',
    ];
    $stored = $pdo->query(
        "SELECT DISTINCT fonts
         FROM permission
         WHERE fonts IS NOT NULL AND fonts <> ''
         ORDER BY fonts"
    )->fetchAll(PDO::FETCH_COLUMN);

    return array_values(array_unique(array_merge($defaults, $stored)));
}

function permissions_save(PDO $pdo, array $input): array
{
    $permId = (int) ($input['permID'] ?? 0);
    $link = trim((string) ($input['link'] ?? ''));
    $permissionKey = slug_permission_key((string) ($input['permission_key'] ?? $link));
    $category = trim((string) ($input['category'] ?? 'General')) ?: 'General';
    $path = trim((string) ($input['path'] ?? '#')) ?: '#';
    $fonts = trim((string) ($input['fonts'] ?? 'icon-menu')) ?: 'icon-menu';
    $guardName = trim((string) ($input['guard_name'] ?? 'web')) ?: 'web';
    $description = trim((string) ($input['description'] ?? ''));
    $sortOrder = (int) ($input['sort_order'] ?? 0);
    $isActive = isset($input['is_active']) ? 1 : 0;

    if ($link === '') {
        return ['ok' => false, 'message' => 'Permission label is required.'];
    }

    if ($permissionKey === '') {
        return ['ok' => false, 'message' => 'Permission key is required.'];
    }

    $exists = $pdo->prepare('SELECT COUNT(*) FROM permission WHERE permission_key = ? AND permID <> ?');
    $exists->execute([$permissionKey, $permId]);

    if ((int) $exists->fetchColumn() > 0) {
        return ['ok' => false, 'message' => 'That permission key already exists.'];
    }

    if ($sortOrder <= 0) {
        $sortOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM permission')->fetchColumn();
    }

    if ($permId > 0) {
        $stmt = $pdo->prepare(
            'UPDATE permission
             SET category = ?, link = ?, description = ?, path = ?, fonts = ?, permission_key = ?, guard_name = ?, sort_order = ?, is_active = ?, updated_at = NOW()
             WHERE permID = ?'
        );
        $stmt->execute([$category, $link, $description !== '' ? $description : null, $path, $fonts, $permissionKey, $guardName, $sortOrder, $isActive, $permId]);
        log_permission_audit($pdo, 'permission.updated', null, null, $permId, 'Updated permission: ' . $link);
        clear_permission_menu_cache();

        return ['ok' => true, 'message' => 'Permission updated successfully.'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO permission (category, link, description, path, fonts, permission_key, guard_name, sort_order, is_active, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
    );
    $stmt->execute([$category, $link, $description !== '' ? $description : null, $path, $fonts, $permissionKey, $guardName, $sortOrder, $isActive]);
    log_permission_audit($pdo, 'permission.created', null, null, (int) $pdo->lastInsertId(), 'Created permission: ' . $link);
    clear_permission_menu_cache();

    return ['ok' => true, 'message' => 'Permission created successfully.'];
}

function permissions_delete(PDO $pdo, int $permId): bool
{
    if ($permId <= 0) {
        return false;
    }

    $pdo->beginTransaction();

    try {
        $pdo->prepare('DELETE FROM roleperm WHERE permID = ?')->execute([$permId]);
        $pdo->prepare('DELETE FROM user_specific_permission WHERE permID = ?')->execute([$permId]);
        $pdo->prepare('DELETE FROM delegated_permissions WHERE permID = ?')->execute([$permId]);
        $pdo->prepare('DELETE FROM permission WHERE permID = ?')->execute([$permId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    log_permission_audit($pdo, 'permission.deleted', null, null, $permId, 'Deleted permission #' . $permId);
    clear_permission_menu_cache();

    return true;
}

function delegated_permissions_get_direct(PDO $pdo): array
{
    return $pdo->query(
        'SELECT usp.*, p.link, p.category, s.staffname
         FROM user_specific_permission usp
         INNER JOIN permission p ON p.permID = usp.permID
         LEFT JOIN staff s ON s.staffID = usp.userID
         ORDER BY usp.created_at DESC'
    )->fetchAll();
}

function delegated_permissions_get_temporary(PDO $pdo): array
{
    return $pdo->query(
        'SELECT dp.*, p.link, p.category, s.staffname, bys.staffname AS delegated_by_name
         FROM delegated_permissions dp
         INNER JOIN permission p ON p.permID = dp.permID
         LEFT JOIN staff s ON s.staffID = dp.userID
         LEFT JOIN staff bys ON bys.staffID = dp.delegated_by
         ORDER BY dp.created_at DESC'
    )->fetchAll();
}

function delegated_permissions_selection_exists(PDO $pdo, string $staffId, int $permId): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM staff s
         INNER JOIN permission p ON p.permID = ?
         WHERE s.staffID = ?
         AND p.is_active = 1'
    );
    $stmt->execute([$permId, $staffId]);

    return (int) $stmt->fetchColumn() > 0;
}

function delegated_permissions_save_direct(PDO $pdo, array $input): array
{
    $staffId = trim((string) ($input['staffID'] ?? ''));
    $permId = (int) ($input['permID'] ?? 0);
    $action = (string) ($input['permission_action'] ?? 'grant');

    if ($staffId === '' || $permId <= 0 || !in_array($action, ['grant', 'revoke'], true)) {
        return ['ok' => false, 'message' => 'Choose a staff member, permission, and valid action.'];
    }

    if (!delegated_permissions_selection_exists($pdo, $staffId, $permId)) {
        return ['ok' => false, 'message' => 'The selected staff member or permission was not found.'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO user_specific_permission (userID, permID, action, created_at)
         VALUES (?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE created_at = NOW()'
    );
    $stmt->execute([$staffId, $permId, $action]);

    clear_permission_menu_cache();
    log_permission_audit(
        $pdo,
        'permission.' . $action,
        $staffId,
        null,
        $permId,
        ucfirst($action) . ' direct permission for staff ' . $staffId
    );

    return ['ok' => true, 'message' => 'Direct permission rule saved successfully.'];
}

function delegated_permissions_save_temporary(PDO $pdo, array $input): array
{
    $staffId = trim((string) ($input['staffID'] ?? ''));
    $permId = (int) ($input['permID'] ?? 0);
    $expiry = trim((string) ($input['expiry_date'] ?? ''));
    $delegatedBy = current_staff_id();

    if ($staffId === '' || $permId <= 0 || $delegatedBy === null) {
        return ['ok' => false, 'message' => 'Choose a staff member and permission.'];
    }

    if (!delegated_permissions_selection_exists($pdo, $staffId, $permId)) {
        return ['ok' => false, 'message' => 'The selected staff member or permission was not found.'];
    }

    if ($expiry !== '') {
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $expiry);

        if (!$date || $date <= new DateTimeImmutable()) {
            return ['ok' => false, 'message' => 'Expiry must be a valid future date and time.'];
        }

        $expiry = $date->format('Y-m-d H:i:s');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO delegated_permissions (delegated_by, userID, permID, expiry_date, created_at)
         VALUES (?, ?, ?, ?, NOW())'
    );
    $stmt->execute([$delegatedBy, $staffId, $permId, $expiry !== '' ? $expiry : null]);

    clear_permission_menu_cache();
    log_permission_audit(
        $pdo,
        'permission.delegated',
        $staffId,
        null,
        $permId,
        'Delegated permission to staff ' . $staffId . ($expiry !== '' ? ' until ' . $expiry : '')
    );

    return ['ok' => true, 'message' => 'Permission delegated successfully.'];
}

function delegated_permissions_delete_direct(PDO $pdo, int $id): bool
{
    if ($id <= 0) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT userID, permID, action FROM user_specific_permission WHERE id = ?');
    $stmt->execute([$id]);
    $deleted = $stmt->fetch();

    if (!$deleted) {
        return false;
    }

    $pdo->prepare('DELETE FROM user_specific_permission WHERE id = ?')->execute([$id]);
    clear_permission_menu_cache();
    log_permission_audit(
        $pdo,
        'permission.direct_deleted',
        (string) $deleted['userID'],
        null,
        (int) $deleted['permID'],
        'Deleted direct ' . $deleted['action'] . ' rule'
    );

    return true;
}

function delegated_permissions_delete_temporary(PDO $pdo, int $id): bool
{
    if ($id <= 0) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT userID, permID FROM delegated_permissions WHERE id = ?');
    $stmt->execute([$id]);
    $deleted = $stmt->fetch();

    if (!$deleted) {
        return false;
    }

    $pdo->prepare('DELETE FROM delegated_permissions WHERE id = ?')->execute([$id]);
    clear_permission_menu_cache();
    log_permission_audit(
        $pdo,
        'permission.delegation_deleted',
        (string) $deleted['userID'],
        null,
        (int) $deleted['permID'],
        'Deleted delegated permission rule'
    );

    return true;
}

function audit_get_data(PDO $pdo): array
{
    $stats = ['total' => 0, 'today' => 0, 'grants' => 0, 'revokes' => 0];

    if (!table_exists($pdo, 'permission_audit_log')) {
        return ['exists' => false, 'stats' => $stats, 'logs' => []];
    }

    $statsStmt = $pdo->query(
        "SELECT COUNT(*) AS total,
                SUM(DATE(created_at) = CURDATE()) AS today,
                SUM(LOWER(action) LIKE '%grant%') AS grants,
                SUM(LOWER(action) LIKE '%revoke%') AS revokes
         FROM permission_audit_log"
    );
    $statsRow = $statsStmt->fetch() ?: [];

    foreach (array_keys($stats) as $key) {
        $stats[$key] = (int) ($statsRow[$key] ?? 0);
    }

    $logs = $pdo->query(
        "SELECT pal.id,
                pal.actor_userID,
                pal.target_userID,
                pal.roleID,
                pal.permID,
                pal.action,
                pal.details,
                pal.created_at,
                actor.staffname AS actor_name,
                actor.username AS actor_username,
                target.staffname AS target_name,
                target.username AS target_username,
                target_roles.role_names AS target_role_names,
                r.roleName,
                p.link AS permission_label,
                p.permission_key
         FROM permission_audit_log pal
         LEFT JOIN staff actor ON actor.staffID = CAST(pal.actor_userID AS CHAR)
         LEFT JOIN staff target ON target.staffID = CAST(pal.target_userID AS CHAR)
         LEFT JOIN (
            SELECT ur.userID, GROUP_CONCAT(r.roleName ORDER BY r.roleName SEPARATOR ', ') AS role_names
            FROM userrole ur
            INNER JOIN role r ON r.roleID = ur.roleID
            GROUP BY ur.userID
         ) target_roles ON target_roles.userID = CAST(pal.target_userID AS CHAR)
         LEFT JOIN role r ON r.roleID = pal.roleID
         LEFT JOIN permission p ON p.permID = pal.permID
         ORDER BY pal.created_at DESC, pal.id DESC
         LIMIT 1000"
    )->fetchAll();

    return ['exists' => true, 'stats' => $stats, 'logs' => $logs];
}

function audit_actor_label(array $row, string $prefix): string
{
    $id = (string) ($row[$prefix . '_userID'] ?? '');
    $name = (string) ($row[$prefix . '_name'] ?? '');
    $username = (string) ($row[$prefix . '_username'] ?? '');
    $label = $name !== '' ? $name : ($username !== '' ? $username : $id);

    return $label !== '' ? $label : '-';
}

function audit_action_class(string $action): string
{
    $action = strtolower($action);

    if (str_contains($action, 'grant') || str_contains($action, 'assign') || str_contains($action, 'create')) {
        return 'audit-badge audit-badge-success';
    }

    if (str_contains($action, 'revoke') || str_contains($action, 'delete') || str_contains($action, 'remove')) {
        return 'audit-badge audit-badge-danger';
    }

    if (str_contains($action, 'update') || str_contains($action, 'sync')) {
        return 'audit-badge audit-badge-warning';
    }

    return 'audit-badge audit-badge-info';
}

function audit_permission_role_label(array $row): array
{
    $permission = (string) ($row['permission_label'] ?? '');
    $permissionKey = (string) ($row['permission_key'] ?? '');
    $roleName = (string) ($row['roleName'] ?? '');
    $targetRoles = (string) ($row['target_role_names'] ?? '');
    $action = strtolower((string) ($row['action'] ?? ''));

    if ($permission !== '') {
        return [$permission, $permissionKey !== '' ? $permissionKey : 'Permission'];
    }

    if ($roleName !== '') {
        return [$roleName, 'Role: ' . $roleName];
    }

    if (str_contains($action, 'role.assignment') && $targetRoles !== '') {
        return [$targetRoles, 'Assigned role(s)'];
    }

    return ['-', '-'];
}

function audit_export_headers(): array
{
    return ['Date', 'Action', 'Actor', 'Target', 'Permission / Role', 'Details'];
}

function audit_row_export_values(array $row): array
{
    $created = (string) ($row['created_at'] ?? '');
    $timestamp = strtotime($created);
    [$roleDisplay, $roleMeta] = audit_permission_role_label($row);

    return [
        $timestamp === false ? $created : date('M j, Y g:i A', $timestamp),
        (string) ($row['action'] ?? ''),
        trim(audit_actor_label($row, 'actor') . ' ' . (string) ($row['actor_userID'] ?? '')),
        trim(audit_actor_label($row, 'target') . ' ' . (string) ($row['target_userID'] ?? '')),
        trim($roleDisplay . ($roleMeta !== '-' ? ' - ' . $roleMeta : '')),
        (string) ($row['details'] ?? ''),
    ];
}

function audit_filtered_logs(array $logs, array $filters): array
{
    $term = strtolower(trim((string) ($filters['search'] ?? '')));
    $action = strtolower(trim((string) ($filters['action'] ?? '')));
    $date = trim((string) ($filters['date'] ?? ''));
    $today = new DateTimeImmutable('today');

    return array_values(array_filter($logs, static function (array $row) use ($term, $action, $date, $today): bool {
        if ($action !== '' && strtolower((string) ($row['action'] ?? '')) !== $action) {
            return false;
        }

        if ($term !== '' && !str_contains(strtolower(implode(' ', audit_row_export_values($row))), $term)) {
            return false;
        }

        if ($date === '') {
            return true;
        }

        $created = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) ($row['created_at'] ?? ''));

        if (!$created) {
            return true;
        }

        if ($date === 'today') {
            return $created >= $today;
        }

        return in_array($date, ['7', '30'], true)
            ? $created >= $today->modify('-' . $date . ' days')
            : true;
    }));
}

function audit_visible_columns(array $filters): array
{
    $headers = audit_export_headers();
    $requested = array_filter(array_map('trim', explode(',', (string) ($filters['columns'] ?? ''))), 'strlen');
    $columns = [];

    foreach ($requested as $column) {
        $index = filter_var($column, FILTER_VALIDATE_INT);

        if ($index !== false && $index >= 0 && $index < count($headers)) {
            $columns[] = $index;
        }
    }

    $columns = array_values(array_unique($columns));

    return $columns !== [] ? $columns : array_keys($headers);
}
