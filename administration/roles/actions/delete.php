<?php

declare(strict_types=1);

require_once __DIR__ . '/../role_functions.php';

require_auth();

if (!hasPermission($pdo, (string) current_staff_id(), 'administration.create_role')) {
    json_response(['status' => 'error', 'message' => 'You do not have permission to manage roles.'], 403);
}

verify_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

$deleted = roles_delete($pdo, (int) ($_POST['roleID'] ?? 0));

json_response([
    'status' => $deleted ? 'success' : 'error',
    'message' => $deleted ? 'Role deleted successfully.' : 'Choose a valid role.',
    'page' => 'administration/roles/createrole.php',
    'refresh' => $deleted,
    'csrf' => csrf_token(),
], $deleted ? 200 : 422);
