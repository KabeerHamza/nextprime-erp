<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';

// Password reset helpers.
function password_reset_staff_options(PDO $pdo): array
{
    if (!table_exists($pdo, 'staff')) {
        return [];
    }

    return admin_staff_options($pdo);
}

function password_reset_staff_row(PDO $pdo, string $staffId): array
{
    if ($staffId === '' || !table_exists($pdo, 'staff')) {
        return [];
    }

    $stmt = $pdo->prepare('SELECT staffID, staffname, username, passcode FROM staff WHERE staffID = ? LIMIT 1');
    $stmt->execute([$staffId]);

    return $stmt->fetch() ?: [];
}

function password_reset_can_manage_all(PDO $pdo, string $staffId): bool
{
    if ($staffId === '') {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT LOWER(r.roleName)
         FROM userrole ur
         INNER JOIN role r ON r.roleID = ur.roleID
         WHERE ur.userID = ?'
    );
    $stmt->execute([$staffId]);

    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $roleName) {
        if (in_array((string) $roleName, ['admin', 'superadmin'], true)) {
            return true;
        }
    }

    return false;
}

function password_reset_algorithm(): string|int
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

function password_reset_verify_current_password(string $password, string $storedHash): bool
{
    return password_verify($password, $storedHash);
}

function password_reset_update(PDO $pdo, array $input, string $currentStaffId): array
{
    $canManageAll = password_reset_can_manage_all($pdo, $currentStaffId);
    $requestedStaffId = trim((string) ($input['staffID'] ?? $input['userID'] ?? ''));
    $staffId = $canManageAll ? $requestedStaffId : $currentStaffId;
    $currentPassword = (string) ($input['currentPassword'] ?? '');
    $password = (string) ($input['newPassword'] ?? '');
    $confirmPassword = (string) ($input['confirmPassword'] ?? '');

    if ($staffId === '') {
        return ['ok' => false, 'message' => 'Choose a staff member.'];
    }

    if (!$canManageAll && $requestedStaffId !== '' && $requestedStaffId !== $currentStaffId) {
        return ['ok' => false, 'message' => 'You can only change your own password.'];
    }

    if (!$canManageAll && $currentPassword === '') {
        return ['ok' => false, 'message' => 'Enter your current password.'];
    }

    if ($password === '') {
        return ['ok' => false, 'message' => 'Enter the new password.'];
    }

    if (strlen($password) < 8) {
        return ['ok' => false, 'message' => 'Password must be at least 8 characters.'];
    }

    if ($confirmPassword !== '' && !hash_equals($password, $confirmPassword)) {
        return ['ok' => false, 'message' => 'Password confirmation does not match.'];
    }

    $staffRow = password_reset_staff_row($pdo, $staffId);
    if (!$staffRow) {
        return ['ok' => false, 'message' => 'The selected staff member was not found.'];
    }

    if (!$canManageAll && !password_reset_verify_current_password($currentPassword, (string) $staffRow['passcode'])) {
        return ['ok' => false, 'message' => 'Your current password is incorrect.'];
    }

    $stmt = $pdo->prepare('UPDATE staff SET passcode = ? WHERE staffID = ? LIMIT 1');
    $stmt->execute([password_hash($password, password_reset_algorithm()), $staffId]);
    // A new password also lifts a sign-in lock (auth/logUsers.php).
    $pdo->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([mb_substr((string) $staffRow['username'], 0, 64)]);

    $action = $canManageAll && $staffId !== $currentStaffId ? 'staff.password_reset' : 'staff.password_changed';
    log_permission_audit(
        $pdo,
        $action,
        $staffId,
        null,
        null,
        ($action === 'staff.password_reset' ? 'Reset password for staff ' : 'Changed password for staff ') . $staffId
    );

    return [
        'ok' => true,
        'message' => $canManageAll && $staffId !== $currentStaffId
            ? 'Password reset successfully for ' . ($staffRow['staffname'] ?: $staffRow['username'] ?: $staffId) . '.'
            : 'Your password was changed successfully.',
    ];
}
