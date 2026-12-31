<?php

declare(strict_types=1);

require_once __DIR__ . '/../../roles/role_functions.php';

require_auth();

if (!hasPermission($pdo, (string) current_staff_id(), 'administration.role_assignment')) {
    json_response(['status' => 'error', 'message' => 'You do not have permission to assign roles.'], 403);
}

verify_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

$result = role_assignment_sync(
    $pdo,
    (string) ($_POST['staffID'] ?? ''),
    is_array($_POST['roles'] ?? null) ? $_POST['roles'] : []
);

json_response([
    'status' => $result['ok'] ? 'success' : 'error',
    'message' => $result['message'],
    'page' => 'administration/role-assignment/roleassignment.php',
    'refresh' => $result['ok'],
    'csrf' => csrf_token(),
], $result['ok'] ? 200 : 422);
