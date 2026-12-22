<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$data['page_title'] = 'DSRPT Operations Control Room & Stabilization Blueprint';
$data['load_app_js'] = true;

$renderContent = static function (array $data): void {
    require __DIR__ . '/../partials/blueprint_banner.php';
    ?>
    <main id="main-content" class="container main-grid" tabindex="-1">
        <?php require __DIR__ . '/../partials/kpi_strip.php'; ?>
        <?php require __DIR__ . '/../partials/service_grid.php'; ?>
        <?php require __DIR__ . '/../partials/ai_gateway_panel.php'; ?>
        <?php require __DIR__ . '/../partials/sentry_feed_panel.php'; ?>
        <?php require __DIR__ . '/../partials/roadmap_dsgvo_panel.php'; ?>
    </main>
    <?php
};

require __DIR__ . '/../layouts/app.php';
