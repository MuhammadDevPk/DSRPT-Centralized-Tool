-- 003: Operational incident timeline (Tier 1 metadata; 90-day retention TTL)

CREATE TABLE IF NOT EXISTS incidents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_key TEXT NOT NULL REFERENCES demo_sessions(session_key) ON DELETE CASCADE,
    incident_code TEXT NOT NULL,
    service_slug TEXT NOT NULL,
    severity TEXT NOT NULL CHECK (severity IN ('info', 'warning', 'critical')),
    status TEXT NOT NULL CHECK (status IN ('open', 'mitigated', 'resolved')),
    title TEXT NOT NULL,
    operational_detail TEXT NOT NULL,
    staff_impact TEXT NOT NULL,
    opened_at TEXT NOT NULL,
    resolved_at TEXT NULL,
    UNIQUE (session_key, incident_code),
    FOREIGN KEY (session_key, service_slug) REFERENCES services(session_key, slug) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_incidents_session_opened
    ON incidents (session_key, opened_at DESC);
