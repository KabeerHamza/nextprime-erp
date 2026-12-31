<?php

declare(strict_types=1);

require_once __DIR__ . '/permission_functions.php';

// Create and manage permissions.
$permissions = permissions_get_all($pdo);
$categories = permissions_get_categories($pdo);
$iconOptions = permissions_icon_options($pdo);

admin_header('Create Permission', 'administration.create_permission');
?>
<div class="admin-grid two">
    <section class="admin-card" id="permissionForm">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Permission Form</h2>
            <form method="post" action="<?= e(app_url('administration/permissions/actions/save.php')) ?>" class="admin-grid">
                <?= csrf_field() ?>
                <input type="hidden" id="permID" name="permID" value="">
                <div>
                    <label class="admin-label" for="link">Label</label>
                    <input class="admin-input" id="link" name="link" required>
                </div>
                <div>
                    <label class="admin-label" for="permission_key">Permission key</label>
                    <input class="admin-input" id="permission_key" name="permission_key" placeholder="administration.example" required>
                </div>
                <div>
                    <label class="admin-label" for="category">Category</label>
                    <input class="admin-input" id="category" name="category" list="categoryList" value="Administration">
                    <datalist id="categoryList">
                        <?php foreach ($categories as $category) : ?><option value="<?= e($category) ?>"></option><?php endforeach; ?>
                    </datalist>
                </div>
                <div>
                    <label class="admin-label" for="path">Path</label>
                    <input class="admin-input" id="path" name="path" value="#">
                </div>
                <div>
                    <label class="admin-label" for="fonts">Category icon key</label>
                    <select class="admin-select" id="fonts" name="fonts">
                        <?php foreach ($iconOptions as $icon) : ?><option value="<?= e($icon) ?>"><?= e($icon) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                    <div>
                        <label class="admin-label" for="guard_name">Guard</label>
                        <input class="admin-input" id="guard_name" name="guard_name" value="web">
                    </div>
                    <div>
                        <label class="admin-label" for="sort_order">Sort order</label>
                        <input class="admin-input" id="sort_order" name="sort_order" type="number" value="0">
                    </div>
                </div>
                <div>
                    <label class="admin-label" for="description">Description</label>
                    <textarea class="admin-textarea" id="description" name="description" rows="3"></textarea>
                </div>
                <label style="display:flex;align-items:center;gap:8px;font-weight:700;"><input id="is_active" type="checkbox" name="is_active" checked> Active</label>
                <button class="admin-btn" type="submit">Save Permission</button>
            </form>
        </div>
    </section>

    <section class="admin-card">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">All Permissions</h2>
            <div style="overflow:auto;max-height:720px;">
                <table class="admin-table">
                    <thead><tr><th>Permission</th><th>Category</th><th>Status</th><th style="text-align:right;">Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($permissions as $permission) : ?>
                        <tr>
                            <td><strong><?= e($permission['link']) ?></strong><br><span style="color:#64748b;"><?= e($permission['permission_key']) ?></span><br><span style="color:#64748b;"><?= e($permission['path']) ?></span></td>
                            <td><?= e($permission['category']) ?></td>
                            <td><span class="admin-badge"><?= ((int) $permission['is_active'] === 1) ? 'Active' : 'Inactive' ?></span></td>
                            <td style="text-align:right;">
                                <button class="admin-btn secondary edit-permission" type="button"
                                    data-id="<?= e((string) $permission['permID']) ?>"
                                    data-link="<?= e($permission['link']) ?>"
                                    data-key="<?= e($permission['permission_key']) ?>"
                                    data-category="<?= e($permission['category']) ?>"
                                    data-path="<?= e($permission['path']) ?>"
                                    data-fonts="<?= e($permission['fonts']) ?>"
                                    data-guard="<?= e($permission['guard_name']) ?>"
                                    data-sort="<?= e((string) $permission['sort_order']) ?>"
                                    data-active="<?= e((string) $permission['is_active']) ?>"
                                    data-description="<?= e($permission['description'] ?? '') ?>">Edit</button>
                                <form method="post" action="<?= e(app_url('administration/permissions/actions/delete.php')) ?>" style="display:inline;" onsubmit="return confirm('Delete this permission?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="permID" value="<?= e((string) $permission['permID']) ?>">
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
<script src="<?= e(app_url('administration/permissions/js/permissions.js')) ?>?v=<?= e((string) filemtime(__DIR__ . '/js/permissions.js')) ?>"></script>
<?php admin_footer(); ?>
