<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/functions.php';

require_auth();

if (!hasPermission($pdo, (string) current_staff_id(), 'permission.audit.log')) {
    http_response_code(403);
    exit('You do not have permission to export the audit log.');
}

define('AUDIT_EXPORT', true);
require __DIR__ . '/../permissionauditlog.php';
