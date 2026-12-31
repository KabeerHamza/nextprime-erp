<?php

declare(strict_types=1);

require_once __DIR__ . '/brand.php';

$staffId = current_staff_id();
?>
<aside
    :class="sidebarToggle ? 'translate-x-0 lg:w-[90px]' : '-translate-x-full'"
    class="sidebar fixed left-0 top-0 z-9999 flex h-screen w-[290px] flex-col overflow-y-hidden border-r border-gray-200 bg-white px-5 dark:border-gray-800 dark:bg-black lg:static lg:translate-x-0"
>
    <div
        :class="sidebarToggle ? 'justify-center' : 'justify-between'"
        class="flex items-center gap-2 pt-8 sidebar-header pb-7"
    >
        <a href="<?= e(app_url('landingPage.php')) ?>" data-load-page="__home">
            <span class="logo" :class="sidebarToggle ? 'hidden' : ''"><?= np_brand('full') ?></span>
            <span class="logo-icon" :class="sidebarToggle ? 'lg:block' : 'hidden'"><?= np_brand('mark') ?></span>
        </a>
    </div>

    <div class="tailadmin-sidebar-body flex min-h-0 flex-1 flex-col overflow-hidden duration-300 ease-linear">
        <?php if ($staffId !== null) : ?>
            <?php getStaffCategory($staffId); ?>
            <?php render_sidebar_profile_card($staffId); ?>
        <?php endif; ?>
    </div>
</aside>

