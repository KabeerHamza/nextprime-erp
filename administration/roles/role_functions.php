<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';

// Role management and role-assignment helpers.
function roles_get_all(PDO $pdo): array
{
    return $pdo->query(
        'SELECT r.roleID,
                r.roleName AS rolename,
                r.description,
                r.guard_name,
                r.created_at,
                COUNT(DISTINCT rp.permID) AS permissions_count,
                COUNT(DISTINCT ur.userID) AS users_count
         FROM role r
         LEFT JOIN roleperm rp ON rp.roleID = r.roleID
         LEFT JOIN userrole ur ON ur.roleID = r.roleID
         GROUP BY r.roleID, r.roleName, r.description, r.guard_name, r.created_at
         ORDER BY r.roleName'
    )->fetchAll();
}

function roles_get_permission_groups(PDO $pdo): array
{
    $groups = [];
    $stmt = $pdo->query(
        'SELECT *
         FROM permission
         WHERE is_active = 1
         ORDER BY category, sort_order, link'
    );

    foreach ($stmt->fetchAll() as $permission) {
        $groups[$permission['category'] ?: 'General'][] = $permission;
    }

    return $groups;
}

function roles_get_permission_map(PDO $pdo): array
{
    $map = [];

    foreach ($pdo->query('SELECT roleID, permID FROM roleperm')->fetchAll() as $row) {
        $map[(int) $row['roleID']][] = (int) $row['permID'];
    }

    return $map;
}

function roles_save(PDO $pdo, array $input): array
{
    $roleId = (int) ($input['roleID'] ?? 0);
    $roleName = trim((string) ($input['roleName'] ?? ''));
    $description = trim((string) ($input['description'] ?? ''));
    $guardName = trim((string) ($input['guard_name'] ?? 'web')) ?: 'web';

    if ($roleName === '') {
        return ['ok' => false, 'message' => 'Role name is required.'];
    }

    $exists = $pdo->prepare('SELECT COUNT(*) FROM role WHERE roleName = ? AND roleID <> ?');
    $exists->execute([$roleName, $roleId]);

    if ((int) $exists->fetchColumn() > 0) {
        return ['ok' => false, 'message' => 'That role already exists.'];
    }

    if ($roleId > 0) {
        $stmt = $pdo->prepare(
            'UPDATE role
             SET roleName = ?, description = ?, guard_name = ?, updated_at = NOW()
             WHERE roleID = ?'
        );
        $stmt->execute([$roleName, $description !== '' ? $description : null, $guardName, $roleId]);
        log_permission_audit($pdo, 'role.updated', null, $roleId, null, 'Updated role: ' . $roleName);

        return ['ok' => true, 'message' => 'Role updated successfully.'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO role (roleName, description, guard_name, created_at, updated_at)
         VALUES (?, ?, ?, NOW(), NOW())'
    );
    $stmt->execute([$roleName, $description !== '' ? $description : null, $guardName]);
    log_permission_audit($pdo, 'role.created', null, (int) $pdo->lastInsertId(), null, 'Created role: ' . $roleName);

    return ['ok' => true, 'message' => 'Role created successfully.'];
}

function roles_delete(PDO $pdo, int $roleId): bool
{
    if ($roleId <= 0) {
        return false;
    }

    $pdo->beginTransaction();

    try {
        $pdo->prepare('DELETE FROM userrole WHERE roleID = ?')->execute([$roleId]);
        $pdo->prepare('DELETE FROM roleperm WHERE roleID = ?')->execute([$roleId]);
        $pdo->prepare('DELETE FROM role WHERE roleID = ?')->execute([$roleId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    clear_permission_menu_cache();
    log_permission_audit($pdo, 'role.deleted', null, $roleId, null, 'Deleted role #' . $roleId);

    return true;
}

function roles_sync_permissions(PDO $pdo, int $roleId, array $permissionIds): bool
{
    if ($roleId <= 0) {
        return false;
    }

    $permissionIds = array_values(array_unique(array_filter(array_map('intval', $permissionIds))));
    $pdo->beginTransaction();

    try {
        $pdo->prepare('DELETE FROM roleperm WHERE roleID = ?')->execute([$roleId]);
        $insert = $pdo->prepare('INSERT INTO roleperm (roleID, permID, created_at) VALUES (?, ?, NOW())');

        foreach ($permissionIds as $permissionId) {
            $insert->execute([$roleId, $permissionId]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    clear_permission_menu_cache();
    log_permission_audit($pdo, 'role.permissions_synced', null, $roleId, null, 'Synced ' . count($permissionIds) . ' permission(s) to role #' . $roleId);

    return true;
}

function role_assignment_get_map(PDO $pdo): array
{
    $map = [];
    $stmt = $pdo->query(
        'SELECT ur.userID, ur.roleID, r.roleName
         FROM userrole ur
         INNER JOIN role r ON r.roleID = ur.roleID
         ORDER BY r.roleName'
    );

    foreach ($stmt->fetchAll() as $assignment) {
        $map[(string) $assignment['userID']][] = [
            'roleID' => (int) $assignment['roleID'],
            'roleName' => (string) $assignment['roleName'],
        ];
    }

    return $map;
}

function role_assignment_sync(PDO $pdo, string $staffId, array $roleIds): array
{
    $staffId = trim($staffId);
    $roleIds = array_values(array_unique(array_filter(array_map('intval', $roleIds))));

    if ($staffId === '') {
        return ['ok' => false, 'message' => 'Choose a staff member.'];
    }

    $staff = $pdo->prepare('SELECT COUNT(*) FROM staff WHERE staffID = ?');
    $staff->execute([$staffId]);

    if ((int) $staff->fetchColumn() === 0) {
        return ['ok' => false, 'message' => 'The selected staff member was not found.'];
    }

    $roleNames = [];

    if ($roleIds !== []) {
        $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
        $roleStmt = $pdo->prepare(
            "SELECT roleID, roleName
             FROM role
             WHERE roleID IN ({$placeholders})
             ORDER BY roleName"
        );
        $roleStmt->execute($roleIds);
        $validRoles = $roleStmt->fetchAll();
        $roleIds = array_map(static fn (array $role): int => (int) $role['roleID'], $validRoles);
        $roleNames = array_map(static fn (array $role): string => (string) $role['roleName'], $validRoles);
    }

    $pdo->beginTransaction();

    try {
        $pdo->prepare('DELETE FROM userrole WHERE userID = ?')->execute([$staffId]);
        $insert = $pdo->prepare(
            'INSERT INTO userrole (userID, roleID, created_at)
             VALUES (?, ?, NOW())'
        );

        foreach ($roleIds as $roleId) {
            $insert->execute([$staffId, $roleId]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    clear_permission_menu_cache();
    log_permission_audit(
        $pdo,
        'role.assignment_updated',
        $staffId,
        count($roleIds) === 1 ? $roleIds[0] : null,
        null,
        'Assigned role(s): ' . ($roleNames !== [] ? implode(', ', $roleNames) : 'None') . ' to staff ' . $staffId
    );

    return ['ok' => true, 'message' => 'Role assignment updated successfully.'];
}
