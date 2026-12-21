<?php

declare(strict_types=1);

return [
    'endpoint_host' => 'eu.api.openai.com',
    'endpoint_url' => 'https://eu.api.openai.com/v1/responses',
    'endpoint_region' => 'EU (eu.api.openai.com)',
    'store_disabled' => true,
    'zdr_enforced' => true,
    'default_active_model' => 'gpt-4.1-mini-eu',
    'default_backup_model' => 'gpt-4o-mini-eu',
    'daily_budget_eur_micros' => 5000000, // EUR 5.00 daily safety cap
    'models' => [
        'gpt-4.1-mini-eu' => [
            'id' => 'gpt-4.1-mini-eu',
            'label' => 'GPT-4.1 Mini (EU Residency · ZDR)',
            'cost_per_1k_tokens_eur_micros' => 450,
            'default_latency_ms' => 410,
            'zdr_supported' => true,
        ],
        'gpt-4o-mini-eu' => [
            'id' => 'gpt-4o-mini-eu',
            'label' => 'GPT-4o Mini (EU Residency · ZDR Backup)',
            'cost_per_1k_tokens_eur_micros' => 320,
            'default_latency_ms' => 360,
            'zdr_supported' => true,
        ],
        'gpt-4.1-eu' => [
            'id' => 'gpt-4.1-eu',
            'label' => 'GPT-4.1 Standard (EU Residency · ZDR)',
            'cost_per_1k_tokens_eur_micros' => 2100,
            'default_latency_ms' => 680,
            'zdr_supported' => true,
        ],
    ],
    'connected_tools' => [
        'netlify-paper-check' => [
            'label' => 'Netlify Paper-Check Tool',
            'daily_request_quota' => 250,
            'typical_tokens' => 820,
        ],
        'master-papers-sheet' => [
            'label' => 'Master Papers Sheet (Apps Script)',
            'daily_request_quota' => 200,
            'typical_tokens' => 540,
        ],
        'editorial-reminders' => [
            'label' => 'Editorial Reminder Script',
            'daily_request_quota' => 150,
            'typical_tokens' => 310,
        ],
    ],
];
