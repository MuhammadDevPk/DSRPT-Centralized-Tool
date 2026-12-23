<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$data['page_title'] = 'DSRPT Operations Control Room & Stabilization Blueprint';
$data['load_app_js'] = true;

$renderContent = static function (array $data): void {
    $snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
    $kpis = is_array($snapshot['kpis'] ?? null) ? $snapshot['kpis'] : [];
    $digest = is_array($snapshot['weekly_digest'] ?? null) ? $snapshot['weekly_digest'] : [];
    $healthy = is_int($kpis['healthy_services'] ?? null) ? $kpis['healthy_services'] : 8;
    $total = is_int($kpis['total_services'] ?? null) ? $kpis['total_services'] : 8;
    $founderName = is_string($digest['founder_name'] ?? null) ? $digest['founder_name'] : 'Sara';
    $saraInterruptions = is_int($kpis['sara_interruptions'] ?? null) ? $kpis['sara_interruptions'] : 0;
    $founderInitials = strtoupper(substr($founderName, 0, 1)) . 'K';
    $livePillClass = $healthy === $total ? 'live-pill-ok' : 'live-pill-alert';

    require __DIR__ . '/../partials/blueprint_banner.php';
    ?>
    <main id="main-content" class="container workspace-section" tabindex="-1">
        <div class="tabs-shell" data-tabs>
            <div class="pill-tablist-wrap">
                <div class="pill-tablist" role="tablist" aria-label="Control room workspace views">
                    <button type="button" role="tab" id="tab-overview" aria-selected="true" tabindex="0" data-panel="panel-overview">
                        Overview
                    </button>
                    <button type="button" role="tab" id="tab-ai" aria-selected="false" tabindex="-1" data-panel="panel-ai">
                        AI Switchboard
                    </button>
                    <button type="button" role="tab" id="tab-sentry" aria-selected="false" tabindex="-1" data-panel="panel-sentry">
                        EU Sentry
                    </button>
                    <button type="button" role="tab" id="tab-alerts" aria-selected="false" tabindex="-1" data-panel="panel-alerts">
                        Alerts &amp; Digest
                    </button>
                    <button type="button" role="tab" id="tab-roadmap" aria-selected="false" tabindex="-1" data-panel="panel-roadmap">
                        Roadmap &amp; DSGVO
                    </button>
                </div>
            </div>

            <div class="app-frame">
                <aside class="app-sidebar" aria-label="Workspace navigation">
                    <div class="sidebar-brand">
                        <span class="sidebar-monogram" aria-hidden="true">DR</span>
                        <div class="sidebar-brand-text">
                            <strong>DSRPT UG</strong>
                            <span>Berlin · Phase 1 Hub</span>
                        </div>
                    </div>

                    <p class="sidebar-group-label">Workspace</p>
                    <div class="sidebar-nav">
                        <button type="button" class="sidebar-link is-active" data-tab-jump="panel-overview">
                            <span class="nav-dot" aria-hidden="true"></span>
                            Overview &amp; Tools
                        </button>
                        <button type="button" class="sidebar-link" data-tab-jump="panel-ai">
                            <span class="nav-dot" aria-hidden="true"></span>
                            AI Switchboard
                        </button>
                        <button type="button" class="sidebar-link" data-tab-jump="panel-sentry">
                            <span class="nav-dot" aria-hidden="true"></span>
                            EU Sentry Proof
                        </button>
                    </div>

                    <p class="sidebar-group-label">Governance</p>
                    <div class="sidebar-nav">
                        <button type="button" class="sidebar-link" data-tab-jump="panel-alerts">
                            <span class="nav-dot" aria-hidden="true"></span>
                            Alerts &amp; Digest
                        </button>
                        <button type="button" class="sidebar-link" data-tab-jump="panel-roadmap">
                            <span class="nav-dot" aria-hidden="true"></span>
                            Roadmap &amp; DSGVO
                        </button>
                    </div>

                    <div class="sidebar-footer-card">
                        <div class="sidebar-status-head">
                            <strong>EU Isolated Session</strong>
                            <span class="status-dot-green" aria-hidden="true"></span>
                        </div>
                        <p>Tier 0–1 metadata only. Zero live systems or manuscripts touched.</p>
                        <button type="button" class="btn btn-ink btn-full" data-action="reset-demo">
                            Reset 8/8 Healthy
                        </button>
                    </div>
                </aside>

                <div class="app-main">
                    <div class="app-topbar">
                        <div class="app-topbar-left">
                            <span class="topbar-caption">Interactive Stabilization Blueprint — click any simulator to test live</span>
                        </div>
                        <div class="app-topbar-right">
                            <span class="live-status-pill <?= e($livePillClass) ?>" id="topbar-health-pill">
                                <span class="live-dot" aria-hidden="true"></span>
                                <span id="topbar-health-text"><?= e((string) $healthy . '/' . (string) $total . ' tools healthy · EU-only') ?></span>
                            </span>
                            <div class="founder-chip">
                                <span class="founder-avatar" aria-hidden="true"><?= e($founderInitials) ?></span>
                                <div class="founder-meta">
                                    <strong><?= e($founderName) ?></strong>
                                    <span id="topbar-sara-meta"><?= e((string) $saraInterruptions . ' interruptions') ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="app-content">
                        <?php require __DIR__ . '/../partials/kpi_strip.php'; ?>

                        <div id="panel-overview" role="tabpanel" aria-labelledby="tab-overview" tabindex="0">
                            <div class="tab-panel-body">
                                <?php require __DIR__ . '/../partials/service_grid.php'; ?>
                            </div>
                        </div>

                        <div id="panel-ai" role="tabpanel" aria-labelledby="tab-ai" hidden="until-found">
                            <div class="tab-panel-body">
                                <?php require __DIR__ . '/../partials/ai_gateway_panel.php'; ?>
                            </div>
                        </div>

                        <div id="panel-sentry" role="tabpanel" aria-labelledby="tab-sentry" hidden="until-found">
                            <div class="tab-panel-body">
                                <?php require __DIR__ . '/../partials/sentry_feed_panel.php'; ?>
                            </div>
                        </div>

                        <div id="panel-alerts" role="tabpanel" aria-labelledby="tab-alerts" hidden="until-found">
                            <div class="tab-panel-body">
                                <?php require __DIR__ . '/../partials/maintainer_alerts_panel.php'; ?>
                            </div>
                        </div>

                        <div id="panel-roadmap" role="tabpanel" aria-labelledby="tab-roadmap" hidden="until-found">
                            <div class="tab-panel-body">
                                <?php require __DIR__ . '/../partials/roadmap_dsgvo_panel.php'; ?>
                            </div>
                        </div>

                        <div class="guided-tour-bar" id="guided-tour-bar">
                            <span class="tour-dot" aria-hidden="true"></span>
                            <span class="tour-text" id="tour-step-text">
                                Step 1 of 5 · Overview &amp; 8 monitored tools — try a timeout or jump ahead.
                            </span>
                            <div class="tour-controls">
                                <button type="button" class="btn btn-soft btn-sm" id="btn-tour-prev" data-action="tour-prev">Previous</button>
                                <button type="button" class="btn btn-ink btn-sm" id="btn-tour-next" data-action="tour-next">Next: AI Switchboard →</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <?php
};

require __DIR__ . '/../layouts/app.php';
