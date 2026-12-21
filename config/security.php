<?php

declare(strict_types=1);

use App\Support\Env;

return [
    'session' => [
        'cookie_name_http' => 'dsrpt_ops_sid',
        'cookie_name_https' => '__Host-dsrpt_ops_sid',
        'cookie_secure' => Env::string('SESSION_COOKIE_SECURE', 'auto'),
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'trust_proxy_https' => Env::bool('TRUST_PROXY_HTTPS', false),
    ],
    'rate_limit' => [
        'hmac_key' => Env::secret('RATE_LIMIT_HMAC_KEY', 'local-dev-ephemeral-hmac-key-rotate-in-production-64chars'),
        'buckets' => [
            'web_read' => ['limit' => 120, 'window_seconds' => 60],
            'health_read' => ['limit' => 180, 'window_seconds' => 60],
            'api_read' => ['limit' => 120, 'window_seconds' => 60],
            'api_write' => ['limit' => 40, 'window_seconds' => 60],
            'api_reset' => ['limit' => 20, 'window_seconds' => 60],
        ],
    ],
    'request' => [
        'max_json_bytes' => 16384,
        'max_reset_bytes' => 4096,
        'max_json_depth' => 16,
    ],
    'headers' => [
        'referrer_policy' => 'no-referrer',
        'permissions_policy' => 'geolocation=(), microphone=(), camera=(), payment=(), usb=(), browsing-topics=()',
        'hsts_max_age' => 31536000,
    ],
    'retention' => [
        'error_events_days' => 30,
        'ai_gateway_logs_days' => 30,
        'alerts_days' => 30,
        'incidents_days' => 90,
        'rate_limits_seconds' => 3600,
        'demo_session_inactive_minutes' => max(5, Env::int('DEMO_SESSION_TTL_MINUTES', 30)),
    ],
    'ssrf' => [
        'allowed_hosts' => [
            'eu.api.openai.com',
            'de.sentry.io',
        ],
        'connect_timeout_seconds' => 3,
        'request_timeout_seconds' => 10,
    ],
];
