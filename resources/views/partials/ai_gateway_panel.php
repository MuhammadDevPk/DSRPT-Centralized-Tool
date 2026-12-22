<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
$ai = is_array($snapshot['ai_gateway'] ?? null) ? $snapshot['ai_gateway'] : [];
$state = is_array($ai['state'] ?? null) ? $ai['state'] : [];
$models = is_array($ai['models'] ?? null) ? $ai['models'] : [];
$quotas = is_array($ai['tool_quotas'] ?? null) ? $ai['tool_quotas'] : [];
$logs = is_array($ai['logs'] ?? null) ? $ai['logs'] : [];
$compliance = is_array($snapshot['compliance'] ?? null) ? $snapshot['compliance'] : [];
$glossary = is_array($compliance['glossary'] ?? null) ? $compliance['glossary'] : [];

$activeModel = is_string($state['active_model'] ?? null) ? $state['active_model'] : 'gpt-4.1-mini-eu';
$backupModel = is_string($state['backup_model'] ?? null) ? $state['backup_model'] : 'gpt-4o-mini-eu';
$retiredModel = is_string($state['retired_model'] ?? null) ? $state['retired_model'] : null;
$failoverActive = ($state['failover_active'] ?? false) === true;
$spentEur = is_string($state['daily_spent_eur'] ?? null) ? $state['daily_spent_eur'] : '0.00';
$budgetEur = is_string($state['daily_budget_eur'] ?? null) ? $state['daily_budget_eur'] : '5.00';
$budgetPct = is_float($state['budget_percent_used'] ?? null) || is_int($state['budget_percent_used'] ?? null)
    ? (float) $state['budget_percent_used']
    : 0.0;
$zdrHelp = is_string($glossary['eu_openai_zdr'] ?? null)
    ? $glossary['eu_openai_zdr']
    : 'eu.api.openai.com with "store": false routes requests to OpenAI\'s EU endpoint without storing prompts or training models (paired with a signed OpenAI API DPA).';
