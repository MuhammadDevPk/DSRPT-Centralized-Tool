<?php

declare(strict_types=1);

/**
 * @var array<string, mixed> $data
 * @var callable(array<string, mixed>): void $renderContent
 */
$pageTitle = is_string($data['page_title'] ?? null) ? $data['page_title'] : 'DSRPT Operations Control Room';
$csrfToken = is_string($data['csrf_token'] ?? null) ? $data['csrf_token'] : '';
$cspNonce = is_string($data['csp_nonce'] ?? null) ? $data['csp_nonce'] : '';
$loadAppJs = ($data['load_app_js'] ?? true) === true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <?php if ($csrfToken !== ''): ?>
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <?php endif; ?>
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
    <a href="#main-content" class="skip-link visually-hidden">Skip to main control room</a>
    <div id="live-status" class="visually-hidden" aria-live="polite" aria-atomic="true"></div>
    <?php $renderContent($data); ?>
    <footer class="site-footer">
        <div class="container footer-inner">
            <p class="footer-note">
                DSRPT UG (Berlin) · Phase 1 Stabilization Blueprint · 100% Simulated Tier 0–1 Metadata Only · Zero Live Systems or Manuscripts Touched
            </p>
            <p class="footer-meta">
                System fonts only (0 external CDNs) · SQLite WAL per-session isolation · Auto-prunes inactive demos after 30 min
            </p>
        </div>
    </footer>
    <?php if ($loadAppJs): ?>
    <script src="/assets/js/app.js" nonce="<?= e($cspNonce) ?>" defer></script>
    <?php endif; ?>
</body>
</html>
