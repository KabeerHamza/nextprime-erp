<?php

declare(strict_types=1);

// Settings come from config.php in the project root (see config.example.php). It is not committed.
$appConfig = is_file(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : null;
if (!is_array($appConfig) || strlen($appConfig['settings_key'] ?? '') < 32) {
    http_response_code(500);
    exit('Setup is not finished: copy config.example.php to config.php and fill in every value.');
}
defined('APP_SETTINGS_KEY') || define('APP_SETTINGS_KEY', $appConfig['settings_key']);

$host = $appConfig['db_host'];
$user = $appConfig['db_user'];
$password = $appConfig['db_password'];
$dbname = $appConfig['db_name'];
unset($appConfig);

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('Unable to connect to the database.');
}
