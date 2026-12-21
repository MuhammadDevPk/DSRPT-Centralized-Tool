-- 008: HMAC-keyed rate-limit buckets (zero raw IP addresses ever persisted; 1-hour TTL)

CREATE TABLE IF NOT EXISTS rate_limits (
    bucket_key TEXT PRIMARY KEY,
    hit_count INTEGER NOT NULL CHECK (hit_count >= 0),
    window_reset_at INTEGER NOT NULL CHECK (window_reset_at > 0)
);

CREATE INDEX IF NOT EXISTS idx_rate_limits_window
    ON rate_limits (window_reset_at);
