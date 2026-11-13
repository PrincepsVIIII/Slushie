<?php
declare(strict_types=1);

/** Include once in head, after page styles; module scripts wait for the DOM. */
function appearance_head(string $assetPath = 'frontend/'): void
{
    $assets = htmlspecialchars($assetPath, ENT_QUOTES, 'UTF-8');
    ?>
    <link rel="stylesheet" href="<?= $assets ?>theme.css">
    <script src="<?= $assets ?>theme-bootstrap.js"></script>
    <script type="module" src="<?= $assets ?>appearance.js"></script>
    <?php
}

/** Shared presentation only: preferences are loaded and saved by the browser. */
function appearance_controls(): void
{
    ?>
    <div class="appearance-controls">
      <button id="theme-toggle" class="appearance-control theme-toggle" data-accent-toggle type="button" aria-label="Theme" title="Theme" aria-haspopup="menu" aria-controls="theme-menu" aria-expanded="false">&#9788;</button>
      <div id="mode-menu-control" class="theme-mode-control" hidden>
        <span class="theme-mode-label">Appearance</span>
        <button id="mode-toggle" class="mode-switch" data-mode-toggle data-mode="dark" type="button" aria-label="Switch to light mode" title="Switch to light mode" aria-busy="true" disabled>
          <svg data-mode-icon="light" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>
          <svg data-mode-icon="dark" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.9 13.3A9 9 0 0 1 10.7 3.1 9 9 0 1 0 20.9 13.3Z"/></svg>
        </button>
      </div>
    </div>
    <?php
}

function appearance_feedback(): void
{
    ?>
    <div id="mode-feedback" class="mode-feedback" hidden>
      <p id="mode-error" role="alert"></p>
      <button id="mode-retry" class="appearance-retry" type="button" hidden>Retry</button>
    </div>
    <?php
}
