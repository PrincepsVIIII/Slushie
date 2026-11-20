<?php
declare(strict_types=1);

/**
 * Slushie sidebar icons (cards #163 and #211).
 *
 * Small inline SVG line icons drawn with currentColor, so they pick up the
 * sidebar's normal, hover and active colours automatically. No external files
 * or icon fonts, so nothing extra has to be deployed.
 *
 * Usage: <?= slushie_icon('budgets') ?>
 */
function slushie_icon(string $name): string
{
    static $paths = [
        'overview'      => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'accounts'      => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M7 15h3"/>',
        'projections'   => '<path d="M3 21h18M3 21V3"/><path d="m7 16 4-4 3 3 6-8m-5 0h5v5"/>',
        'transactions'  => '<path d="M5 8h14"/><path d="M15 4l4 4-4 4"/><path d="M19 16H5"/><path d="M9 12l-4 4 4 4"/>',
        'budgets'       => '<path d="M12 3a9 9 0 1 0 9 9h-9z"/><path d="M15 3.5a9 9 0 0 1 5.5 5.5H15z"/>',
        'calendar'      => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18"/><path d="M8 3v4"/><path d="M16 3v4"/>',
        'analytics'     => '<path d="M3 21h18"/><path d="M7 17v-6"/><path d="M12 17V7"/><path d="M17 17v-9"/>',
        'health'        => '<path d="M3 12h4l2-5 4 10 2-5h6"/>',
        'goals'         => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'subscriptions' => '<path d="M17 2l3 3-3 3"/><path d="M4 11V9a4 4 0 0 1 4-4h12"/><path d="M7 22l-3-3 3-3"/><path d="M20 13v2a4 4 0 0 1-4 4H4"/>',
        'settings'      => '<path d="M4 7h9"/><path d="M17 7h3"/><path d="M4 17h3"/><path d="M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'help'          => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7"/><path d="M12 17h.01"/>',
        'logout'        => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 16l-4-4 4-4"/><path d="M6 12h10"/>',
    ];

    $inner = $paths[$name] ?? '';

    return '<svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" '
        . 'stroke="currentColor" stroke-width="1.8" stroke-linecap="round" '
        . 'stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
}
