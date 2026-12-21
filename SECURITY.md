# SECURITY.md — EU/German DSGVO & OWASP ASVS v5.0 Level 2 Specification

**Target Jurisdiction:** Germany / European Union (DSRPT UG, Berlin — supervisory authority: **BlnBDI**, *Berliner Beauftragte für Datenschutz und Informationsfreiheit*).  
**Regulatory Baseline (2025–2026):** EU GDPR (DSGVO), German BDSG, German GeschGehG (Trade Secrets Act), EU AI Act (Reg. (EU) 2024/1689 & Digital Omnibus Reg. (EU) 2026/1744), OWASP ASVS v5.0 Level 2.

---

## 1. Four-Tier Data Classification
| Tier | Name | Examples | Permitted in Ops DB / Logs? |
| :--- | :--- | :--- | :--- |
| **Tier 0** | Public Operational Metadata | Journal slugs, service health status, HTTP codes, latency ms, aggregate counters | Yes |
| **Tier 1** | Internal Operational Data | Tool IDs, model IDs, sync counts (`304/304`), opaque `demo_session_key`, scrubbed error codes | Yes (strict TTLs) |
| **Tier 2** | Restricted Personal Data (DSGVO Art. 4(1)) | Author names, emails, ORCIDs, affiliations, IBAN/billing data, client IPs | **NEVER** |
| **Tier 3** | Strictly Confidential Academic & Secrets | Unpublished manuscripts, abstracts, peer reviews, **double-blind reviewer identities** (Art. 15(4) GDPR / § 29(1) BDSG), API keys/tokens | **NEVER** |

## 2. Three-Layer `PiiRedactor` & Zero-Payload AI Gateway
All application logs (`storage/logs/app.log`) and Sentry EU error events pass through `App\Security\PiiRedactor`:
1. **Layer 1 — Key Denylist:** Case-insensitive scrubbing of keys containing `email`, `author`, `reviewer`, `iban`, `orcid`, `manuscript`, `abstract`, `prompt`, `completion`, `payload`, `token`, `secret`, `api_key`, `authorization`, `cookie`, `password`, `ip`, `phone`, `address`.
2. **Layer 2 — Regex Scrubbing:** Replaces OpenAI/API keys (`sk-...`), Bearer/JWT tokens, emails, ORCIDs, EU/DE IBANs, IPv4/IPv6, phone numbers, and person attributions (`Author:`, `Reviewer #2:`, `Dr./Prof. ...`).
3. **Layer 3 — Anti-Manuscript Blob Cap & Log Injection Defense:** Hard-caps arbitrary free-text log strings at **256 bytes** (`[REDACTED:BLOB_CAP_256B]`) and neutralizes `\r`, `\n`, and ASCII control characters.

**Stateless EU AI Gateway Invariants:**
- Upstream host statically locked to `eu.api.openai.com` (requires a signed OpenAI API DPA + EU-resident API Project + Zero Data Retention in production).
- Outbound payloads unconditionally force `"store": false` and No-Training/ZDR policy.
- Gateway logs store **only** allowlisted operational metadata (`request_id`, `tool_id`, `model_id`, `status`, `http_status`, `latency_ms`, `tokens`, `cost_eur_micros`, `pii_redactions_applied`). Zero prompt or manuscript columns exist in the SQLite schema.

## 3. OWASP ASVS v5.0 Level 2 Core PHP Hardening
- **Webroot Isolation:** `public/` is the sole exposed webroot; `.env`, `storage/`, `app/`, `config/`, `database/` stay outside `public/`.
- **Security Headers (on 200 and all 4xx/5xx errors):**
  - `Content-Security-Policy` with per-request cryptographic nonce (`base64_encode(random_bytes(16))`), **zero** `'unsafe-inline'`/`'unsafe-eval'`, **zero** third-party CDNs or Google Fonts.
  - `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`, `Cross-Origin-Resource-Policy: same-origin`, `Cache-Control: no-store, max-age=0`, HTTPS-only `Strict-Transport-Security`, and `X-Powered-By` removed.
- **CSRF & Sessions:** 256-bit CSRF synchronizer token compared via `hash_equals()`, Fetch Metadata (`Sec-Fetch-Site`) + `Origin` checks, `HttpOnly`, `SameSite=Strict`, `use_strict_mode=1`, `use_only_cookies=1`, HTTPS-conditional `Secure` + `__Host-` cookie prefix.
- **Input & Resource Limits:** Strict Request DTO key allowlists (`422`), valid UTF-8 & zero null-byte checks, `Content-Type: application/json` (`415`), 16 KB JSON byte cap (`413`), `json_validate()` (`400`), HMAC-keyed SQLite rate limiting (`429` + `Retry-After`).
- **Database & Secrets:** PDO prepared statements only (`PDO::ATTR_EMULATE_PREPARES => false`), `PRAGMA secure_delete = ON`, `#[\SensitiveParameter]` on every secret/PII/prompt parameter, SSRF static host allowlist, `realpath()` + trailing `DIRECTORY_SEPARATOR` path boundary checks.

## 4. Production AVV/DPA Matrix & BlnBDI 72-Hour Breach Runbook
- **Executed Art. 28 AVV/DPAs Required Before Production Use:** EU VPS host (Germany, e.g., Hetzner), OpenAI API DPA (EU project + ZDR), Sentry EU DPA (`de.sentry.io` explicit opt-in), Google Workspace CDPA (Apps Script V8 + `PropertiesService`), Netlify DPA (Frankfurt pinning or German VPS migration).
- **EU AI Act Alignment:** Art. 4 staff AI literacy SOPs, Art. 5 / GDPR Art. 22 strict human-in-the-loop (never solely automated acceptance/rejection), Art. 50 AI transparency labels.
- **72-Hour Breach Protocol (Art. 33/34 GDPR):** Detect via Maintainer alerts → contain & revoke affected scoped tool token within 1 hour → assess Tier 2/3 impact with DSRPT leadership → if personal data confidentiality/integrity is compromised, notify **BlnBDI** within **72 hours** (and affected authors/reviewers if high risk) and record in VVT (Art. 30).

## 5. Plain-English Glossary (Executive Reference)
- **BlnBDI:** Berlin's official data protection authority — under GDPR, any confirmed personal-data breach must be reported to them within 72 hours.
- **`eu.api.openai.com` & `"store": false`:** OpenAI's European data-residency API endpoint and no-storage request flag, ensuring prompts stay in the EU and aren't stored or used for training (paired with a signed OpenAI API Data Processing Agreement).
- **Double-Blind Peer Review Isolation (§ 29(1) BDSG / Art. 15(4) GDPR):** Keeping reviewer identities strictly separated from manuscript and author records across all operations tools, logs, and dashboards.
