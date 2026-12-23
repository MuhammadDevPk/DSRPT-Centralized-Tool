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
<section id="module-governance" aria-labelledby="heading-governance">
    <div class="section-head-row">
        <div>
            <h2 id="heading-governance">Weeks 1–2 Stabilization Plan &amp; DSGVO Governance</h2>
            <p class="section-sub">
                Stabilize existing tools first with boring EU infrastructure, version control via <code>clasp</code> + Git, and 1-page runbooks — zero premature rebuilds.
            </p>
        </div>
    </div>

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
                    <strong>Guardrail:</strong> <?= e(is_string($phase['risk_guardrail'] ?? null) ? $phase['risk_guardrail'] : '') ?>
                </p>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="subpanel-header">
        <h3>DSGVO Tier 0–3 Data Classification Matrix</h3>
        <span class="pill pill-calm">Berlin · BDSG &amp; GeschGehG</span>
    </div>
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
                        <td class="cell-nowrap"><strong><?= e(is_string($tier['label'] ?? null) ? $tier['label'] : '') ?></strong></td>
                        <td><?= e(is_string($tier['examples'] ?? null) ? $tier['examples'] : '') ?></td>
                        <td class="cell-nowrap">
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
                Because zero Tier 2 PII or Tier 3 unpublished manuscripts ever enter monitoring logs or SQLite, operational incidents stay low-risk while keeping a documented 72-hour BlnBDI escalation runbook.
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

    <div class="subpanel-header">
        <h3>Production Stack Mapping (Not Tool #9)</h3>
        <span class="pill pill-eu">Proven EU Infrastructure</span>
    </div>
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
                    <td class="cell-nowrap">8 Service Checks &amp; Heartbeats</td>
                    <td><strong>Uptime Kuma</strong> (Germany/EU) + Push Heartbeat URLs</td>
                    <td>Battle-tested open-source monitor — zero custom dashboard maintenance.</td>
                </tr>
                <tr>
                    <td class="cell-nowrap">GDPR-Scrubbed Error Feed</td>
                    <td><strong>Sentry EU (de.sentry.io, Frankfurt)</strong> + <code>before_send</code></td>
                    <td>EU data residency, signed AVV/DPA, zero manuscript or reviewer leaks.</td>
                </tr>
                <tr>
                    <td class="cell-nowrap">Central EU AI Switchboard</td>
                    <td><strong>One tiny stateless EU router</strong> (<code>eu.api.openai.com</code>, <code>store: false</code>)</td>
                    <td>Single model swap for all tools without editing 8 scripts.</td>
                </tr>
                <tr>
                    <td class="cell-nowrap">Apps Script Rollback &amp; Secrets</td>
                    <td><strong>Git + <code>clasp</code></strong> + <code>PropertiesService</code></td>
                    <td>Instant 1-click rollback on Apps Scripts; zero keys in Sheets.</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>
