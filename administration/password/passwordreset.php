<?php

declare(strict_types=1);

require_once __DIR__ . '/passwordreset_functions.php';

// Reset staff passwords.
guarded_page_start($pdo, 'password.reset');

$currentStaffId = (string) current_staff_id();
$canManageAllPasswords = password_reset_can_manage_all($pdo, $currentStaffId);
$currentStaff = password_reset_staff_row($pdo, $currentStaffId);
$staffList = $canManageAllPasswords ? password_reset_staff_options($pdo) : [];

admin_header('Password Reset', 'password.reset');
?>
<div class="admin-grid <?= $canManageAllPasswords ? 'two' : '' ?>">
    <section class="admin-card" id="passwordresetForm">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;"><?= $canManageAllPasswords ? 'Password Reset' : 'Change My Password' ?></h2>
            <form method="post" action="<?= e(app_url('administration/password/actions/update.php')) ?>" class="admin-grid" id="passwordResetForm">
                <?= csrf_field() ?>
                <?php if ($canManageAllPasswords) : ?>
                    <div>
                        <label class="admin-label" for="staffID">Staff</label>
                        <select class="admin-select" id="staffID" name="staffID" required>
                            <option value="">Choose staff</option>
                            <?php foreach ($staffList as $staff) : ?>
                                <option value="<?= e($staff['staffID']) ?>"><?= e($staff['staffname'] ?: $staff['username']) ?> (<?= e($staff['staffID']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else : ?>
                    <input type="hidden" id="staffID" name="staffID" value="<?= e($currentStaffId) ?>">
                    <div>
                        <label class="admin-label">Staff</label>
                        <input class="admin-input" type="text" value="<?= e(($currentStaff['staffname'] ?? '') ?: ($currentStaff['username'] ?? $currentStaffId)) ?> (<?= e($currentStaffId) ?>)" disabled>
                    </div>

                    <div>
                        <label class="admin-label" for="currentPassword">Current Password</label>
                        <input class="admin-input" id="currentPassword" name="currentPassword" type="password" autocomplete="current-password" required>
                    </div>
                <?php endif; ?>

                <div>
                    <label class="admin-label" for="newPassword">New Password</label>
                    <input class="admin-input" id="newPassword" name="newPassword" type="password" minlength="8" autocomplete="new-password" required>
                </div>

                <div>
                    <label class="admin-label" for="confirmPassword">Confirm Password</label>
                    <input class="admin-input" id="confirmPassword" name="confirmPassword" type="password" minlength="8" autocomplete="new-password" required>
                </div>

                <button class="admin-btn" type="submit"><?= $canManageAllPasswords ? 'Reset Password' : 'Change Password' ?></button>
            </form>
        </div>
    </section>

    <?php if ($canManageAllPasswords) : ?>
        <section class="admin-card">
            <div class="admin-card-body">
                <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Staff List</h2>
                <div style="overflow:auto;">
                    <table class="admin-table">
                        <thead><tr><th>Staff</th><th>Status</th><th style="text-align:right;">Action</th></tr></thead>
                        <tbody>
                        <?php foreach ($staffList as $staff) : ?>
                            <tr>
                                <td><strong><?= e($staff['staffname'] ?: $staff['username']) ?></strong><br><span style="color:#64748b;"><?= e($staff['staffID']) ?></span></td>
                                <td><?= e($staff['status']) ?></td>
                                <td style="text-align:right;">
                                    <button class="admin-btn secondary" type="button" data-select-password-staff="<?= e($staff['staffID']) ?>">Reset</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>

<script src="<?= e(app_url('administration/password/js/passwordreset.js')) ?>?v=<?= e((string) filemtime(__DIR__ . '/js/passwordreset.js')) ?>"></script>
<?php admin_footer(); ?>
