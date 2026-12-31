<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/rbac.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf_token(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }

    $posted = (string) ($_POST['csrf_token'] ?? '');
    $session = (string) ($_SESSION['csrf_token'] ?? '');

    if ($posted === '' || $session === '' || !hash_equals($session, $posted)) {
        http_response_code(419);

        if (
            ($_POST['ajax'] ?? $_GET['ajax'] ?? '') === '1'
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        ) {
            header('Content-Type: application/json');
            echo json_encode([
                'status' => 'error',
                'message' => 'Your form session expired. Refresh the page and try again.',
                'csrf' => csrf_token(),
            ]);
            exit;
        }

        exit('CSRF token mismatch.');
    }
}

function require_auth(): void
{
    require_login(app_url('sessionExpired.php'));
}

function auth_user(PDO $pdo): array
{
    return current_staff($pdo);
}
