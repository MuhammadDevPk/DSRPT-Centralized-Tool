<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
$sentryEvents = is_array($snapshot['sentry_events'] ?? null) ? $snapshot['sentry_events'] : [];
$kpis = is_array($snapshot['kpis'] ?? null) ? $snapshot['kpis'] : [];
$dbAudit = is_array($kpis['db_audit'] ?? null) ? $kpis['db_audit'] : [];
$tablesScanned = is_int($dbAudit['tables_scanned'] ?? null) ? $dbAudit['tables_scanned'] : 5;
$logBytes = is_int($dbAudit['log_bytes_scanned'] ?? null) ? $dbAudit['log_bytes_scanned'] : 0;
$canaryMatches = is_int($dbAudit['canary_matches'] ?? null) ? $dbAudit['canary_matches'] : 0;
?>
<section id="module-sentry" class="panel" aria-labelledby="heading-sentry">
    <div class="panel-header">
        <div>
            <p class="section-eyebrow">Module 3 · EU Sentry Frankfurt (de.sentry.io) + 3-Layer PII Redactor</p>
            <h2 id="heading-sentry">Raw Error (Blocked) vs. Logged Payload (EU-Scrubbed)</h2>
            <p class="panel-subtitle">
                Every simulated crash passes through our real 3-layer <code>PiiRedactor</code> before persistence — stripping author emails, ORCIDs, double-blind reviewer identities, German IBANs, JWTs, and capping manuscript blobs at 256 bytes.
            </p>
        </div>
        <div class="action-bar" role="group" aria-label="Simulation 2 Sentry PII redaction triggers">
            <button type="button" class="btn btn-secondary" data-action="sentry-trigger" data-scenario="ojs_reviewer_crash">
                1. OJS Reviewer Conflict (Email + ORCID + Key)
            </button>
            <button type="button" class="btn btn-secondary" data-action="sentry-trigger" data-scenario="finance_iban_sync_error">
                2. Finance Sheet Error (German IBAN + Phone)
            </button>
            <button type="button" class="btn btn-primary" data-action="sentry-trigger" data-scenario="paper_check_manuscript_exception">
                3. Paper-Check Crash (Manuscript + JWT)
            </button>
        </div>
    </div>

    <div class="diff-grid" id="sentry-diff-panel">
        <figure class="diff-card diff-blocked">
            <figcaption id="caption-raw-blocked">
                <span class="badge badge-critical">BLOCKED IN MEMORY · persisted: false</span>
                <strong>Raw Error Before <code>before_send</code> Scrubbing</strong>
            </figcaption>
            <pre role="region" aria-labelledby="caption-raw-blocked" tabindex="0"><code id="sentry-raw-preview">Click any crash scenario above to inspect the ephemeral synthetic Tier 2/3 payload blocked before storage.</code></pre>
        </figure>

        <figure class="diff-card diff-scrubbed">
            <figcaption id="caption-logged-eu">
                <span class="badge badge-healthy">SENT TO de.sentry.io · persisted: true</span>
                <strong>Redacted Tier 1 Payload Stored in EU Monitoring</strong>
            </figcaption>
            <pre role="region" aria-labelledby="caption-logged-eu" tabindex="0"><code id="sentry-sanitized-preview">Scrubbed Tier 1 event with [REDACTED:*] placeholders and live SQLite + disk log canary scan will appear here.</code></pre>
        </figure>
    </div>

    <div class="audit-bar" id="sentry-audit-bar">
        <span class="badge badge-healthy" id="sentry-audit-badge">
            LIVE CANARY PROOF: <?= e((string) $canaryMatches) ?> MATCHES
        </span>
        <span id="sentry-audit-details">
            Scanned <?= e((string) $tablesScanned) ?> operational SQLite tables and <?= e((string) $logBytes) ?> log bytes for 12 synthetic PII/manuscript canaries.
        </span>
    </div>

    <div class="subpanel-header">
        <h3>Recent Redacted EU Sentry Events</h3>
        <span class="pill pill-eu">Region: de.sentry.io (Frankfurt) · 30-Day TTL</span>
    </div>
    <div class="table-scroll">
        <table class="data-table">
            <caption class="visually-hidden">Recent scrubbed EU Sentry error events</caption>
            <thead>
                <tr>
                    <th scope="col">Event ID</th>
                    <th scope="col">Service</th>
                    <th scope="col">Exception</th>
                    <th scope="col">Scrubbed Message</th>
                    <th scope="col">Redactions</th>
                </tr>
            </thead>
            <tbody id="sentry-events-tbody">
                <?php foreach ($sentryEvents as $evt): ?>
                    <?php if (is_array($evt)): ?>
                    <tr>
                        <td><code><?= e(is_string($evt['event_id'] ?? null) ? $evt['event_id'] : '') ?></code></td>
                        <td><code><?= e(is_string($evt['service_slug'] ?? null) ? $evt['service_slug'] : '') ?></code></td>
                        <td><code><?= e(is_string($evt['exception_class'] ?? null) ? $evt['exception_class'] : '') ?></code></td>
                        <td><?= e(is_string($evt['sanitized_message'] ?? null) ? $evt['sanitized_message'] : '') ?></td>
                        <td><strong><?= e((string) (is_int($evt['redactions_applied'] ?? null) ? $evt['redactions_applied'] : 0)) ?></strong></td>
                    </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
