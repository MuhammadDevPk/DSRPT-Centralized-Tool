-- 002: Monitored DSRPT internal service slots (Tier 0-1 operational metadata only)

CREATE TABLE IF NOT EXISTS services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_key TEXT NOT NULL REFERENCES demo_sessions(session_key) ON DELETE CASCADE,
    slug TEXT NOT NULL,
    name TEXT NOT NULL,
    category TEXT NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('healthy', 'degraded', 'critical')),
    production_tool_mapping TEXT NOT NULL,
    eu_residency_note TEXT NOT NULL,
    ssl_days_remaining INTEGER NULL,
    http_status INTEGER NOT NULL CHECK (http_status = 0 OR (http_status BETWEEN 100 AND 599)),
    sync_processed_count INTEGER NOT NULL CHECK (sync_processed_count >= 0),
    sync_expected_count INTEGER NOT NULL CHECK (sync_expected_count >= 0),
    sync_duration_sec INTEGER NOT NULL CHECK (sync_duration_sec >= 0),
    heartbeat_interval_min INTEGER NOT NULL CHECK (heartbeat_interval_min > 0),
    last_heartbeat_at TEXT NOT NULL,
    summary_note TEXT NOT NULL,
    clasp_git_managed INTEGER NOT NULL DEFAULT 0 CHECK (clasp_git_managed IN (0, 1)),
    updated_at TEXT NOT NULL,
    UNIQUE (session_key, slug)
);

CREATE INDEX IF NOT EXISTS idx_services_session_status
    ON services (session_key, status);
