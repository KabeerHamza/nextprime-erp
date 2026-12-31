<?php

declare(strict_types=1);

require_once __DIR__ . '/../permission_functions.php';

require_auth();

if (!hasPermission($pdo, (string) current_staff_id(), 'administration.create_permission')) {
    json_response(['status' => 'error', 'message' => 'You do not have permission to manage permissions.'], 403);
}

verify_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

$deleted = permissions_delete($pdo, (int) ($_POST['permID'] ?? 0));

json_response([
    'status' => $deleted ? 'success' : 'error',
    'message' => $deleted ? 'Permission deleted successfully.' : 'Choose a valid permission.',
    'page' => 'administration/permissions/createpermission.php',
    'refresh' => $deleted,
    'csrf' => csrf_token(),
], $deleted ? 200 : 422);
