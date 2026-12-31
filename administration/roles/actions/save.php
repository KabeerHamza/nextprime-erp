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

$result = roles_save($pdo, $_POST);

json_response([
    'status' => $result['ok'] ? 'success' : 'error',
    'message' => $result['message'],
    'page' => 'administration/roles/createrole.php',
    'refresh' => $result['ok'],
    'csrf' => csrf_token(),
], $result['ok'] ? 200 : 422);
