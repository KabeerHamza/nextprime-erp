<?php

declare(strict_types=1);

require_once __DIR__ . '/../../permissions/permission_functions.php';

require_auth();

if (!hasPermission($pdo, (string) current_staff_id(), 'administration.delegate_permission')) {
    json_response(['status' => 'error', 'message' => 'You do not have permission to manage delegated permissions.'], 403);
}

verify_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

$deleted = delegated_permissions_delete_temporary($pdo, (int) ($_POST['id'] ?? 0));

json_response([
    'status' => $deleted ? 'success' : 'error',
    'message' => $deleted ? 'Delegated permission rule deleted.' : 'The delegated permission rule was not found.',
    'page' => 'administration/delegated-permissions/delegatepermission.php',
    'refresh' => $deleted,
    'csrf' => csrf_token(),
], $deleted ? 200 : 404);
