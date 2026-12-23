<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
$services = is_array($snapshot['services'] ?? null) ? $snapshot['services'] : [];
$journals = is_array($snapshot['journals'] ?? null) ? $snapshot['journals'] : [];
$digest = is_array($snapshot['weekly_digest'] ?? null) ? $snapshot['weekly_digest'] : [];
$founderName = is_string($digest['founder_name'] ?? null) ? $digest['founder_name'] : 'Sara';
$maintainerName = is_string($digest['maintainer_name'] ?? null) ? $digest['maintainer_name'] : 'Malik';
?>
<div class="overview-split">
    <section id="module-services" class="overview-main-col" aria-labelledby="heading-services">
        <div class="section-head-row">
            <div>
                <h2 id="heading-services">8 Monitored DSRPT Tools</h2>
                <p class="section-sub">
                    Detects Apps Script 6-minute timeouts &amp; partial syncs (<code>184/304</code>) before editors message <?= e($founderName) ?>.
                </p>
            </div>
            <div class="action-bar" role="group" aria-label="Simulation 1 heartbeat triggers">
                <button type="button" class="btn btn-warning btn-sm" data-action="heartbeat-fail" data-scenario="timeout_partial">
                    Timeout (184/304)
                </button>
                <button type="button" class="btn btn-danger btn-sm" data-action="heartbeat-fail" data-scenario="missed_heartbeat">
                    Missed Ping
                </button>
                <button type="button" class="btn btn-success btn-sm" data-action="heartbeat-recover" data-slug="master-papers-sheet">
                    Recover 304/304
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
                        <span class="service-category"><?= e($category) ?></span>
                        <span class="badge badge-<?= e($status) ?>" data-field="status-badge"><?= e($statusLabel) ?></span>
                    </div>

                    <h3 class="service-name"><?= e($name) ?></h3>
                    <p class="service-message" data-field="summary-note"><?= e($summaryNote) ?></p>

                    <div class="service-meta-row">
                        <span class="meta-chip" data-field="http-cadence">
                            <?= e($httpStatus > 0 ? 'HTTP ' . (string) $httpStatus : 'TIMEOUT') ?> · <?= e((string) $intervalMin) ?>m
                        </span>
                        <?php if ($expected > 0): ?>
                        <span class="meta-chip meta-chip-strong" data-field="sync-count">
                            <?= e((string) $processed . ' / ' . (string) $expected . ' (' . (string) $durationSec . 's)') ?>
                        </span>
                        <?php elseif ($sslDays !== null): ?>
                        <span class="meta-chip"><?= e((string) $sslDays) ?>d TLS</span>
                        <?php endif; ?>
                        <?php if ($claspManaged): ?>
                        <span class="meta-chip">Git + clasp</span>
                        <?php endif; ?>
                    </div>

                    <p class="service-prod-tool"><?= e($prodTool) ?></p>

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

    <aside class="overview-side-col" aria-label="Live routing and connected status">
        <div class="side-card side-card-highlight">
            <div class="side-card-head">
                <span class="side-check-icon" aria-hidden="true">✓</span>
                <div>
                    <h3>Maintainer-First Active</h3>
                    <p>Real-time alerts go to <?= e($maintainerName) ?></p>
                </div>
            </div>
            <div class="side-green-box">
                <p><strong><?= e($founderName) ?>'s Inbox:</strong> 0 interruptions</p>
                <p>Only a calm Monday digest is sent to leadership.</p>
            </div>
            <button type="button" class="btn btn-ink btn-full" data-tab-jump="panel-ai">
                Open AI Switchboard →
            </button>
        </div>

        <div class="side-card">
            <h3 class="side-list-title">Connected Tools</h3>
            <ul class="channel-status-list" id="connected-tools-list">
                <?php foreach ($services as $svc): ?>
                    <?php
                    if (!is_array($svc)) {
                        continue;
                    }
                    $slug = is_string($svc['slug'] ?? null) ? $svc['slug'] : '';
                    $name = is_string($svc['name'] ?? null) ? $svc['name'] : '';
                    $status = is_string($svc['status'] ?? null) ? $svc['status'] : 'healthy';
                    $httpStatus = is_int($svc['http_status'] ?? null) ? $svc['http_status'] : 200;
                    $processed = is_int($svc['sync_processed_count'] ?? null) ? $svc['sync_processed_count'] : 0;
                    $expected = is_int($svc['sync_expected_count'] ?? null) ? $svc['sync_expected_count'] : 0;
                    $stateText = $expected > 0
                        ? (string) $processed . '/' . (string) $expected . ' synced'
                        : ($httpStatus > 0 ? 'HTTP ' . (string) $httpStatus : 'Timeout');
                    ?>
                    <li data-channel-slug="<?= e($slug) ?>">
                        <span class="channel-name"><?= e($name) ?></span>
                        <span class="channel-state channel-<?= e($status) ?>" data-field="channel-state">
                            <span class="channel-dot" aria-hidden="true"></span>
                            <?= e($stateText) ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </aside>
</div>
