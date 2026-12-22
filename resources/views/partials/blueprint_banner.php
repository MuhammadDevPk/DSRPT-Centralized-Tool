<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
$compliance = is_array($snapshot['compliance'] ?? null) ? $snapshot['compliance'] : [];
$glossary = is_array($compliance['glossary'] ?? null) ? $compliance['glossary'] : [];
$notTool9 = is_string($glossary['not_tool_9'] ?? null)
    ? $glossary['not_tool_9']
    : 'This screen is a visual blueprint only — production runs on Uptime Kuma (EU), Sentry Frankfurt, and one tiny stateless EU AI router.';
?>
<header class="top-header">
    <div class="container">
        <div class="header-row">
            <div class="brand-block">
                <p class="brand-kicker">DSRPT UG (Berlin) · Phase 1 Stabilization Blueprint</p>
                <h1 class="brand-title">Operations Control Room</h1>
            </div>
            <div class="header-actions">
                <span class="pill pill-calm">100% Simulated · Isolated Session</span>
                <button
                    type="button"
                    class="btn btn-secondary"
                    id="btn-reset-demo"
                    data-action="reset-demo"
                >Reset Workspace (8/8 Healthy)</button>
            </div>
        </div>

        <div class="blueprint-notice" role="note" aria-label="Blueprint positioning">
            <div class="blueprint-notice-text">
                <strong>Not "Tool #9":</strong>
                This interactive preview touches <strong>zero live DSRPT systems, manuscripts, or real personal data</strong>.
                In Weeks 1–2 production, these panels run on proven EU tools — <strong>Uptime Kuma (EU)</strong>, <strong>Sentry Frankfurt</strong>, and <strong>one tiny stateless EU AI router</strong>.
                <button
                    type="button"
                    class="toggletip-btn"
                    popovertarget="tip-not-tool-9"
                    popovertargetaction="toggle"
                    aria-expanded="false"
                    aria-label="Explain Not Tool number 9 architecture"
                >?</button>
                <div id="tip-not-tool-9" class="toggletip-popover" popover="auto" role="tooltip">
                    <?= e($notTool9) ?>
                </div>
            </div>
        </div>

        <nav class="quick-walkthrough" aria-label="60-second demo steps">
            <span class="walkthrough-label">60-Second Preview:</span>
            <a class="step-chip" href="#module-services">1. Apps Script Timeout &amp; Recovery</a>
            <a class="step-chip" href="#module-ai-gateway">2. Retired AI Model 404 → Auto-Failover</a>
            <a class="step-chip" href="#module-sentry">3. GDPR PII Scrubbing Proof</a>
            <a class="step-chip" href="#module-governance">4. Maintainer Alerts &amp; Weeks 1–2 Plan</a>
        </nav>
    </div>
</header>
