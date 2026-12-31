<?php

declare(strict_types=1);

/*
 * NextPrime brand mark for the portal shell (2026-10-17), replacing the TailAdmin logo images.
 * np_brand('full')  gold N mark + "NextPrime" + "ERP SUITE"   (sidebar, top bar on mobile)
 * np_brand('mark')  the N mark only                           (collapsed sidebar)
 * Same artwork as the sign-in page and the start-up splash.
 */

function np_brand(string $variant = 'full'): string
{
    static $styled = false;
    $css = '';
    if (!$styled) {
        $styled = true;
        $css = '<style>.np-brand{display:inline-flex;align-items:center;gap:10px;text-decoration:none}.np-brand svg{flex:0 0 auto;width:38px;height:38px;filter:drop-shadow(0 6px 12px rgba(245,158,11,.28))}'
            . '.np-brand b{display:block;font-family:"Plus Jakarta Sans","Segoe UI",Arial,sans-serif;font-size:21px;font-weight:800;letter-spacing:-.03em;line-height:1;color:#0b0f0d}.np-brand b span{color:#f59e0b}'
            . '.np-brand small{display:block;margin-top:4px;font-size:9.5px;font-weight:600;letter-spacing:.3em;color:#64748b}.dark .np-brand b{color:#fff}.dark .np-brand small{color:#94a3b8}'
            . '.np-brand.is-mark svg{width:34px;height:34px}</style>';
    }
    $svg = '<svg viewBox="0 0 72 72" aria-hidden="true"><defs><linearGradient id="npBrandG" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffd23f"/><stop offset="1" stop-color="#f59e0b"/></linearGradient>'
        . '<linearGradient id="npBrandC" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff1bf"/><stop offset="1" stop-color="#f6c453"/></linearGradient></defs>'
        . '<path d="M6 64V14a8 8 0 0 1 8-8h0a8 8 0 0 1 8 8v50z" fill="url(#npBrandG)"/><path d="M14 8l34 52a8 8 0 0 1-13 9L6 26z" fill="url(#npBrandC)" stroke="#e8a417" stroke-width=".8" opacity=".96"/>'
        . '<path d="M50 58V8a8 8 0 0 1 8-8h0a8 8 0 0 1 8 8v52a8 8 0 0 1-8 8h0a8 8 0 0 1-8-8z" fill="url(#npBrandG)" transform="translate(0 4)"/></svg>';
    if ($variant === 'mark') {
        return $css . '<span class="np-brand is-mark" title="NextPrime ERP Suite">' . $svg . '</span>';
    }
    return $css . '<span class="np-brand">' . $svg . '<span><b>Next<span>Prime</span></b><small>ERP SUITE</small></span></span>';
}
