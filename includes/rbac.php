<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
         AND table_name = ?'
    );
    $stmt->execute([$table]);

    return (int) $stmt->fetchColumn() > 0;
}

function current_staff_id(): ?string
{
    foreach (['userID', 'staffID', 'id'] as $key) {
        if (!empty($_SESSION[$key])) {
            return (string) $_SESSION[$key];
        }
    }

    return null;
}

function session_timeout_seconds(): int
{
    return 30 * 60;
}

function session_is_expired(): bool
{
    if (current_staff_id() === null) {
        return false;
    }

    $lastActivity = $_SESSION['LAST_ACTIVITY'] ?? null;

    if (!is_numeric($lastActivity)) {
        return false;
    }

    return (time() - (int) $lastActivity) > session_timeout_seconds();
}

function destroy_current_session(): void
{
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
}

function touch_session_activity(): void
{
    $_SESSION['LAST_ACTIVITY'] = time();
}

function require_login(string $expiredUrl = '../sessionExpired.php'): void
{
    if (current_staff_id() !== null && !session_is_expired()) {
        touch_session_activity();
        return;
    }

    if (PHP_SAPI === 'cli') {
        return;
    }

    if (session_is_expired()) {
        destroy_current_session();
    }

    $isAjax = ($_POST['ajax'] ?? $_GET['ajax'] ?? '') === '1'
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

    if ($isAjax) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => 'Your session has expired. Please sign in again.',
            'redirect' => $expiredUrl,
        ]);
        exit;
    }

    header('Location: ' . $expiredUrl);
    exit;
}

function current_staff(PDO $pdo): array
{
    $userId = current_staff_id();

    if ($userId === null) {
        return [];
    }

    if (table_exists($pdo, 'users')) {
        $stmt = $pdo->prepare(
            'SELECT userID, fullname AS staffname, email AS username, status
             FROM users
             WHERE userID = ?
             LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if ($row) {
            return $row;
        }
    }

    if (table_exists($pdo, 'staff')) {
        $stmt = $pdo->prepare('SELECT * FROM staff WHERE staffID = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return $row ?: [];
    }

    return [];
}

function slug_permission_key(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9_\.]+/', '.', $value) ?? '';
    $value = preg_replace('/\.+/', '.', $value) ?? '';

    return trim($value, '.');
}

function permission_id(PDO $pdo, string $permissionKey): ?int
{
    $stmt = $pdo->prepare(
        'SELECT permID
         FROM permission
         WHERE permission_key = ?
         AND is_active = 1
         LIMIT 1'
    );
    $stmt->execute([$permissionKey]);
    $permId = $stmt->fetchColumn();

    return $permId === false ? null : (int) $permId;
}

function hasPermission(PDO $pdo, int|string $userId, string $permissionKey): bool
{
    $permId = permission_id($pdo, $permissionKey);

    if ($permId === null) {
        return false;
    }

    $revoked = $pdo->prepare(
        "SELECT COUNT(*)
         FROM user_specific_permission
         WHERE userID = ?
         AND permID = ?
         AND action = 'revoke'"
    );
    $revoked->execute([$userId, $permId]);

    if ((int) $revoked->fetchColumn() > 0) {
        return false;
    }

    $rolePermission = $pdo->prepare(
        'SELECT COUNT(*)
         FROM roleperm rp
         INNER JOIN userrole ur ON ur.roleID = rp.roleID
         WHERE ur.userID = ?
         AND rp.permID = ?'
    );
    $rolePermission->execute([$userId, $permId]);

    if ((int) $rolePermission->fetchColumn() > 0) {
        return true;
    }

    $grant = $pdo->prepare(
        "SELECT COUNT(*)
         FROM user_specific_permission
         WHERE userID = ?
         AND permID = ?
         AND action = 'grant'"
    );
    $grant->execute([$userId, $permId]);

    if ((int) $grant->fetchColumn() > 0) {
        return true;
    }

    $delegated = $pdo->prepare(
        'SELECT COUNT(*)
         FROM delegated_permissions
         WHERE userID = ?
         AND permID = ?
         AND (expiry_date IS NULL OR expiry_date >= NOW())'
    );
    $delegated->execute([$userId, $permId]);

    return (int) $delegated->fetchColumn() > 0;
}

function has_any_permission(PDO $pdo, int|string $userId, array $permissionKeys): bool
{
    foreach ($permissionKeys as $permissionKey) {
        if (hasPermission($pdo, $userId, (string) $permissionKey)) {
            return true;
        }
    }

    return false;
}

function abort_unless_allowed(PDO $pdo, array $permissionKeys): void
{
    $userId = current_staff_id();

    if ($userId === null || !has_any_permission($pdo, $userId, $permissionKeys)) {
        http_response_code(403);
        exit('403 Forbidden');
    }
}

function log_permission_audit(
    PDO $pdo,
    string $action,
    int|string|null $targetUserId = null,
    ?int $roleId = null,
    ?int $permId = null,
    ?string $details = null
): void {
    if (!table_exists($pdo, 'permission_audit_log')) {
        return;
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO permission_audit_log (actor_userID, target_userID, roleID, permID, action, details, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            current_staff_id(),
            $targetUserId !== null ? (string) $targetUserId : null,
            $roleId,
            $permId,
            $action,
            $details,
        ]);
    } catch (Throwable $e) {
        error_log('Unable to write permission audit log: ' . $e->getMessage());
    }
}

