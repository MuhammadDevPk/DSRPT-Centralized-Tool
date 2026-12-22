<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
$roadmap = is_array($snapshot['roadmap'] ?? null) ? $snapshot['roadmap'] : [];
$tiers = is_array($snapshot['data_tiers'] ?? null) ? $snapshot['data_tiers'] : [];
$compliance = is_array($snapshot['compliance'] ?? null) ? $snapshot['compliance'] : [];
$aiAct = is_array($compliance['eu_ai_act'] ?? null) ? $compliance['eu_ai_act'] : [];
$glossary = is_array($compliance['glossary'] ?? null) ? $compliance['glossary'] : [];
$blnbdiHelp = is_string($glossary['blnbdi'] ?? null)
    ? $glossary['blnbdi']
    : "BlnBDI is Berlin's official data protection authority; under GDPR, any confirmed personal-data breach must be reported within 72 hours.";
?>
<section id="module-governance" class="panel" aria-labelledby="heading-governance">
    <div class="panel-header">
        <div>
            <p class="section-eyebrow">Modules 4 &amp; 5 · Maintainer Ops, Weeks 1–2 Plan &amp; German DSGVO Governance</p>
            <h2 id="heading-governance">Operational Calm, Roadmap &amp; Compliance Proof</h2>
        </div>
    </div>

    <div class="tabs" data-tabs>
        <div class="tablist" role="tablist" aria-label="Operational governance views">
            <button type="button" role="tab" id="tab-alerts" aria-selected="true" tabindex="0" data-panel="panel-alerts">
                Maintainer Alerts &amp; Weekly Digest
            </button>
            <button type="button" role="tab" id="tab-roadmap" aria-selected="false" tabindex="-1" data-panel="panel-roadmap">
                Weeks 1–2 Stabilization Plan
            </button>
            <button type="button" role="tab" id="tab-dsgvo" aria-selected="false" tabindex="-1" data-panel="panel-dsgvo">
                DSGVO Data Tiers &amp; EU AI Act
            </button>
            <button type="button" role="tab" id="tab-stack" aria-selected="false" tabindex="-1" data-panel="panel-stack">
                Production Stack (Not Tool #9)
            </button>
        </div>

        <div id="panel-alerts" role="tabpanel" aria-labelledby="tab-alerts" tabindex="0">
            <div class="tab-panel-body">
                <?php require __DIR__ . '/maintainer_alerts_panel.php'; ?>
            </div>
        </div>

        <div id="panel-roadmap" role="tabpanel" aria-labelledby="tab-roadmap" hidden="until-found">
            <div class="tab-panel-body">
                <div class="roadmap-grid">
                    <?php foreach ($roadmap as $phase): ?>
                        <?php
                        if (!is_array($phase)) {
                            continue;
                        }
                        $status = is_string($phase['status'] ?? null) ? $phase['status'] : 'planned';
                        $items = is_array($phase['items'] ?? null) ? $phase['items'] : [];
                        ?>
                        <article class="roadmap-card roadmap-<?= e($status) ?>">
                            <div class="roadmap-top">
                                <span class="pill pill-eu"><?= e(is_string($phase['window_label'] ?? null) ? $phase['window_label'] : '') ?></span>
                                <span class="muted"><?= e(is_string($phase['owner'] ?? null) ? $phase['owner'] : '') ?></span>
                            </div>
                            <h3><?= e(is_string($phase['title'] ?? null) ? $phase['title'] : '') ?></h3>
                            <ul>
                                <?php foreach ($items as $item): ?>
                                    <?php if (is_string($item)): ?>
                                    <li><?= e($item) ?></li>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </ul>
                            <p class="roadmap-guardrail">
                                <strong>Safety Guardrail:</strong> <?= e(is_string($phase['risk_guardrail'] ?? null) ? $phase['risk_guardrail'] : '') ?>
                            </p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div id="panel-dsgvo" role="tabpanel" aria-labelledby="tab-dsgvo" hidden="until-found">
            <div class="tab-panel-body">
                <div class="table-scroll">
                    <table class="data-table">
                        <caption class="visually-hidden">DSRPT Tier 0 through Tier 3 DSGVO data classification matrix</caption>
                        <thead>
                            <tr>
                                <th scope="col">Data Tier</th>
                                <th scope="col">Examples</th>
                                <th scope="col">Ops Storage Policy</th>
                                <th scope="col">Legal Basis / Safeguard</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tiers as $tier): ?>
                                <?php
                                if (!is_array($tier)) {
                                    continue;
                                }
                                $allowed = ($tier['permitted_in_ops_storage'] ?? false) === true;
                                ?>
                                <tr>
                                    <td><strong><?= e(is_string($tier['label'] ?? null) ? $tier['label'] : '') ?></strong></td>
                                    <td><?= e(is_string($tier['examples'] ?? null) ? $tier['examples'] : '') ?></td>
                                    <td>
                                        <span class="badge <?= e($allowed ? 'badge-healthy' : 'badge-critical') ?>">
                                            <?= e($allowed ? 'Allowed (Minimized)' : 'Strictly Blocked') ?>
                                        </span>
                                    </td>
                                    <td><?= e(is_string($tier['legal_basis'] ?? null) ? $tier['legal_basis'] : '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="compliance-cards">
                    <article class="compliance-card">
                        <div class="heading-with-tip">
                            <h3>BlnBDI 72-Hour Breach Protocol</h3>
                            <button
                                type="button"
                                class="toggletip-btn"
                                popovertarget="tip-blnbdi"
                                popovertargetaction="toggle"
                                aria-expanded="false"
                                aria-label="Explain BlnBDI Berlin data protection authority"
                            >?</button>
                            <div id="tip-blnbdi" class="toggletip-popover" popover="auto" role="tooltip">
                                <?= e($blnbdiHelp) ?>
                            </div>
                        </div>
                        <p>
                            Because zero Tier 2 PII or Tier 3 unpublished manuscripts ever enter monitoring logs or SQLite, operational incidents remain low-risk while maintaining a documented 72-hour BlnBDI escalation runbook.
                        </p>
                    </article>

                    <article class="compliance-card">
                        <h3>EU AI Act Readiness (Art. 4, 5 &amp; 50)</h3>
                        <ul>
                            <li><strong>Art. 4:</strong> <?= e(is_string($aiAct['art_4'] ?? null) ? $aiAct['art_4'] : '') ?></li>
                            <li><strong>Art. 5 / GDPR Art. 22:</strong> <?= e(is_string($aiAct['art_5_and_gdpr_22'] ?? null) ? $aiAct['art_5_and_gdpr_22'] : '') ?></li>
                            <li><strong>Art. 50:</strong> <?= e(is_string($aiAct['art_50'] ?? null) ? $aiAct['art_50'] : '') ?></li>
                        </ul>
                    </article>
                </div>
            </div>
        </div>

        <div id="panel-stack" role="tabpanel" aria-labelledby="tab-stack" hidden="until-found">
            <div class="tab-panel-body">
                <div class="table-scroll">
                    <table class="data-table">
                        <caption class="visually-hidden">Mapping from simulated blueprint modules to real EU production tools</caption>
                        <thead>
                            <tr>
                                <th scope="col">Blueprint Module</th>
                                <th scope="col">Real Weeks 1–2 Production Stack (EU)</th>
                                <th scope="col">Why Not a Custom App?</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>8 Service Checks &amp; Apps Script Heartbeats</td>
                                <td><strong>Uptime Kuma</strong> (self-hosted Germany/EU) + Push Heartbeat URLs</td>
                                <td>Battle-tested open-source monitor — zero custom dashboard maintenance.</td>
                            </tr>
                            <tr>
                                <td>GDPR-Scrubbed Error Feed</td>
                                <td><strong>Sentry EU (de.sentry.io, Frankfurt)</strong> + <code>before_send</code> PII scrubber</td>
                                <td>EU data residency, signed AVV/DPA, zero manuscript or reviewer leaks.</td>
                            </tr>
                            <tr>
                                <td>Central EU AI Model Switchboard</td>
                                <td><strong>One tiny stateless EU router</strong> (<code>eu.api.openai.com</code>, <code>store: false</code>, ZDR)</td>
                                <td>Single model swap for all tools without editing 8 scripts; metadata-only logs.</td>
                            </tr>
                            <tr>
                                <td>Apps Script Rollback &amp; Secrets</td>
                                <td><strong>Git + <code>clasp</code></strong> + <code>PropertiesService.getScriptProperties()</code></td>
                                <td>Instant 1-click rollback on messy Apps Scripts; zero keys inside Sheets.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>
