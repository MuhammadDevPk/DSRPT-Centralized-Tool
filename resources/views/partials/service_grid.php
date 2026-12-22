<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
$services = is_array($snapshot['services'] ?? null) ? $snapshot['services'] : [];
$journals = is_array($snapshot['journals'] ?? null) ? $snapshot['journals'] : [];
?>
<section id="module-services" class="panel" aria-labelledby="heading-services">
    <div class="panel-header">
        <div>
            <p class="section-eyebrow">Module 1 · Proactive Uptime Kuma EU + Apps Script Heartbeats</p>
            <h2 id="heading-services">8 Monitored DSRPT Internal Tools</h2>
            <p class="panel-subtitle">
                Detects Apps Script 6-minute timeouts &amp; partial paper syncs (<code>184/304</code>) automatically instead of waiting for editors to message Sara.
            </p>
        </div>
        <div class="action-bar" role="group" aria-label="Simulation 1 heartbeat triggers">
            <button type="button" class="btn btn-warning" data-action="heartbeat-fail" data-scenario="timeout_partial">
                Simulate 6-Min Partial Timeout (184/304)
            </button>
            <button type="button" class="btn btn-danger" data-action="heartbeat-fail" data-scenario="missed_heartbeat">
                Simulate Missed Heartbeat
            </button>
            <button type="button" class="btn btn-success" data-action="heartbeat-recover" data-slug="master-papers-sheet">
                Recover &amp; Sync (304/304)
            </button>
        </div>
    </div>

    <div class="service-grid" id="service-grid">
        <?php foreach ($services as $svc): ?>
            <?php
            if (!is_array($svc)) {
                continue;
            }
            $slug = is_string($svc['slug'] ?? null) ? $svc['slug'] : '';
            $name = is_string($svc['name'] ?? null) ? $svc['name'] : '';
            $category = is_string($svc['category'] ?? null) ? str_replace('_', ' ', $svc['category']) : '';
            $status = is_string($svc['status'] ?? null) ? $svc['status'] : 'healthy';
            $statusLabel = is_string($svc['status_label'] ?? null) ? $svc['status_label'] : 'Healthy';
            $prodTool = is_string($svc['production_tool_mapping'] ?? null) ? $svc['production_tool_mapping'] : '';
            $euNote = is_string($svc['eu_residency_note'] ?? null) ? $svc['eu_residency_note'] : '';
            $httpStatus = is_int($svc['http_status'] ?? null) ? $svc['http_status'] : 200;
            $sslDays = is_int($svc['ssl_days_remaining'] ?? null) ? $svc['ssl_days_remaining'] : null;
            $processed = is_int($svc['sync_processed_count'] ?? null) ? $svc['sync_processed_count'] : 0;
            $expected = is_int($svc['sync_expected_count'] ?? null) ? $svc['sync_expected_count'] : 0;
            $durationSec = is_int($svc['sync_duration_sec'] ?? null) ? $svc['sync_duration_sec'] : 0;
            $intervalMin = is_int($svc['heartbeat_interval_min'] ?? null) ? $svc['heartbeat_interval_min'] : 5;
            $summaryNote = is_string($svc['summary_note'] ?? null) ? $svc['summary_note'] : '';
            $claspManaged = ($svc['clasp_git_managed'] ?? false) === true;
            ?>
            <article class="service-card status-<?= e($status) ?>" data-service-slug="<?= e($slug) ?>">
                <div class="service-card-top">
                    <div>
                        <p class="service-category"><?= e($category) ?></p>
                        <h3 class="service-name"><?= e($name) ?></h3>
                    </div>
                    <span class="badge badge-<?= e($status) ?>" data-field="status-badge"><?= e($statusLabel) ?></span>
                </div>

                <p class="service-message" data-field="summary-note"><?= e($summaryNote) ?></p>

                <dl class="service-metrics">
                    <div>
                        <dt>HTTP / Cadence</dt>
                        <dd data-field="http-cadence">
                            <?= e($httpStatus > 0 ? 'HTTP ' . (string) $httpStatus : 'TIMEOUT') ?> · every <?= e((string) $intervalMin) ?>m
                        </dd>
                    </div>
                    <?php if ($expected > 0): ?>
                    <div>
                        <dt>Sync Count</dt>
                        <dd data-field="sync-count">
                            <?= e((string) $processed . ' / ' . (string) $expected) ?> (<?= e((string) $durationSec) ?>s)
                        </dd>
                    </div>
                    <?php elseif ($sslDays !== null): ?>
                    <div>
                        <dt>TLS Certificate</dt>
                        <dd><?= e((string) $sslDays) ?> days left</dd>
                    </div>
                    <?php endif; ?>
                </dl>

                <p class="service-prod-tool">
                    Production: <strong><?= e($prodTool) ?></strong>
                    <?php if ($claspManaged): ?>
                        · <span class="pill pill-calm">Git + clasp</span>
                    <?php endif; ?>
                </p>
                <p class="service-prod-tool"><?= e($euNote) ?></p>

                <?php if ($slug === 'wordpress-journals' && $journals !== []): ?>
                <details class="inline-details">
                    <summary>4 Live DSRPT Journals Protected</summary>
                    <div class="details-body">
                        <ul class="journal-list">
                            <?php foreach ($journals as $journalName): ?>
                                <?php if (is_string($journalName)): ?>
                                <li><strong><?= e($journalName) ?></strong></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