function effective_permissions(PDO $pdo, int|string $userId): array
{
    $sql = "
        SELECT DISTINCT p.*
        FROM permission p
        INNER JOIN roleperm rp ON rp.permID = p.permID
        INNER JOIN userrole ur ON ur.roleID = rp.roleID
        WHERE ur.userID = :user_role
        AND p.is_active = 1
        AND NOT EXISTS (
            SELECT 1
            FROM user_specific_permission usp_revoke
            WHERE usp_revoke.userID = :user_revoke_role
            AND usp_revoke.permID = p.permID
            AND usp_revoke.action = 'revoke'
        )

        UNION

        SELECT DISTINCT p.*
        FROM permission p
        INNER JOIN user_specific_permission usp ON usp.permID = p.permID
        WHERE usp.userID = :user_grant
        AND usp.action = 'grant'
        AND p.is_active = 1
        AND NOT EXISTS (
            SELECT 1
            FROM user_specific_permission usp_revoke
            WHERE usp_revoke.userID = :user_revoke_grant
            AND usp_revoke.permID = p.permID
            AND usp_revoke.action = 'revoke'
        )

        UNION

        SELECT DISTINCT p.*
        FROM permission p
        INNER JOIN delegated_permissions dp ON dp.permID = p.permID
        WHERE dp.userID = :user_delegated
        AND p.is_active = 1
        AND (dp.expiry_date IS NULL OR dp.expiry_date >= NOW())
        AND NOT EXISTS (
            SELECT 1
            FROM user_specific_permission usp_revoke
            WHERE usp_revoke.userID = :user_revoke_delegated
            AND usp_revoke.permID = p.permID
            AND usp_revoke.action = 'revoke'
        )
        ORDER BY sort_order, category, link
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'user_role' => $userId,
        'user_revoke_role' => $userId,
        'user_grant' => $userId,
        'user_revoke_grant' => $userId,
        'user_delegated' => $userId,
        'user_revoke_delegated' => $userId,
    ]);

    return $stmt->fetchAll();
}

