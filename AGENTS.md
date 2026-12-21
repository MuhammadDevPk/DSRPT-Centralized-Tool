# AGENTS.md — Senior Core PHP 8.x & EU DSGVO Engineering Rules

> Mandatory contract for all engineers and AI agents working in this repository. Every rule below is enforceable via code review and automated checks (`php bin/console verify:rules` and `php bin/test`).

## 1. Mission & Positioning ("Not Tool #9")
- This repository is a **standalone, 100% simulated Core PHP 8.x stabilization blueprint** for **DSRPT UG (Berlin, `dsrpt-publishing.com`)**.
- It touches **zero** live DSRPT systems and stores **zero** real personal data or manuscripts.
- Every UI copy and architecture choice reinforces **Phase 1 Stabilization** using proven EU tools (**Uptime Kuma EU**, **Sentry Frankfurt `de.sentry.io`**, **one tiny stateless EU AI router**) with **Maintainer-First Alert Routing** (`Sara's Inbox: 0 interruptions`).
- Every fresh browser visitor operates in an isolated per-session SQLite workspace (`demo_session_key`) so concurrent viewers never collide and every fresh link click starts at **8/8 Healthy**.

## 2. Quantitative Code & Complexity Budgets
| Metric | Target | Hard Ceiling |
| :--- | :--- | :--- |
| Controller action length | 5–15 lines | **20 lines** |
| Service / Repository method length | ≤ 30 lines | **45 lines** |
| Class file length | ≤ 200 lines | **250 lines** |
| Cyclomatic complexity per method | ≤ 5 | **7** |
| Block indentation depth inside method | ≤ 2 levels | **3 levels** |
| Constructor dependencies | ≤ 4 | **5** |
| Method parameters | ≤ 3 | **4** (use a `final readonly` DTO) |
| View templates (`resources/views/`) | 0 queries / 0 business logic | Loops + `if` + `e()` only |

## 3. Strict PHP 8.x Standards (WHAT TO WRITE)
- Every `.php` file starts with `declare(strict_types=1);` on line 3.
- Follow **PER Coding Style 2.0/3.0** and **PSR-4** (1 class per file, 4 spaces, LF endings, sorted `use` imports, **no closing `?>`** in pure PHP files).
- Compatible with `"php": "^8.3"` and **100% zero-deprecation clean on PHP 8.5.2** under `error_reporting(E_ALL)`:
  - Explicit nullable syntax (`?string $x = null`), never implicit (`string $x = null`).
  - Canonical casts only: `(int)`, `(bool)`, `(float)`, `(string)`.
  - Use `final` on concrete classes, `final readonly` on DTOs/Requests/Responses, backed `enum`s for domain states, `#[\Override]` on interface implementations, `#[\SensitiveParameter]` on every secret/token/PII/prompt parameter, `json_validate()`, and `JSON_THROW_ON_ERROR`.
- Wire dependencies explicitly in `bootstrap/app.php` via constructor injection.
- Use SQLite WAL + `PRAGMA busy_timeout = 5000` + `PRAGMA foreign_keys = ON` + `PRAGMA synchronous = NORMAL` + `PRAGMA secure_delete = ON`, and wrap all write transactions in explicit **`BEGIN IMMEDIATE`**.

## 4. Forbidden Constructs (WHAT NEVER TO WRITE)
- **NEVER** use `eval()`, `extract()`, `compact()`, `global`, `$GLOBALS`, `$$var`, backticks, `unserialize()`, or `@` error suppression.
- **NEVER** use `md5()`, `sha1()`, `crc32()`, `rand()`, `mt_rand()`, or `uniqid()` for tokens, keys, or security identifiers — use `random_bytes()` and `hash_hmac('sha256', ...)`.
- **NEVER** use loose `==` / `!=`, `in_array()` without strict `true`, or `===` for secret/CSRF comparison (always use `hash_equals()`).
- **NEVER** access `$_GET`, `$_POST`, `$_REQUEST`, `$_COOKIE`, `$_SERVER`, or `$_SESSION` outside `app/Http/Request.php` and `app/Security/SessionManager.php`.
- **NEVER** call `echo`, `print`, `header()`, `http_response_code()`, `exit`, or `die` inside Controllers, Middleware, Services, or Repositories (only `Response::emit()` in `public/index.php` emits HTTP responses).
- **NEVER** use `var_dump()`, `print_r()`, `dd()`, or `phpinfo()`.
- **NEVER** interpolate variables into SQL strings or put `PDO` calls in Controllers or Views.
- **NEVER** output raw `<?= $var ?>` in HTML views (always `<?= e(...) ?>`), inline `<script>`/`<style>`/`on*=` handlers, external CDNs/Google Fonts, or `innerHTML` with dynamic data in JS.

## 5. EU / German DSGVO & Security Non-Negotiables
- See [SECURITY.md](SECURITY.md) for the complete Tier 0–3 data classification, 3-layer `PiiRedactor` rules, OWASP ASVS v5.0 Level 2 header/CSRF/SSRF/PathGuard requirements, and BlnBDI 72-hour breach protocol.
- **Zero Tier 2 (PII) or Tier 3 (unpublished manuscripts, double-blind reviewer identities, secrets)** may EVER be persisted in SQLite or `storage/logs/`.
- Every phase must pass its exit gate (`php -l`, `php bin/test`, and `php bin/console verify:rules` once Phase 10 is built) before moving to the next phase.
