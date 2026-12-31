<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

require_auth();

$pageTitle = APP_NAME . ' | Dashboard';

$staticPagePermissions = [
    'administration/roles/createrole.php' => 'administration.create_role',
    'administration/permissions/createpermission.php' => 'administration.create_permission',
    'administration/role-assignment/roleassignment.php' => 'administration.role_assignment',
    'administration/delegated-permissions/delegatepermission.php' => 'administration.delegate_permission',
    'administration/audit/permissionauditlog.php' => 'permission.audit.log',
];

/** Home page: the NextPrime dashboard (dashboard/home.php), replacing the TailAdmin demo from build/landingPage.php. */
function landing_home_html(PDO $pdo): string
{
    ob_start();
    require __DIR__ . '/dashboard/home.php';
    return (string) ob_get_clean();
}

function landing_normalize_page(string $page): string
{
    $page = trim(str_replace('\\', '/', $page));

    if ($page === '' || $page === '__home' || $page === 'landingPage.php') {
        return '__home';
    }

    return normalize_menu_path($page);
}

function landing_file_for_page(string $page): ?string
{
    if ($page === '__home' || $page === '#') {
        return null;
    }

    $root = realpath(__DIR__);
    $page = ltrim($page, '/');
    $candidates = [$page];

    if (!str_contains($page, '/')) {
        foreach (['pages', 'administration', 'sales', 'inventory', 'customer', 'expenditure', 'payments', 'products', 'report', 'staff', 'supplier', 'roles', 'permissions'] as $dir) {
            $candidates[] = $dir . '/' . $page;
        }
    }

    $file = false;

    foreach ($candidates as $candidate) {
        $resolved = realpath(__DIR__ . '/' . $candidate);

        if ($resolved !== false && is_file($resolved)) {
            $file = $resolved;
            break;
        }
    }

    if ($root === false || $file === false || !str_starts_with($file, $root) || !is_file($file)) {
        return null;
    }

    return $file;
}

function landing_permission_for_page(PDO $pdo, string $page, array $staticPermissions): ?string
{
    if (isset($staticPermissions[$page])) {
        return $staticPermissions[$page];
    }

    $stmt = $pdo->prepare(
        'SELECT permission_key
         FROM permission
         WHERE path = ?
         AND is_active = 1
         LIMIT 1'
    );
    $stmt->execute([$page]);
    $permission = $stmt->fetchColumn();

    return $permission === false ? null : (string) $permission;
}

function landing_title_for_page(PDO $pdo, string $page): string
{
    $stmt = $pdo->prepare(
        'SELECT link
         FROM permission
         WHERE path = ?
         AND is_active = 1
         LIMIT 1'
    );
    $stmt->execute([$page]);
    $title = $stmt->fetchColumn();

    if ($title !== false && trim((string) $title) !== '') {
        return (string) $title;
    }

    return ucwords(str_replace(['_', '-'], ' ', pathinfo($page, PATHINFO_FILENAME)));
}

function landing_user_can_open(PDO $pdo, string $page, array $staticPermissions): bool
{
    if ($page === '__home') {
        return true;
    }

    $staffId = current_staff_id();

    if ($staffId === null) {
        return false;
    }

    if (isset($staticPermissions[$page])) {
        return hasPermission($pdo, $staffId, $staticPermissions[$page]);
    }

    $stmt = $pdo->prepare(
        'SELECT permission_key
         FROM permission
         WHERE path = ?
         AND is_active = 1'
    );
    $stmt->execute([$page]);

    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $permission) {
        if (hasPermission($pdo, $staffId, (string) $permission)) {
            return true;
        }
    }

    return false;
}

function landing_render_page(PDO $pdo, string $page, array $staticPermissions): string
{
    if ($page === '__home') {
        return landing_home_html($pdo);
    }

    if (!landing_user_can_open($pdo, $page, $staticPermissions)) {
        http_response_code(403);
        return '<div class="p-4 md:p-6"><div class="rounded-xl border border-error-200 bg-error-50 p-4 text-error-700">You do not have permission to open that page.</div></div>';
    }

    $file = landing_file_for_page($page);

    if ($file === null) {
        return blank_workspace(landing_title_for_page($pdo, $page), $page);
    }

    $_SESSION['landing_page'] = $page;
    define('LANDING_FRONT_CONTROLLER', true);

    ob_start();
    require $file;
    return (string) ob_get_clean();
}

$requestedPage = landing_normalize_page((string) ($_GET['landing_page'] ?? $_POST['landing_page'] ?? $_SESSION['landing_page'] ?? '__home'));

if (is_ajax_request()) {
    $html = landing_render_page($pdo, $requestedPage, $staticPagePermissions);

    json_response([
        'status' => http_response_code() >= 400 ? 'error' : 'success',
        'page' => $requestedPage,
        'html' => $html,
        'csrf' => csrf_token(),
        'message' => http_response_code() >= 400 ? 'Unable to load the requested page.' : '',
    ], http_response_code() >= 400 ? http_response_code() : 200);
}

$initialContent = landing_render_page($pdo, $requestedPage, $staticPagePermissions);

require __DIR__ . '/components/header.php';
require __DIR__ . '/components/sidemenu.php';
?>
<div class="app-content-shell relative flex flex-1 flex-col overflow-x-hidden overflow-y-auto">
    <?php require __DIR__ . '/components/topnav.php'; ?>
    <main>
        <div id="main-content" class="cont"><?= $initialContent ?></div>
    </main>
<?php require __DIR__ . '/components/footer.php'; ?>
