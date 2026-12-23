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
<header class="hero-header">
    <div class="container">
        <nav class="floating-nav" aria-label="Primary navigation">
            <a class="nav-brand" href="#main-content">
                <span class="nav-logo" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none">
                        <path d="M5 7h14M5 12h10M5 17h14" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>
                    </svg>
                </span>
                <strong>DSRPT Ops</strong>
                <span class="nav-badge">Blueprint</span>
            </a>

            <div class="nav-links">
                <button type="button" class="nav-link-btn" data-tab-jump="panel-overview">Tools</button>
                <button type="button" class="nav-link-btn" data-tab-jump="panel-ai">AI Router</button>
                <button type="button" class="nav-link-btn" data-tab-jump="panel-sentry">EU Sentry</button>
                <button type="button" class="nav-link-btn" data-tab-jump="panel-alerts">Alerts</button>
                <button type="button" class="nav-link-btn" data-tab-jump="panel-roadmap">Roadmap</button>
            </div>

            <div class="nav-actions">
                <button type="button" class="btn btn-ink btn-pill" id="btn-reset-demo" data-action="reset-demo">
                    Reset 8/8
                </button>
            </div>
        </nav>

        <section class="hero-stage" aria-label="Platform stabilization overview">
            <div class="hero-orbit-col hero-orbit-left" aria-hidden="true">
                <div class="orbit-label">Publishing Core</div>
                <div class="orbit-chip orbit-wp">WordPress (4 Journals)</div>
                <div class="orbit-chip orbit-ojs">OJS Backend (PHP)</div>
                <div class="orbit-chip orbit-sheet">Master Papers Sheet</div>
                <div class="orbit-chip orbit-fin">Finance &amp; Honoraria</div>
            </div>

            <div class="hero-center">
                <p class="hero-eyebrow">
                    Not "Tool #9" · Zero Live Systems Touched
                    <button
                        type="button"
                        class="toggletip-btn"
                        popovertarget="tip-not-tool-9"
                        popovertargetaction="toggle"
                        aria-expanded="false"
                        aria-label="Explain Not Tool number 9 architecture"
                    >?</button>
                    <span id="tip-not-tool-9" class="toggletip-popover" popover="auto" role="tooltip">
                        <?= e($notTool9) ?>
                    </span>
                </p>

                <h1 class="hero-title">8 internal tools.<br>One calm control room.</h1>

                <p class="hero-subtitle">
                    A 60-second simulated preview of how Phase 1 stabilizes WordPress, OJS, Apps Scripts, and OpenAI model swaps on EU infrastructure — before ever considering a rebuild.
                </p>

                <div class="hero-ctas">
                    <button type="button" class="btn btn-ink btn-lg btn-pill" data-tab-jump="panel-ai">
                        Try AI 404 Failover
                    </button>
                    <button type="button" class="btn btn-soft btn-lg btn-pill" data-tab-jump="panel-roadmap">
                        Weeks 1–2 Plan
                    </button>
                </div>

                <div class="hero-hub-visual" aria-hidden="true">
                    <svg class="hub-connectors" viewBox="0 0 640 86" preserveAspectRatio="none">
                        <path class="hub-line" d="M 10,8 C 160,8 210,44 320,44" />
                        <path class="hub-line" d="M 10,32 C 150,32 220,44 320,44" />
                        <path class="hub-line" d="M 10,56 C 150,56 220,44 320,44" />
                        <path class="hub-line" d="M 10,80 C 160,80 210,44 320,44" />
                        <path class="hub-line" d="M 630,8 C 480,8 430,44 320,44" />
                        <path class="hub-line" d="M 630,32 C 490,32 420,44 320,44" />
                        <path class="hub-line" d="M 630,56 C 490,56 420,44 320,44" />
                        <path class="hub-line" d="M 630,80 C 480,80 430,44 320,44" />
                        <circle class="hub-node" cx="190" cy="30" r="3" />
                        <circle class="hub-node" cx="220" cy="40" r="3" />
                        <circle class="hub-node" cx="420" cy="40" r="3" />
                        <circle class="hub-node" cx="450" cy="30" r="3" />
                    </svg>
                    <div class="hero-hub-badge" title="EU Control Room Blueprint">
                        <svg viewBox="0 0 24 24" width="26" height="26" fill="none">
                            <path d="M5 7h14M5 12h10M5 17h14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
                        </svg>
                    </div>
                </div>
            </div>

            <div class="hero-orbit-col hero-orbit-right" aria-hidden="true">
                <div class="orbit-label">EU Monitoring &amp; AI</div>
                <div class="orbit-chip orbit-inv">Invoicing Web App</div>
                <div class="orbit-chip orbit-ai">Netlify Paper-Check</div>
                <div class="orbit-chip orbit-rem">Editorial Reminders</div>
                <div class="orbit-chip orbit-doi">Crossref / DOI Guard</div>
            </div>
        </section>
    </div>
</header>
