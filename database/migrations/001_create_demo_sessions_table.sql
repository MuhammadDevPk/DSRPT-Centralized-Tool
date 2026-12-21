-- 001: Per-session isolated demo workspaces (Tier 1 opaque session keys; zero PII)
-- Deleting an inactive session cascades cleanly across all child operational tables.

CREATE TABLE IF NOT EXISTS demo_sessions (
    session_key TEXT PRIMARY KEY CHECK (
        length(session_key) BETWEEN 8 AND 64
        AND session_key NOT GLOB '*[^A-Za-z0-9_-]*'
    ),
    created_at TEXT NOT NULL,
    last_seen_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_demo_sessions_last_seen
    ON demo_sessions (last_seen_at);
