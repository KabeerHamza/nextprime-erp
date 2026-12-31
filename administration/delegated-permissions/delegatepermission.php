<?php

declare(strict_types=1);

require_once __DIR__ . '/../permissions/permission_functions.php';

// Manage direct and delegated permissions.
guarded_page_start($pdo, 'administration.delegate_permission');

$staffList = admin_staff_options($pdo);
$permissions = admin_permissions($pdo);
$directRows = delegated_permissions_get_direct($pdo);
$delegatedRows = delegated_permissions_get_temporary($pdo);

admin_header('Delegated Permissions', 'administration.delegate_permission');
?>
<div class="admin-grid two">
    <section class="admin-card">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Direct Grant / Revoke</h2>
            <form method="post" action="<?= e(app_url('administration/delegated-permissions/actions/save-direct.php')) ?>" class="admin-grid">
                <?= csrf_field() ?>
                <div>
                    <label class="admin-label">Staff</label>
                    <select class="admin-select" name="staffID" required>
                        <option value="">Choose staff</option>
                        <?php foreach ($staffList as $staff) : ?><option value="<?= e($staff['staffID']) ?>"><?= e($staff['staffname'] ?: $staff['username']) ?> (<?= e($staff['staffID']) ?>)</option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="admin-label">Permission</label>
                    <select class="admin-select" name="permID" required>
                        <option value="">Choose permission</option>
                        <?php foreach ($permissions as $permission) : ?><option value="<?= e((string) $permission['permID']) ?>"><?= e($permission['category'] . ' - ' . $permission['link']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="admin-label">Action</label>
                    <select class="admin-select" name="permission_action">
                        <option value="grant">Grant</option>
                        <option value="revoke">Revoke</option>
                    </select>
                </div>
                <button class="admin-btn" type="submit">Save Direct Rule</button>
            </form>
        </div>
    </section>

    <section class="admin-card">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Temporary Delegation</h2>
            <form method="post" action="<?= e(app_url('administration/delegated-permissions/actions/save-delegation.php')) ?>" class="admin-grid">
                <?= csrf_field() ?>
                <div>
                    <label class="admin-label">Staff</label>
                    <select class="admin-select" name="staffID" required>
                        <option value="">Choose staff</option>
                        <?php foreach ($staffList as $staff) : ?><option value="<?= e($staff['staffID']) ?>"><?= e($staff['staffname'] ?: $staff['username']) ?> (<?= e($staff['staffID']) ?>)</option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="admin-label">Permission</label>
                    <select class="admin-select" name="permID" required>
                        <option value="">Choose permission</option>
                        <?php foreach ($permissions as $permission) : ?><option value="<?= e((string) $permission['permID']) ?>"><?= e($permission['category'] . ' - ' . $permission['link']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="admin-label">Expiry date</label>
                    <input class="admin-input" type="datetime-local" name="expiry_date">
                </div>
                <button class="admin-btn" type="submit">Delegate Permission</button>
            </form>
        </div>
    </section>
</div>

<div class="admin-grid" style="margin-top:18px;">
    <section class="admin-card">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Direct Rules</h2>
            <div style="overflow:auto;">
                <table class="admin-table">
                    <thead><tr><th>Staff</th><th>Permission</th><th>Action</th><th style="text-align:right;">Remove</th></tr></thead>
                    <tbody>
                    <?php if ($directRows === []) : ?>
                        <tr><td colspan="4" style="text-align:center;color:#64748b;">No direct permission rules.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($directRows as $row) : ?>
                        <tr>
                            <td><?= e($row['staffname'] ?: $row['userID']) ?></td>
                            <td><strong><?= e($row['link']) ?></strong><br><span style="color:#64748b;"><?= e($row['category']) ?></span></td>
                            <td><span class="admin-badge"><?= e($row['action']) ?></span></td>
                            <td style="text-align:right;">
                                <form method="post" action="<?= e(app_url('administration/delegated-permissions/actions/delete-direct.php')) ?>" onsubmit="return confirm('Delete this direct permission rule?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= e((string) $row['id']) ?>">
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

    <section class="admin-card">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Delegated Rules</h2>
            <div style="overflow:auto;">
                <table class="admin-table">
                    <thead><tr><th>Staff</th><th>Permission</th><th>Delegated By</th><th>Expiry</th><th style="text-align:right;">Remove</th></tr></thead>
                    <tbody>
                    <?php if ($delegatedRows === []) : ?>
                        <tr><td colspan="5" style="text-align:center;color:#64748b;">No delegated permission rules.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($delegatedRows as $row) : ?>
                        <tr>
                            <td><?= e($row['staffname'] ?: $row['userID']) ?></td>
                            <td><strong><?= e($row['link']) ?></strong><br><span style="color:#64748b;"><?= e($row['category']) ?></span></td>
                            <td><?= e($row['delegated_by_name'] ?: $row['delegated_by']) ?></td>
                            <td><?= e($row['expiry_date'] ?: 'No expiry') ?></td>
                            <td style="text-align:right;">
                                <form method="post" action="<?= e(app_url('administration/delegated-permissions/actions/delete-delegation.php')) ?>" onsubmit="return confirm('Delete this delegated permission rule?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= e((string) $row['id']) ?>">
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
<?php admin_footer(); ?>