function sidebar_permission_groups(PDO $pdo, int|string $userId): array
{
    $cacheKey = 'permission_menu_' . (string) $userId;

    if (isset($_SESSION[$cacheKey]) && is_array($_SESSION[$cacheKey])) {
        return $_SESSION[$cacheKey];
    }

    $groups = [];

    foreach (effective_permissions($pdo, $userId) as $permission) {
        // Action permissions (path '#', e.g. sales.invoices.post) are checked in code, never shown as links.
        $path = trim((string) ($permission['path'] ?? ''));
        if ($path === '' || $path === '#') {
            continue;
        }

        $category = $permission['category'] ?: 'General';

        if (!isset($groups[$category])) {
            $groups[$category] = [
                'category' => $category,
                'fonts' => $permission['fonts'] ?: 'ti ti-circle',
                'permissions' => [],
            ];
        }

        $groups[$category]['permissions'][] = $permission;
    }

    $_SESSION[$cacheKey] = $groups;

    return $groups;
}

function clear_permission_menu_cache(?int $userId = null): void
{
    if ($userId !== null) {
        unset($_SESSION['permission_menu_' . (string) $userId]);
        return;
    }

    foreach (array_keys($_SESSION) as $key) {
        if (str_starts_with((string) $key, 'permission_menu_')) {
            unset($_SESSION[$key]);
        }
    }
}

function normalize_menu_path(string $path): string
{
    $path = trim($path);

    if ($path === '' || $path === '#') {
        return '#';
    }

    if (preg_match('/^(https?:|mailto:|tel:|javascript:)/i', $path)) {
        return '#';
    }

    $path = ltrim($path, '/');

    return match ($path) {
        'roles/index.php',
        'administration/createrole.php' => 'administration/roles/createrole.php',
        'permissions/index.php',
        'administration/createpermission.php' => 'administration/permissions/createpermission.php',
        'administration/roleassignment.php' => 'administration/role-assignment/roleassignment.php',
        'administration/delegatepermission.php' => 'administration/delegated-permissions/delegatepermission.php',
        'administration/permissionauditlog.php' => 'administration/audit/permissionauditlog.php',
        'administration/settings/settings_admin.php' => 'administration/settings/settings.php',
        'addcustomer.php',
        'listcustomers.php',
        'customer/addcustomer.php',
        'customer/settings/addcustomer.php',
        'customer/settings/settings.php' => 'customer/addcustomer/addcustomer.php',
        'settransactionlimit.php',
        'customer/settransactionlimit.php' => 'customer/settransactionlimit/settransactionlimit.php',
        'addpayment.php',
        'payments/addpayment.php' => 'payments/addpayment/addpayment.php',
        'ownInvoice.php',
        'owninvoice.php',
        'own_invoice.php' => 'own_issue_invoice/owner_issue_invoice.php',
        'addmanufacturer.php',
        'inventory/addmanufacturer.php' => 'inventory/add_product_group/add_product_group.php',
        'addproducts.php',
        'inventory/addproducts.php' => 'inventory/add_product/add_product.php',
        'inventory/add_supply.php' => 'inventory/add_supply/add_supply.php',
        'inventory/supply_logs.php',
        'addsupplylogs.php' => 'inventory/supply_logs/supply_logs.php',
        'stockledger.php' => 'inventory/stock_ledger/stock_ledger.php',
        'customstockledger.php' => 'inventory/stock_ledger/custom_stock_ledger.php',
        'updateproductprices.php' => 'inventory/update_product_prices/update_product_prices.php',
        'viewstock.php',
        'viewstock_updated.php' => 'inventory/view_stock/view_stock.php',
        'updateInventory.php',
        'updateinventory.php',
        'inventory/updateInventory.php',
        'inventory/updateinventory.php' => 'inventory/reconcile_quantity/reconcile_quantity.php',
        default => $path,
    };
}

function sidebar_iconify_icon(string $iconName): string
{
    $iconName = trim($iconName) !== '' ? trim($iconName) : 'solar:widget-linear';

    $legacyMap = [
        'ti ti-users-group' => 'solar:users-group-rounded-linear',
        'ti ti-lock' => 'solar:lock-keyhole-linear',
        'ti ti-shield-check' => 'solar:shield-check-linear',
        'ti ti-circle' => 'solar:record-circle-linear',
        'ti ti-layout-dashboard' => 'solar:widget-5-linear',
    ];

    if (isset($legacyMap[$iconName])) {
        $iconName = $legacyMap[$iconName];
    }

    if (!str_contains($iconName, ':')) {
        $iconName = 'solar:record-circle-linear';
    }

    return '<iconify-icon icon="' . e($iconName) . '" class="text-xl shrink-0"></iconify-icon>';
}

