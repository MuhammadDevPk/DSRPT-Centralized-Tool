<?php

declare(strict_types=1);

/** @var array<string, mixed> $data */
$snapshot = is_array($data['snapshot'] ?? null) ? $data['snapshot'] : [];
$alerts = is_array($snapshot['alerts'] ?? null) ? $snapshot['alerts'] : [];
$incidents = is_array($snapshot['incidents'] ?? null) ? $snapshot['incidents'] : [];
$digest = is_array($snapshot['weekly_digest'] ?? null) ? $snapshot['weekly_digest'] : [];
$highlights = is_array($digest['highlights'] ?? null) ? $digest['highlights'] : [];
?>
<div class="maintainer-layout">
    <div class="digest-card">
        <div class="subpanel-header">
            <h3>Sara's Calm Monday Weekly Digest</h3>
            <span class="badge badge-healthy" id="digest-interruptions-badge">
                Sara Interruptions: <?= e((string) (is_int($digest['sara_interruptions'] ?? null) ? $digest['sara_interruptions'] : 0)) ?>
            </span>
        </div>
        <p class="muted">
            Recipient: <strong><?= e(is_string($digest['founder_name'] ?? null) ? $digest['founder_name'] : 'Sara') ?></strong> ·
            Real-Time Ops Owner: <strong><?= e(is_string($digest['maintainer_name'] ?? null) ? $digest['maintainer_name'] : 'Malik') ?></strong> ·
            Projected Monthly AI Cost: <strong class="mono" id="digest-projected-cost">€<?= e(is_string($digest['projected_monthly_eur'] ?? null) ? $digest['projected_monthly_eur'] : '0.00') ?></strong>
        </p>
        <ul class="digest-highlights" id="digest-highlights-list">
            <?php foreach ($highlights as $line): ?>
                <?php if (is_string($line)): ?>
                <li><?= e($line) ?></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>

        <h4>Recent Operational Incidents</h4>
        <ul class="incident-list" id="incident-timeline-list">
            <?php foreach ($incidents as $inc): ?>
                <?php
                if (!is_array($inc)) {
                    continue;
                }
                $incStatus = is_string($inc['status'] ?? null) ? $inc['status'] : 'resolved';
                ?>
                <li class="incident-item">
                    <span class="badge badge-inc-<?= e($incStatus) ?>"><?= e(strtoupper($incStatus)) ?></span>
                    <strong><?= e(is_string($inc['title'] ?? null) ? $inc['title'] : '') ?></strong>
                    <span class="muted"><?= e(is_string($inc['staff_impact'] ?? null) ? $inc['staff_impact'] : '') ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="alerts-ledger-card">
        <div class="subpanel-header">
            <h3>Maintainer-First Alert Ledger</h3>
            <span class="pill pill-calm">DB CHECK (sara_interrupted = 0)</span>
        </div>
        <div class="table-scroll">
            <table class="data-table">
                <caption class="visually-hidden">Maintainer-routed operational alerts ledger</caption>
                <thead>
                    <tr>
                        <th scope="col">Routed To</th>
                        <th scope="col">Channel</th>
                        <th scope="col">Service</th>
                        <th scope="col">Summary</th>
                        <th scope="col">Sara Pinged?</th>
                    </tr>
                </thead>
                <tbody id="alerts-tbody">
                    <?php foreach ($alerts as $alert): ?>
                        <?php if (is_array($alert)): ?>
                        <tr>
                            <td><strong><?= e(is_string($alert['routed_to'] ?? null) ? $alert['routed_to'] : 'Maintainer (Malik)') ?></strong></td>
                            <td><code><?= e(is_string($alert['channel_label'] ?? null) ? $alert['channel_label'] : '') ?></code></td>
                            <td><code><?= e(is_string($alert['service_slug'] ?? null) ? $alert['service_slug'] : '') ?></code></td>
                            <td><?= e(is_string($alert['summary'] ?? null) ? $alert['summary'] : '') ?></td>
                            <td><span class="badge badge-healthy">No (0)</span></td>
                        </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
