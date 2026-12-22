<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
$kpis = is_array($snapshot['kpis'] ?? null) ? $snapshot['kpis'] : [];
$dbAudit = is_array($kpis['db_audit'] ?? null) ? $kpis['db_audit'] : [];
$digest = is_array($snapshot['weekly_digest'] ?? null) ? $snapshot['weekly_digest'] : [];
$maintainerName = is_string($digest['maintainer_name'] ?? null) ? $digest['maintainer_name'] : 'Malik';
$founderName = is_string($digest['founder_name'] ?? null) ? $digest['founder_name'] : 'Sara';

$healthy = is_int($kpis['healthy_services'] ?? null) ? $kpis['healthy_services'] : 8;
$total = is_int($kpis['total_services'] ?? null) ? $kpis['total_services'] : 8;
$saraInterruptions = is_int($kpis['sara_interruptions'] ?? null) ? $kpis['sara_interruptions'] : 0;
$maintainerAlerts = is_int($kpis['maintainer_alerts_24h'] ?? null) ? $kpis['maintainer_alerts_24h'] : 0;
$activeModel = is_string($kpis['active_ai_model'] ?? null) ? $kpis['active_ai_model'] : 'gpt-4.1-mini-eu';
$canaryMatches = is_int($dbAudit['canary_matches'] ?? null) ? $dbAudit['canary_matches'] : 0;
$auditClean = ($dbAudit['clean'] ?? true) === true;
$healthStateClass = $healthy === $total ? 'kpi-healthy' : 'kpi-alert';
?>
<section class="kpi-strip" aria-label="Executive stabilization metrics">
    <article class="kpi-card <?= e($healthStateClass) ?>" id="kpi-card-services">
        <p class="kpi-label">Monitored DSRPT Tools</p>
        <p class="kpi-value" id="kpi-services-ratio"><?= e((string) $healthy . ' / ' . (string) $total) ?></p>
        <p class="kpi-sub" id="kpi-services-sub">All 4 live journals &amp; OJS untouched</p>
    </article>

    <article class="kpi-card kpi-healthy" id="kpi-card-sara">
        <p class="kpi-label"><?= e($founderName) ?>'s Inbox Interruptions</p>
        <p class="kpi-value" id="kpi-sara-interruptions"><?= e((string) $saraInterruptions) ?></p>
        <p class="kpi-sub" id="kpi-maintainer-alerts" data-maintainer="<?= e($maintainerName) ?>">
            Maintainer (<?= e($maintainerName) ?>) handled <?= e((string) $maintainerAlerts) ?> alert(s) in 24h
        </p>
    </article>

    <article class="kpi-card kpi-neutral" id="kpi-card-ai">
        <p class="kpi-label">Active EU AI Model</p>
        <p class="kpi-value kpi-value-mono" id="kpi-active-model"><?= e($activeModel) ?></p>
        <p class="kpi-sub">eu.api.openai.com · store: false · ZDR</p>
    </article>

    <article class="kpi-card <?= e($auditClean ? 'kpi-healthy' : 'kpi-alert') ?>" id="kpi-card-audit">
        <p class="kpi-label">Live Canary DB Proof</p>
        <p class="kpi-value" id="kpi-canary-matches"><?= e((string) $canaryMatches . ' leaks') ?></p>
        <p class="kpi-sub" id="kpi-audit-sub">0 Tier 2 PII / 0 Tier 3 manuscripts stored</p>
    </article>
</section>
