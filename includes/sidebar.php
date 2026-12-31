<?php

declare(strict_types=1);

$base = $appBase ?? '..';
$current = $activePage ?? '';
$userId = current_staff_id();
$groups = $userId === null ? [] : sidebar_permission_groups($pdo, $userId);

$fallbackLinks = [
    'roles' => ['label' => 'Roles', 'path' => 'administration/roles/createrole.php', 'icon' => 'ti ti-users-group'],
    'permissions' => ['label' => 'Permissions', 'path' => 'administration/permissions/createpermission.php', 'icon' => 'ti ti-lock'],
];
?>
<div class="px-6 py-5">
    <a href="<?= e($base) ?>/src/index.html" class="flex items-center gap-3">
        <span class="h-10 w-10 rounded-md bg-primary text-white flex items-center justify-center font-semibold">TA</span>
        <span class="font-semibold text-dark dark:text-white">TailAdmin</span>
    </a>
</div>

<nav class="px-4 pb-6">
    <ul class="flex flex-col gap-1">
        <?php if ($groups) : ?>
            <?php foreach ($groups as $group) : ?>
                <li class="mt-2">
                    <p class="px-3 py-2 text-xs uppercase tracking-wide text-link dark:text-darklink"><?= e($group['category']) ?></p>
                    <?php foreach ($group['permissions'] as $permission) : ?>
                        <?php
                        $path = ltrim((string) $permission['path'], '/');
                        $href = preg_match('/^(https?:|#)/', $path) ? $path : $base . '/' . $path;
                        $isActive = $current !== '' && str_contains($path, $current);
                        ?>
                        <a href="<?= e($href) ?>" class="flex items-center gap-3 px-3 py-2 rounded-md text-sm <?= $isActive ? 'bg-lightprimary text-primary' : 'text-link hover:bg-lightsurface dark:text-darklink' ?>">
                            <i class="<?= e($permission['fonts'] ?: 'ti ti-circle') ?> text-lg"></i>
                            <span><?= e($permission['link']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </li>
            <?php endforeach; ?>
        <?php else : ?>
            <li>
                <p class="px-3 py-2 text-xs uppercase tracking-wide text-link dark:text-darklink">Administration</p>
                <?php foreach ($fallbackLinks as $key => $link) : ?>
                    <a href="<?= e($base . '/' . $link['path']) ?>" class="flex items-center gap-3 px-3 py-2 rounded-md text-sm <?= $current === $key ? 'bg-lightprimary text-primary' : 'text-link hover:bg-lightsurface dark:text-darklink' ?>">
                        <i class="<?= e($link['icon']) ?> text-lg"></i>
                        <span><?= e($link['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </li>
        <?php endif; ?>
    </ul>
</nav>
