<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$status = is_int($data['status'] ?? null) ? $data['status'] : 500;
$message = is_string($data['message'] ?? null) ? $data['message'] : 'An unexpected error occurred.';
$requestId = is_string($data['request_id'] ?? null) ? $data['request_id'] : 'unknown';

$data['page_title'] = 'Error ' . (string) $status . ' | DSRPT Operations Control Room';
$data['load_app_js'] = false;

$renderContent = static function (array $data) use ($status, $message, $requestId): void {
    ?>
    <header class="top-header">
        <div class="container header-row">
            <p class="brand-kicker">DSRPT UG · Operations Control Room</p>
            <a class="btn btn-secondary" href="/">Return to Control Room</a>
        </div>
    </header>
    <main id="main-content" class="container error-page" tabindex="-1">
        <section class="panel error-card">
            <span class="badge badge-critical">HTTP <?= e((string) $status) ?></span>
            <h1><?= e($message) ?></h1>
            <p class="muted">
                No sensitive operational details or stack traces are exposed. Reference this request ID if reporting an issue:
            </p>
            <p class="mono-pill">Request ID: <code><?= e($requestId) ?></code></p>
            <p><a class="btn btn-primary" href="/">Back to Dashboard</a></p>
        </section>
    </main>
    <?php
};

require __DIR__ . '/../layouts/app.php';
