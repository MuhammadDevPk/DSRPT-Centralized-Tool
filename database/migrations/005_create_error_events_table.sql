-- 005: Redacted Sentry Frankfurt error feed (DB-enforced de.sentry.io + Tier 0/1 only)

CREATE TABLE IF NOT EXISTS error_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_key TEXT NOT NULL REFERENCES demo_sessions(session_key) ON DELETE CASCADE,
    event_id TEXT NOT NULL,
    service_slug TEXT NOT NULL,
    scenario_code TEXT NOT NULL,
    dsn_region TEXT NOT NULL CHECK (dsn_region = 'de.sentry.io'),
    exception_class TEXT NOT NULL,
    sanitized_message TEXT NOT NULL,
    sanitized_context_json TEXT NOT NULL,
    redactions_applied INTEGER NOT NULL CHECK (redactions_applied >= 0),
    data_tier TEXT NOT NULL CHECK (data_tier IN ('tier_0_public', 'tier_1_operational')),
    created_at TEXT NOT NULL,
    UNIQUE (session_key, event_id),
    FOREIGN KEY (session_key, service_slug) REFERENCES services(session_key, slug) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_error_events_session_created
    ON error_events (session_key, created_at DESC);
