<?php

declare(strict_types=1);

require_once __DIR__ . '/role_functions.php';

// Create and manage roles.
$roles = roles_get_all($pdo);
$permissionGroups = roles_get_permission_groups($pdo);
$rolePermissionMap = roles_get_permission_map($pdo);

admin_header('Create Role', 'administration.create_role');
?>
<div class="admin-grid two">
    <section class="admin-card" id="roleForm">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Role Form</h2>
            <form method="post" action="<?= e(app_url('administration/roles/actions/save.php')) ?>" class="admin-grid">
                <?= csrf_field() ?>
                <input type="hidden" id="roleID" name="roleID" value="">
                <div>
                    <label class="admin-label" for="roleName">Role name</label>
                    <input class="admin-input" id="roleName" name="roleName" required>
                </div>
                <div>
                    <label class="admin-label" for="guard_name">Guard</label>
                    <input class="admin-input" id="guard_name" name="guard_name" value="web" required>
                </div>
                <div>
                    <label class="admin-label" for="description">Description</label>
                    <textarea class="admin-textarea" id="description" name="description" rows="4"></textarea>
                </div>
                <button class="admin-btn" type="submit">Save Role</button>
            </form>
        </div>
    </section>

    <section class="admin-card">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">All Roles</h2>
            <div style="overflow:auto;">
                <table class="admin-table">
                    <thead><tr><th>Role</th><th>Guard</th><th>Permissions</th><th>Users</th><th style="text-align:right;">Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($roles as $role) : ?>
                        <tr>
                            <td><strong><?= e($role['rolename']) ?></strong><br><span style="color:#64748b;"><?= e($role['description'] ?: 'No description') ?></span></td>
                            <td><?= e($role['guard_name']) ?></td>
                            <td><span class="admin-badge"><?= e((string) $role['permissions_count']) ?></span></td>
                            <td><?= e((string) $role['users_count']) ?></td>
                            <td style="text-align:right;">
                                <button class="admin-btn secondary edit-role" type="button" data-id="<?= e((string) $role['roleID']) ?>" data-name="<?= e($role['rolename']) ?>" data-guard="<?= e($role['guard_name']) ?>" data-description="<?= e($role['description'] ?? '') ?>">Edit</button>
                                <form method="post" action="<?= e(app_url('administration/roles/actions/delete.php')) ?>" style="display:inline;" onsubmit="return confirm('Delete this role?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="roleID" value="<?= e((string) $role['roleID']) ?>">
                                    <button class="admin-btn danger" type="submit">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<section class="admin-card" style="margin-top:18px;">
    <div class="admin-card-body">
        <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Assign Permissions to Role</h2>
        <form method="post" action="<?= e(app_url('administration/roles/actions/sync-permissions.php')) ?>" class="admin-grid">
            <?= csrf_field() ?>
            <div style="max-width:420px;">
                <label class="admin-label" for="permissionRoleID">Role</label>
                <select class="admin-select" id="permissionRoleID" name="roleID" required>
                    <option value="">Choose role</option>
                    <?php foreach ($roles as $role) : ?>
                        <option value="<?= e((string) $role['roleID']) ?>" data-permissions="<?= e(implode(',', $rolePermissionMap[(int) $role['roleID']] ?? [])) ?>"><?= e($role['rolename']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;">
                <?php foreach ($permissionGroups as $category => $permissions) : ?>
                    <div class="admin-card" style="box-shadow:none;">
                        <div class="admin-card-body">
                            <h3 style="font-size:15px;font-weight:800;margin:0 0 12px;"><?= e((string) $category) ?></h3>
                            <div style="display:grid;gap:9px;max-height:280px;overflow:auto;">
                                <?php foreach ($permissions as $permission) : ?>
                                    <label style="display:flex;align-items:flex-start;gap:9px;font-size:13px;">
                                        <input type="checkbox" name="permissions[]" value="<?= e((string) $permission['permID']) ?>">
                                        <span><strong><?= e($permission['link']) ?></strong><br><span style="color:#64748b;"><?= e($permission['permission_key']) ?></span></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <button class="admin-btn" type="submit">Save Role Permissions</button>
        </form>
    </div>
</section>
<script src="<?= e(app_url('administration/roles/js/roles.js')) ?>?v=<?= e((string) filemtime(__DIR__ . '/js/roles.js')) ?>"></script>
<?php admin_footer(); ?>
