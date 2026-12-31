<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$pdo = $GLOBALS['pdo'] ?? $pdo ?? null;

function is_ajax_request(): bool
{
    return ($_POST['ajax'] ?? $_GET['ajax'] ?? '') === '1'
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

function page_fragment(string $title, string $content, ?string $page = null): string
{
    return '<div class="admin-page-wrap">'
        . '<section class="admin-page-hero">'
        . '<div>'
        . '<h2>' . e($title) . '</h2>'
        . '<p><a href="landingPage.php" data-load-page="__home">Home</a><span style="padding:0 8px;">|</span>' . e($title) . '</p>'
        . '</div>'
        . '</section>'
        . $content
        . '</div>';
}

function render_page_or_json(string $title, string $content, ?string $page = null): void
{
    $html = page_fragment($title, $content, $page);

    if (defined('LANDING_AJAX_FRAGMENT')) {
        json_response([
            'status' => 'success',
            'title' => $title,
            'html' => $html,
            'page' => $page,
            'csrf' => csrf_token(),
        ]);
    }

    echo $html;
}

function blank_workspace(string $title, string $page = ''): string
{
    $pathText = $page !== '' ? '<p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Route: <code>' . e($page) . '</code></p>' : '';

    return page_fragment(
        $title,
        '<section class="admin-card min-h-[520px]">
            <div class="admin-card-body">
                <div class="flex min-h-[440px] items-center justify-center rounded-xl border border-dashed border-gray-300 bg-white dark:border-gray-700 dark:bg-white/[0.02]">
                    <div class="text-center">
                        <h3 class="text-xl font-bold text-gray-800 dark:text-white/90">' . e($title) . '</h3>
                        ' . $pathText . '
                    </div>
                </div>
            </div>
        </section>',
        $page
    );
}

function guarded_page_start(PDO $pdo, string $permissionKey = ''): void
{
    require_auth();

    if ($permissionKey !== '' && permission_id($pdo, $permissionKey) !== null) {
        abort_unless_allowed($pdo, [$permissionKey]);
    }
}

function admin_staff_options(PDO $pdo): array
{
    if (!table_exists($pdo, 'staff')) {
        return [];
    }

    return $pdo->query(
        "SELECT staffID, staffname, username, status
         FROM staff
         ORDER BY staffname, staffID"
    )->fetchAll();
}

function admin_roles(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM role ORDER BY roleName')->fetchAll();
}

function admin_permissions(PDO $pdo): array
{
    return $pdo->query(
        'SELECT *
         FROM permission
         WHERE is_active = 1
         ORDER BY category, sort_order, link'
    )->fetchAll();
}

function admin_categories(PDO $pdo): array
{
    return $pdo->query(
        "SELECT DISTINCT category
         FROM permission
         WHERE category IS NOT NULL AND category <> ''
         ORDER BY category"
    )->fetchAll(PDO::FETCH_COLUMN);
}

function module_redirect(string $page, string $status): never
{
    $target = normalize_app_page($page);

    if (defined('LANDING_AJAX_FRAGMENT') || is_ajax_request()) {
        $_SESSION['landing_page'] = $target;
        json_response([
            'status' => 'success',
            'message' => flash_message($status),
            'page' => $target,
            'refresh' => true,
        ]);
    }

    $_SESSION['landing_page'] = $target;
    $_SESSION['landing_flash'] = $status;
    header('Location: ' . app_url('landingPage.php'));
    exit;
}

function normalize_app_page(string $page): string
{
    $page = ltrim($page, '/');

    if (str_contains($page, '/')) {
        return $page;
    }

    $scriptDir = basename(dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
    return $scriptDir . '/' . $page;
}

function flash_message(string $status): string
{
    return match ($status) {
        'created' => 'Record created successfully.',
        'updated' => 'Record updated successfully.',
        'deleted' => 'Record deleted successfully.',
        'permissions_updated' => 'Permissions updated successfully.',
        'booking_created' => 'Booking created successfully.',
        default => 'Action completed successfully.',
    };
}

function admin_redirect(string $page, string $status): never
{
    module_redirect($page, $status);
}

function admin_header(string $title, string $activePermission): void
{
    global $pdo;

    guarded_page_start($pdo, $activePermission);
    verify_csrf_token();

    if (!defined('LANDING_FRONT_CONTROLLER') && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $_SESSION['landing_page'] = normalize_app_page(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
        header('Location: ' . app_url('landingPage.php'));
        exit;
    }

    $GLOBALS['modulePageTitle'] = $title;
    ob_start();
}

function admin_footer(): void
{
    $content = (string) ob_get_clean();
    render_page_or_json((string) ($GLOBALS['modulePageTitle'] ?? 'Administration'), $content, (string) ($_SESSION['landing_page'] ?? null));
}

function sales_header(string $title, string $activePermission): void
{
    admin_header($title, $activePermission);
}

function sales_footer(): void
{
    admin_footer();
}