?>
<section id="module-ai-gateway" class="panel panel-featured" aria-labelledby="heading-ai-gateway">
    <div class="panel-header">
        <div>
            <p class="section-eyebrow">Module 2 · Centerpiece — Stateless EU AI Router &amp; Switchboard</p>
            <h2 id="heading-ai-gateway">One Switchboard Instead of Editing 8 Scripts</h2>
            <p class="panel-subtitle">
                Tools call one tiny stateless EU proxy instead of hardcoding OpenAI model IDs. A retired model auto-fails over with zero staff downtime — and one dropdown updates every tool at once.
            </p>
        </div>
        <div class="policy-badges">
            <span class="pill pill-eu">eu.api.openai.com</span>
            <span class="pill pill-eu">"store": false</span>
            <span class="pill pill-eu">ZDR · No Training</span>
            <button
                type="button"
                class="toggletip-btn"
                popovertarget="tip-eu-openai"
                popovertargetaction="toggle"
                aria-expanded="false"
                aria-label="Explain EU OpenAI endpoint and store false flag"
            >?</button>
            <div id="tip-eu-openai" class="toggletip-popover" popover="auto" role="tooltip">
                <?= e($zdrHelp) ?>
            </div>
        </div>
    </div>

    <div class="ai-layout">
        <div class="ai-controls-col">
            <div class="state-summary-grid">
                <div class="mini-stat">
                    <span class="mini-stat-label">Active Model</span>
                    <strong class="mono" id="ai-active-model"><?= e($activeModel) ?></strong>
                </div>
                <div class="mini-stat">
                    <span class="mini-stat-label">Hot EU Backup</span>
                    <strong class="mono" id="ai-backup-model"><?= e($backupModel) ?></strong>
                </div>
                <div class="mini-stat">
                    <span class="mini-stat-label">Failover State</span>
                    <strong id="ai-failover-status">
                        <?= e($failoverActive ? 'Auto-Failover Active' : 'Normal Primary Routing') ?>
                    </strong>
                </div>
                <div class="mini-stat">
                    <span class="mini-stat-label">Retired Model</span>
                    <strong class="mono" id="ai-retired-model"><?= e($retiredModel ?? 'None') ?></strong>
                </div>
            </div>

            <div class="control-card">
                <h3>A. Simulate Discontinued OpenAI Model (HTTP 404)</h3>
                <p class="muted">
                    Triggers an upstream <code>404 model_not_found</code> on the selected tool, catches it in the EU router, retries on backup immediately, and sends one alert to the Maintainer.
                </p>
                <div class="inline-form">
                    <label for="ai-tool-select">Calling Tool</label>
                    <select id="ai-tool-select" class="select-input">
                        <?php foreach ($quotas as $tool): ?>
                            <?php if (is_array($tool)): ?>
                            <option value="<?= e(is_string($tool['tool_id'] ?? null) ? $tool['tool_id'] : '') ?>">
                                <?= e(is_string($tool['label'] ?? null) ? $tool['label'] : '') ?>
                            </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-warning" id="btn-ai-failover" data-action="ai-failover">
                        Simulate Retired Model 404 → Auto-Failover
                    </button>
                </div>
            </div>

            <div class="control-card">
                <h3>B. 1-Dropdown Global Model Swap (0 Script Edits)</h3>
                <p class="muted">
                    Updates Netlify Paper-Check, Master Papers Sheet, and Editorial Reminders simultaneously and records verification metadata pings.
                </p>
                <div class="inline-form">
                    <label for="ai-model-select">Approved EU Model</label>
                    <select id="ai-model-select" class="select-input">
                        <?php foreach ($models as $modelId => $meta): ?>
                            <?php
                            if (!is_string($modelId) || !is_array($meta)) {
                                continue;
                            }
                            $label = is_string($meta['label'] ?? null) ? $meta['label'] : $modelId;
                            ?>
                            <option value="<?= e($modelId) ?>"<?php if ($modelId === $activeModel): ?> selected<?php endif; ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-primary" id="btn-ai-swap" data-action="ai-swap">
                        Swap Model Globally
                    </button>
                </div>
            </div>

            <div class="budget-card">
                <div class="budget-header">
                    <span>Daily EUR Safety Cap (Circuit Breaker)</span>
                    <strong class="mono" id="ai-budget-readout">€<?= e($spentEur) ?> / €<?= e($budgetEur) ?></strong>
                </div>
                <progress
                    id="ai-budget-progress"
                    class="budget-progress"
                    max="100"
                    value="<?= e((string) round($budgetPct, 2)) ?>"
                ></progress>
                <ul class="quota-list" id="ai-tool-quotas">
                    <?php foreach ($quotas as $tool): ?>
                        <?php if (is_array($tool)): ?>
                        <li>
                            <span><?= e(is_string($tool['label'] ?? null) ? $tool['label'] : '') ?></span>
                            <code class="mono">
                                <?= e((string) (is_int($tool['requests_24h'] ?? null) ? $tool['requests_24h'] : 0)) ?>
                                /
                                <?= e((string) (is_int($tool['daily_quota'] ?? null) ? $tool['daily_quota'] : 200)) ?> req/24h
                            </code>
                        </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="ai-logs-col">
            <div class="subpanel-header">
                <h3>Stateless EU Gateway Log (Metadata Only)</h3>
                <span class="pill pill-calm">0 Prompts · 0 Manuscripts Logged</span>
            </div>
            <div class="table-scroll">
                <table class="data-table">
                    <caption class="visually-hidden">Recent stateless EU AI gateway metadata logs</caption>
                    <thead>
                        <tr>
                            <th scope="col">Tool</th>
                            <th scope="col">Model</th>
                            <th scope="col">Status</th>
                            <th scope="col">HTTP</th>
                            <th scope="col">Latency</th>
                            <th scope="col">Tokens</th>
                        </tr>
                    </thead>
                    <tbody id="ai-logs-tbody">
                        <?php foreach ($logs as $log): ?>
                            <?php
                            if (!is_array($log)) {
                                continue;
                            }
                            $logStatus = is_string($log['status'] ?? null) ? $log['status'] : 'ok';
                            $logLabel = is_string($log['status_label'] ?? null) ? $log['status_label'] : 'OK';
                            ?>
                            <tr>
                                <td><code><?= e(is_string($log['tool_id'] ?? null) ? $log['tool_id'] : '') ?></code></td>
                                <td><code><?= e(is_string($log['model_id'] ?? null) ? $log['model_id'] : '') ?></code></td>
                                <td><span class="badge badge-log-<?= e($logStatus) ?>"><?= e($logLabel) ?></span></td>
                                <td><?= e((string) (is_int($log['http_status'] ?? null) ? $log['http_status'] : 200)) ?></td>
                                <td><?= e((string) (is_int($log['latency_ms'] ?? null) ? $log['latency_ms'] : 0)) ?> ms</td>
                                <td><?= e((string) (is_int($log['tokens'] ?? null) ? $log['tokens'] : 0)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
