<?php

declare(strict_types=1);

require_once __DIR__ . '/settings_functions.php';

guarded_page_start($pdo, 'settings');
settings_ensure_table($pdo);

$settingGroups = settings_groups();
$activeGroup = (string) ($_GET['group'] ?? array_key_first($settingGroups));

if (!isset($settingGroups[$activeGroup])) {
    $activeGroup = (string) array_key_first($settingGroups);
}

admin_header('System Settings', 'settings');
?>
<?php if (!settings_has_configured_encryption_key()) : ?>
    <div class="admin-alert" style="background:#fff7ed;color:#c2410c;">Set SETTINGS_ENCRYPTION_KEY in the server environment before production use. Secret values are encrypted, but a configured key gives stronger protection.</div>
<?php endif; ?>

<div class="admin-grid two">
    <section class="admin-card">
        <div class="admin-card-body">
            <h2 style="font-size:18px;font-weight:800;margin:0 0 16px;">Settings Groups</h2>
            <div style="display:grid;gap:10px;">
                <?php foreach ($settingGroups as $groupKey => $group) : ?>
                    <button class="admin-btn <?= $groupKey === $activeGroup ? '' : 'secondary' ?> settings-tab" type="button" data-settings-tab="<?= e($groupKey) ?>" style="justify-content:flex-start;text-align:left;">
                        <?= e($group['title']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <p style="margin:18px 0 0;color:#64748b;line-height:1.5;">Secret fields are stored encrypted. Leave a secret field blank to keep the existing value.</p>
        </div>
    </section>

    <div>
        <?php foreach ($settingGroups as $groupKey => $group) : ?>
            <section class="admin-card settings-panel" data-settings-panel="<?= e($groupKey) ?>" style="<?= $groupKey === $activeGroup ? '' : 'display:none;' ?>">
                <div class="admin-card-body">
                    <h2 style="font-size:18px;font-weight:800;margin:0 0 6px;"><?= e($group['title']) ?></h2>
                    <p style="margin:0 0 18px;color:#64748b;"><?= e($group['description']) ?></p>

                    <form method="post" action="<?= e(app_url('administration/settings/actions/save.php')) ?>" class="admin-grid settings-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="setting_group" value="<?= e($groupKey) ?>">

                        <?php foreach ($group['fields'] as $field) : ?>
                            <?php
                            $key = (string) $field['key'];
                            $inputId = $groupKey . '_' . str_replace('.', '_', $key);
                            $isSecret = !empty($field['secret']);
                            $rawValue = raw_setting($pdo, $key);
                            $settingValue = get_setting($pdo, $key, '');
                            $value = $isSecret ? '' : $settingValue;
                            ?>
                            <div>
                                <label class="admin-label" for="<?= e($inputId) ?>"><?= e($field['label']) ?></label>
                                <?php if (($field['type'] ?? 'text') === 'select') : ?>
                                    <select class="admin-select" id="<?= e($inputId) ?>" name="settings[<?= e($key) ?>]">
                                        <?php foreach (($field['options'] ?? []) as $optionValue => $optionLabel) : ?>
                                            <option value="<?= e((string) $optionValue) ?>" <?= $settingValue === (string) $optionValue ? 'selected' : '' ?>><?= e($optionLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else : ?>
                                    <input
                                        class="admin-input"
                                        id="<?= e($inputId) ?>"
                                        name="settings[<?= e($key) ?>]"
                                        type="<?= e((string) ($field['type'] ?? 'text')) ?>"
                                        value="<?= e($value) ?>"
                                        placeholder="<?= e($isSecret && $rawValue !== null ? 'Stored securely. Enter a new value to replace.' : (string) ($field['placeholder'] ?? '')) ?>"
                                        <?= isset($field['step']) ? 'step="' . e((string) $field['step']) . '"' : '' ?>
                                    >
                                <?php endif; ?>
                                <?php if ($isSecret) : ?>
                                    <p style="font-size:12px;color:#64748b;margin:6px 0 0;"><?= $rawValue !== null ? 'Encrypted value exists.' : 'This value will be encrypted before storage.' ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <button class="admin-btn" type="submit">Save Settings</button>
                    </form>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>
<script src="<?= e(app_url('administration/settings/js/settings.js')) ?>?v=<?= e((string) filemtime(__DIR__ . '/js/settings.js')) ?>"></script>
<?php admin_footer(); ?>
