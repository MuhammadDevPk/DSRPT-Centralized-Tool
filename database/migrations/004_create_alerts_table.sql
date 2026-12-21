-- 004: Maintainer-first alert ledger (DB-enforced sara_interrupted = 0; 30-day TTL)

CREATE TABLE IF NOT EXISTS alerts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_key TEXT NOT NULL REFERENCES demo_sessions(session_key) ON DELETE CASCADE,
    dedupe_key TEXT NOT NULL,
    service_slug TEXT NOT NULL,
    severity TEXT NOT NULL CHECK (severity IN ('info', 'warning', 'critical')),
    channel TEXT NOT NULL CHECK (channel IN ('maintainer_pager', 'maintainer_email', 'weekly_digest')),
    routed_to TEXT NOT NULL,
    sara_interrupted INTEGER NOT NULL DEFAULT 0 CHECK (sara_interrupted = 0),
    summary TEXT NOT NULL,
    created_at TEXT NOT NULL,
    FOREIGN KEY (session_key, service_slug) REFERENCES services(session_key, slug) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_alerts_session_created
    ON alerts (session_key, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_alerts_session_dedupe
    ON alerts (session_key, dedupe_key, created_at DESC);
