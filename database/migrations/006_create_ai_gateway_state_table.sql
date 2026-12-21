-- 006: Central EU AI Model Switchboard state (DB-enforced EU host, store=false, ZDR)

CREATE TABLE IF NOT EXISTS ai_gateway_state (
    session_key TEXT PRIMARY KEY REFERENCES demo_sessions(session_key) ON DELETE CASCADE,
    active_model TEXT NOT NULL,
    backup_model TEXT NOT NULL,
    retired_model TEXT NULL,
    endpoint_host TEXT NOT NULL CHECK (endpoint_host = 'eu.api.openai.com'),
    store_disabled INTEGER NOT NULL DEFAULT 1 CHECK (store_disabled = 1),
    zdr_enforced INTEGER NOT NULL DEFAULT 1 CHECK (zdr_enforced = 1),
    failover_active INTEGER NOT NULL DEFAULT 0 CHECK (failover_active IN (0, 1)),
    daily_budget_eur_micros INTEGER NOT NULL CHECK (daily_budget_eur_micros > 0),
    daily_spent_eur_micros INTEGER NOT NULL DEFAULT 0 CHECK (daily_spent_eur_micros >= 0),
    updated_at TEXT NOT NULL
);