function staff_sidebar_profile(PDO $pdo, int|string $userId): array
{
    $staff = current_staff($pdo);

    if (!$staff && table_exists($pdo, 'staff')) {
        $stmt = $pdo->prepare('SELECT * FROM staff WHERE staffID = ? LIMIT 1');
        $stmt->execute([(string) $userId]);
        $staff = $stmt->fetch() ?: [];
    }

    $roleStmt = $pdo->prepare(
        'SELECT r.roleName
         FROM userrole ur
         INNER JOIN role r ON r.roleID = ur.roleID
         WHERE ur.userID = ?
         ORDER BY r.roleID
         LIMIT 1'
    );
    $roleStmt->execute([(string) $userId]);

    return [
        'name' => (string) ($staff['staffname'] ?? $staff['fullname'] ?? $staff['username'] ?? $userId),
        'role' => (string) ($roleStmt->fetchColumn() ?: $staff['rank'] ?? 'Staff'),
    ];
}

function render_sidebar_profile_card(int|string $userId): void
{
    global $pdo, $sidebarBase;

    if (!$pdo instanceof PDO) {
        return;
    }

    $profile = staff_sidebar_profile($pdo, $userId);
    $base = isset($sidebarBase) ? trim((string) $sidebarBase, '/') : '';
    $prefix = $base !== '' ? $base . '/' : '';
    $avatar = $prefix . 'build/src/images/user/owner.jpg';
    $logout = $prefix . 'auth/logout.php';

    echo '<div :class="sidebarToggle ? \'lg:hidden\' : \'\'" class="staff-profile-card">';
    echo '<img class="staff-profile-avatar" src="' . e($avatar) . '" alt="' . e($profile['name']) . '" />';
    echo '<div class="staff-profile-copy">';
    echo '<p class="staff-profile-name">' . e($profile['name']) . '</p>';
    echo '<p class="staff-profile-role">' . e($profile['role']) . '</p>';
    echo '</div>';
    echo '<a href="' . e($logout) . '" class="staff-profile-power" aria-label="Logout">';
    echo '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 4.25v7.25M7.05 7.5a7.35 7.35 0 1 0 9.9 0" stroke="currentColor" stroke-width="1.55" stroke-linecap="round"/></svg>';
    echo '</a>';
    echo '</div>';
}

