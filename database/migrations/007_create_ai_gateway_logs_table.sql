-- 007: Stateless zero-payload AI Gateway metadata logs (zero prompt/manuscript columns)

CREATE TABLE IF NOT EXISTS ai_gateway_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_key TEXT NOT NULL REFERENCES demo_sessions(session_key) ON DELETE CASCADE,
    request_id TEXT NOT NULL,
    tool_id TEXT NOT NULL,
    model_id TEXT NOT NULL,
    fallback_from_model TEXT NULL,
    status TEXT NOT NULL CHECK (status IN ('ok', 'failover_ok', 'upstream_404', 'circuit_open')),
    http_status INTEGER NOT NULL CHECK (http_status = 0 OR (http_status BETWEEN 100 AND 599)),
    latency_ms INTEGER NOT NULL CHECK (latency_ms >= 0),
    tokens INTEGER NOT NULL CHECK (tokens >= 0),
    cost_eur_micros INTEGER NOT NULL CHECK (cost_eur_micros >= 0),
    pii_redactions_applied INTEGER NOT NULL DEFAULT 0 CHECK (pii_redactions_applied >= 0),
    store_flag_false INTEGER NOT NULL DEFAULT 1 CHECK (store_flag_false = 1),
    endpoint_region TEXT NOT NULL CHECK (endpoint_region LIKE 'EU%'),
    created_at TEXT NOT NULL,
    UNIQUE (session_key, request_id)
);

CREATE INDEX IF NOT EXISTS idx_ai_logs_session_created
    ON ai_gateway_logs (session_key, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_ai_logs_session_tool_created
    ON ai_gateway_logs (session_key, tool_id, created_at DESC);
