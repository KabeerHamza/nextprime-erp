<?php

declare(strict_types=1);

require_once __DIR__ . '/../settings_functions.php';

require_auth();

if (!hasPermission($pdo, (string) current_staff_id(), 'settings')) {
    json_response(['status' => 'error', 'message' => 'You do not have permission to manage system settings.'], 403);
}

verify_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

$result = save_settings_group(
    $pdo,
    (string) ($_POST['setting_group'] ?? ''),
    is_array($_POST['settings'] ?? null) ? $_POST['settings'] : []
);

json_response([
    'status' => $result['ok'] ? 'success' : 'error',
    'message' => $result['message'],
    'page' => 'administration/settings/settings.php',
    'refresh' => false,
    'csrf' => csrf_token(),
], $result['ok'] ? 200 : 422);
