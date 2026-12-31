<?php

declare(strict_types=1);

session_start();
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();

$loginUrl = rtrim(dirname((string) dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/nextprime-erp/auth/logout.php'))), '/\\') . '/index.html';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Location: ' . $loginUrl);
exit;
