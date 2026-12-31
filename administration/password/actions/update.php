<?php

declare(strict_types=1);

require_once __DIR__ . '/../passwordreset_functions.php';

require_auth();

if (!hasPermission($pdo, (string) current_staff_id(), 'password.reset')) {
    json_response(['status' => 'error', 'message' => 'You do not have permission to change passwords.'], 403);
}

verify_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

$result = password_reset_update($pdo, $_POST, (string) current_staff_id());

json_response([
    'status' => $result['ok'] ? 'success' : 'error',
    'message' => $result['message'],
    'page' => 'administration/password/passwordreset.php',
    'refresh' => false,
    'csrf' => csrf_token(),
], $result['ok'] ? 200 : 422);
