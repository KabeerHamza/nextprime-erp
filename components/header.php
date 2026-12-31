<?php

declare(strict_types=1);

$pageTitle = $pageTitle ?? APP_NAME;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" href="<?= e(app_url('build/favicon.ico')) ?>">
    <link href="<?= e(app_url('build/style.css')) ?>" rel="stylesheet">
    <link href="<?= e(app_url('assets/css/app.css')) ?>?v=<?= e((string) filemtime(__DIR__ . '/../assets/css/app.css')) ?>" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/iconify-icon@2.1.0/dist/iconify-icon.min.js"></script>
    <style>
        /* Branded start-up splash (same black/green look as the sign-in page's hand-over screen), replacing the plain
           white loader. Hidden by footer.php as soon as the page is ready; no fixed delay. */
        /* Light start-up splash with the big NextPrime logo (owner: no black background). */
        #npBoot{position:fixed;inset:0;z-index:2147483000;display:grid;place-items:center;color:#0b0f0d;font-family:"Plus Jakarta Sans","Segoe UI",Arial,sans-serif;
            background:#f6f8f7;transition:opacity .28s ease,visibility .28s ease}
        #npBoot.np-done{opacity:0;visibility:hidden}
        #npBoot .np-box{display:flex;flex-direction:column;align-items:center;gap:18px}
        #npBoot svg{width:112px;height:112px;filter:drop-shadow(0 14px 28px rgba(245,158,11,.28))}
        #npBoot b{font-size:34px;font-weight:800;letter-spacing:-.03em}#npBoot b span{color:#f59e0b}
        #npBoot small{color:#5f6b66;font-size:13px;letter-spacing:.24em;text-transform:uppercase}
        #npBoot i{display:block;width:200px;height:3px;border-radius:3px;background:#e2e8e4;overflow:hidden}
        #npBoot i:after{content:"";display:block;width:40%;height:100%;border-radius:3px;background:linear-gradient(90deg,#22c55e,#4ade80);animation:npBar 1s ease-in-out infinite}
        @keyframes npBar{0%{transform:translateX(-100%)}100%{transform:translateX(250%)}}
        @media(prefers-reduced-motion:reduce){#npBoot,#npBoot i:after{transition:none;animation:none}}
    </style>
</head>
<body
    x-data="{ page: 'sales_erp', loaded: true, darkMode: false, stickyMenu: false, sidebarToggle: false, scrollTop: false }"
    x-init="
        darkMode = JSON.parse(localStorage.getItem('darkMode') || 'false');
        $watch('darkMode', value => localStorage.setItem('darkMode', JSON.stringify(value)))"
    :class="{'dark bg-gray-900': darkMode === true}"
>
<div id="npBoot" role="status" aria-label="Opening your workspace">
    <div class="np-box">
        <svg viewBox="0 0 72 72" aria-hidden="true"><defs><linearGradient id="npBootG" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffd23f"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><linearGradient id="npBootC" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fffdf6"/><stop offset="1" stop-color="#ffe7a8"/></linearGradient></defs>
            <path d="M6 64V14a8 8 0 0 1 8-8h0a8 8 0 0 1 8 8v50z" fill="url(#npBootG)"/><path d="M14 8l34 52a8 8 0 0 1-13 9L6 26z" fill="url(#npBootC)" opacity=".96"/><path d="M50 58V8a8 8 0 0 1 8-8h0a8 8 0 0 1 8 8v52a8 8 0 0 1-8 8h0a8 8 0 0 1-8-8z" fill="url(#npBootG)" transform="translate(0 4)"/></svg>
        <b>Next<span>Prime</span></b>
        <small>Opening your workspace</small>
        <i aria-hidden="true"></i>
    </div>
</div>
<div class="flex h-screen overflow-hidden">
