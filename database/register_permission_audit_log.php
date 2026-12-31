<?php

declare(strict_types=1);

require __DIR__ . '/../connection/connection.php';

if ((int) $pdo->query(
    "SELECT COUNT(*)
     FROM information_schema.tables
     WHERE table_schema = DATABASE()
     AND table_name = 'permission_audit_log'"
)->fetchColumn() === 0) {
    $pdo->exec(
        "CREATE TABLE permission_audit_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            actor_userID VARCHAR(62) NULL,
            target_userID VARCHAR(62) NULL,
            roleID INT NULL,
            permID INT NULL,
            action VARCHAR(50) NOT NULL,
            details TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY audit_actor (actor_userID),
            KEY audit_target (target_userID),
            KEY audit_permission (permID)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
} else {
    $pdo->exec('ALTER TABLE permission_audit_log MODIFY actor_userID VARCHAR(62) NULL');
    $pdo->exec('ALTER TABLE permission_audit_log MODIFY target_userID VARCHAR(62) NULL');
}

$pdo->beginTransaction();

$stmt = $pdo->prepare(
    'UPDATE permission
     SET path = ?,
         fonts = ?,
         category = ?,
         link = ?,
         is_active = 1,
         updated_at = NOW()
     WHERE permission_key = ?'
);
$stmt->execute([
    'administration/audit/permissionauditlog.php',
    'solar:clipboard-check-linear',
    'Administration',
    'Permission Audit Log',
    'permission.audit.log',
]);

$stmt = $pdo->prepare('SELECT permID FROM permission WHERE permission_key = ? LIMIT 1');
$stmt->execute(['permission.audit.log']);
$permId = (int) $stmt->fetchColumn();

if ($permId <= 0) {
    $stmt = $pdo->prepare(
        'INSERT INTO permission (category, link, description, path, fonts, permission_key, guard_name, sort_order, is_active, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())'
    );
    $stmt->execute([
        'Administration',
        'Permission Audit Log',
        'Review permission and role changes.',
        'administration/audit/permissionauditlog.php',
        'solar:clipboard-check-linear',
        'permission.audit.log',
        'web',
        50,
    ]);
    $permId = (int) $pdo->lastInsertId();
}

$roles = $pdo->query(
    "SELECT roleID
     FROM role
     WHERE LOWER(roleName) IN ('admin', 'superadmin', 'developer', 'devops')"
)->fetchAll(PDO::FETCH_COLUMN);

$insert = $pdo->prepare('INSERT IGNORE INTO roleperm (roleID, permID, created_at) VALUES (?, ?, NOW())');

foreach ($roles as $roleId) {
    $insert->execute([(int) $roleId, $permId]);
}

if ($pdo->inTransaction()) {
    $pdo->commit();
}

echo 'Registered Permission Audit Log permission #' . $permId . ' for ' . count($roles) . ' role(s).' . PHP_EOL;