function getStaffCategory(int|string $id, ?PDO $connection = null): void
{
    global $pdo;

    if ($connection instanceof PDO) {
        $pdo = $connection;
    }

    if (!$pdo instanceof PDO) {
        return;
    }

    $staffId = trim((string) $id);

    if ($staffId === '') {
        return;
    }

    $groups = sidebar_permission_groups($pdo, $staffId);

    echo '<nav x-data="{selected: $persist(\'Dashboard\')}">';
    echo '<div>';
    echo '<h3 class="mb-4 text-xs uppercase leading-[20px] text-gray-400">';
    echo '<span class="menu-group-title" :class="sidebarToggle ? \'lg:hidden\' : \'\'">MENU</span>';
    echo '<svg :class="sidebarToggle ? \'lg:block hidden\' : \'hidden\'" class="mx-auto fill-current menu-group-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">';
    echo '<path fill-rule="evenodd" clip-rule="evenodd" d="M5.99915 10.2451C6.96564 10.2451 7.74915 11.0286 7.74915 11.9951V12.0051C7.74915 12.9716 6.96564 13.7551 5.99915 13.7551C5.03265 13.7551 4.24915 12.9716 4.24915 12.0051V11.9951C4.24915 11.0286 5.03265 10.2451 5.99915 10.2451ZM17.9991 10.2451C18.9656 10.2451 19.7491 11.0286 19.7491 11.9951V12.0051C19.7491 12.9716 18.9656 13.7551 17.9991 13.7551C17.0326 13.7551 16.2491 12.9716 16.2491 12.0051V11.9951C16.2491 11.0286 17.0326 10.2451 17.9991 10.2451ZM13.7491 11.9951C13.7491 11.0286 12.9656 10.2451 11.9991 10.2451C11.0326 10.2451 10.2491 11.0286 10.2491 11.9951V12.0051C10.2491 12.9716 11.0326 13.7551 11.9991 13.7551C12.9656 13.7551 13.7491 12.9716 13.7491 12.0051V11.9951Z" fill="" />';
    echo '</svg>';
    echo '</h3>';
    echo '<ul class="flex flex-col gap-4 mb-6">';

    if (!$groups) {
        echo '<li>';
        echo '<a href="landingPage.php" data-load-page="__home" class="menu-item group menu-item-active">';
        echo '<span class="menu-item-icon-active">' . sidebar_iconify_icon('solar:widget-5-linear') . '</span>';
        echo '<span class="menu-item-text" :class="sidebarToggle ? \'lg:hidden\' : \'\'">Dashboard</span>';
        echo '</a>';
        echo '</li>';
    }

    foreach ($groups as $group) {
        $category = (string) $group['category'];
        $safeKey = slug_permission_key($category);
        $selectedKey = $safeKey !== '' ? $safeKey : 'category';
        $icon = (string) ($group['fonts'] ?: 'solar:widget-linear');

        echo '<li>';
        echo '<a href="#" @click.prevent="selected = (selected === ' . e(json_encode($selectedKey)) . ' ? \'\' : ' . e(json_encode($selectedKey)) . ')" class="menu-item group" :class="selected === ' . e(json_encode($selectedKey)) . ' ? \'menu-item-active\' : \'menu-item-inactive\'">';
        echo '<span :class="selected === ' . e(json_encode($selectedKey)) . ' ? \'menu-item-icon-active\' : \'menu-item-icon-inactive\'">' . sidebar_iconify_icon($icon) . '</span>';
        echo '<span class="menu-item-text" :class="sidebarToggle ? \'lg:hidden\' : \'\'">' . e($category) . '</span>';
        echo '<svg class="menu-item-arrow" :class="[(selected === ' . e(json_encode($selectedKey)) . ') ? \'menu-item-arrow-active\' : \'menu-item-arrow-inactive\', sidebarToggle ? \'lg:hidden\' : \'\' ]" width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">';
        echo '<path d="M4.79175 7.39584L10.0001 12.6042L15.2084 7.39585" stroke="" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />';
        echo '</svg>';
        echo '</a>';
        echo '<div class="overflow-hidden transform translate" :class="selected === ' . e(json_encode($selectedKey)) . ' ? \'block\' : \'hidden\'">';
        echo '<ul :class="sidebarToggle ? \'lg:hidden\' : \'flex\'" class="flex flex-col gap-1 mt-2 menu-dropdown pl-9">';

        foreach ($group['permissions'] as $permission) {
            $path = normalize_menu_path((string) ($permission['path'] ?? ''));

            if ($path === '#') {
                continue;
            }

            echo '<li>';
            echo '<a href="landingPage.php?landing_page=' . e(rawurlencode($path)) . '" data-load-page="' . e($path) . '" class="permission-menu-link menu-dropdown-item group menu-dropdown-item-inactive">';
            echo '<span class="permission-menu-icon" aria-hidden="true"><span></span></span>';
            echo '<span class="permission-menu-text">' . e($permission['link'] ?? 'Open') . '</span>';
            echo '</a>';
            echo '</li>';
        }

        echo '</ul>';
        echo '</div>';
        echo '</li>';
    }

    echo '</ul>';
    echo '</div>';
    echo '</nav>';
}
