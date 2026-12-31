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

$result = delegated_permissions_save_temporary($pdo, $_POST);

json_response([
    'status' => $result['ok'] ? 'success' : 'error',
    'message' => $result['message'],
    'page' => 'administration/delegated-permissions/delegatepermission.php',
    'refresh' => $result['ok'],
    'csrf' => csrf_token(),
], $result['ok'] ? 200 : 422);
