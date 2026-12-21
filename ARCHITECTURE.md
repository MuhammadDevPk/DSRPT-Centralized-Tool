# ARCHITECTURE.md — DSRPT Operations Control Room & Stabilization Blueprint

## 1. Architectural Philosophy
This application follows a **Laravel-inspired Core PHP 8.x MVC + Service + Repository architecture** with zero external runtime dependencies. Every boundary is explicit, testable in isolation, and ready for deployment on **Laravel Forge** (Nginx + PHP-FPM 8.3+ + HTTPS) or local PHP 8.5.2.

## 2. Directory Map & Layer Contracts
```text
DSRPT/
├── bin/               # CLI runner (bin/console) & zero-dependency test runner (bin/test)
├── bootstrap/         # PSR-4 autoloader (autoload.php) & explicit DI wiring (app.php)
├── config/            # Pure read-only PHP config arrays (app, security, services, ai_gateway)
├── database/          # SQLite SQL migrations & deterministic DSRPT baseline seeder
├── public/            # SOLE WEBROOT (index.php front controller + external CSS/JS assets)
├── resources/views/   # Pure HTML5 views (layouts, pages, partials) — zero extract(), e() only
├── routes/            # Explicit declarative web.php & api.php route maps
├── storage/           # Writable runtime SQLite WAL DB & redacted JSONL logs (outside public/)
├── app/
│   ├── Console/       # CLI Kernel, Commands/ (migrate, seed, reset, privacy:prune, verify:rules), Rules/
│   ├── DTOs/          # Immutable final readonly Data Transfer Objects
│   ├── Enums/         # Backed domain Enums
│   ├── Exceptions/    # Typed HTTP & domain Exception hierarchy
│   ├── Http/          # Request, Router, Pipeline, Middleware/, Requests/, Responses/, Controllers/
│   ├── Repositories/  # Persistence Contracts/ & Sqlite/ implementations
│   ├── Security/      # PiiPatternRegistry, PiiRedactor, CanaryAuditScanner, Session, CSRF, SSRF, PathGuard, Pruner
│   ├── Services/      # Pure domain & simulation services (HTTP-agnostic)
│   └── Support/       # Env, Config, Escaper, Json, Clock, StructuredLogger
└── tests/             # Unit/, Feature/, Security/ suites (native + PHPUnit compatible)
```

## 3. Strict Dependency Direction
Dependencies flow strictly **inward**:
`public/index.php` → `Middleware` → `Router` → `RequestValidator` → `Thin Controller` → `Service` → `RepositoryInterface` → `SqliteRepository`.
- **Controllers** (5–15 lines/action, max 20) ONLY validate input via `Http/Requests/*`, call one Service method, and return an immutable `Response`.
- **Services** contain all domain logic, alert routing invariants, and simulation orchestration, wrapped in `SqliteConnection::transaction()` (`BEGIN IMMEDIATE`) when updating multiple tables.
- **Views** receive a plain `$data` array (zero `extract()`), execute zero queries or calculations, and escape 100% of dynamic strings via `e()`.

## 4. Middleware Onion Pipeline Order
1. `RequestIdMiddleware` — stamps every request and response with a unique `X-Request-Id`.
2. `SecurityHeadersMiddleware` — generates per-request CSP nonce and attaches full OWASP ASVS L2 headers to **every** response (including 4xx/5xx error responses).
3. `ErrorHandlerMiddleware` — catches all exceptions, logs redacted Tier-1 metadata, and returns sanitized JSON/HTML with `X-Request-Id` (`APP_DEBUG=false` default).
4. `RateLimiterMiddleware` — enforces SQLite HMAC-keyed per-bucket rate limits (`429` + `Retry-After`) without ever storing raw IPs.
5. `CsrfProtectionMiddleware` — enforces `X-CSRF-Token` (`hash_equals()`) + `Sec-Fetch-Site` / `Origin` checks on all state-mutating endpoints.

## 5. Per-Session Isolated Demo State (Multi-Visitor Safety)
When deployed on a shared live URL (e.g., via Laravel Forge):
- Every browser session is assigned an opaque random 16-byte hex `demo_session_key` (Tier 1 metadata, zero PII).
- On first access, the visitor's workspace is lazily seeded to a calm **8/8 Healthy** DSRPT baseline inside a single `BEGIN IMMEDIATE` transaction.
- Multiple visitors (or pre-call testing by Malik) never collide or leave the live link in a broken red state for Sara.
- Clicking **Reset** resets only that visitor's session, and `RetentionPruner` automatically deletes inactive demo sessions older than **30 minutes** with `PRAGMA secure_delete = ON`.

## 6. Production "Not Tool #9" Tooling Map
| Simulated Blueprint Module | Real Production Stack (Weeks 1–2 on EU Infrastructure) |
| :--- | :--- |
| 8 Service Uptime, SSL & Apps Script Heartbeats | **Uptime Kuma** (self-hosted in Germany/EU) + Push Heartbeat URLs for Google Apps Scripts |
| Real-Time DSGVO-Safe Error Feed | **Sentry EU (`de.sentry.io`, Frankfurt)** with `before_send` PII scrubbing & zero stack-frame vars |
| Central EU AI Model Switchboard | **One tiny stateless EU AI proxy/router** (`eu.api.openai.com`, `"store": false`, ZDR, metadata-only logs) |
| Apps Script Code Safety & Secrets | **Git + `clasp`** version control + **`PropertiesService.getScriptProperties()`** (zero secrets in sheet/code) |
