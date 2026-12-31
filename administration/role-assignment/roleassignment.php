<?php

declare(strict_types=1);

require_once __DIR__ . '/../roles/role_functions.php';

// Assign roles to staff.
guarded_page_start($pdo, 'administration.role_assignment');

$staffList = admin_staff_options($pdo);
$roles = admin_roles($pdo);
$assignmentMap = role_assignment_get_map($pdo);

admin_header('Role Assignment', 'administration.role_assignment');
?>
<div class="admin-grid two">
    <section class="admin-card" id="roleAssignmentForm">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Assign Roles</h2>
            <form method="post" action="<?= e(app_url('administration/role-assignment/actions/sync.php')) ?>" class="admin-grid">
                <?= csrf_field() ?>
                <div>
                    <label class="admin-label" for="staffID">Staff</label>
                    <select class="admin-select" id="staffID" name="staffID" required>
                        <option value="">Choose staff</option>
                        <?php foreach ($staffList as $staff) : ?>
                            <option value="<?= e($staff['staffID']) ?>"><?= e($staff['staffname'] ?: $staff['username']) ?> (<?= e($staff['staffID']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="admin-label">Roles</label>
                    <div class="admin-card" style="box-shadow:none;">
                        <div class="admin-card-body" style="display:grid;gap:10px;max-height:360px;overflow:auto;">
                            <?php foreach ($roles as $role) : ?>
                                <label style="display:flex;align-items:center;gap:10px;font-weight:700;">
                                    <input type="checkbox" name="roles[]" value="<?= e((string) $role['roleID']) ?>">
                                    <span><?= e($role['roleName']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <button class="admin-btn" type="submit">Save Assignment</button>
            </form>
        </div>
    </section>

    <section class="admin-card">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Staff Role Matrix</h2>
            <div style="overflow:auto;">
                <table class="admin-table">
                    <thead><tr><th>Staff</th><th>Status</th><th>Roles</th><th style="text-align:right;">Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($staffList as $staff) : ?>
                        <?php $userRoles = $assignmentMap[(string) $staff['staffID']] ?? []; ?>
                        <tr>
                            <td><strong><?= e($staff['staffname'] ?: $staff['username']) ?></strong><br><span style="color:#64748b;"><?= e($staff['staffID']) ?></span></td>
                            <td><?= e($staff['status']) ?></td>
                            <td>
                                <?php if ($userRoles) : ?>
                                    <?php foreach ($userRoles as $role) : ?><span class="admin-badge" style="margin:2px;"><?= e($role['roleName']) ?></span><?php endforeach; ?>
                                <?php else : ?>
                                    <span style="color:#64748b;">No role assigned</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <button
                                    class="admin-btn secondary"
                                    type="button"
                                    data-edit-role-assignment
                                    data-staff="<?= e($staff['staffID']) ?>"
                                    data-roles="<?= e(implode(',', array_column($userRoles, 'roleID'))) ?>"
                                >Edit</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>
<script src="<?= e(app_url('administration/role-assignment/js/role-assignment.js')) ?>?v=<?= e((string) filemtime(__DIR__ . '/js/role-assignment.js')) ?>"></script>
<?php admin_footer(); ?>
