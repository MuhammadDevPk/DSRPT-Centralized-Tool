# DSRPT Operations Control Room & Stabilization Blueprint

A standalone, **100% simulated Core PHP 8.x** interactive stabilization blueprint built for **DSRPT UG (Berlin)** (`dsrpt-publishing.com`).

> **Not Tool #9:** This interactive blueprint touches zero live DSRPT systems or confidential manuscripts. In production (Weeks 1–2), each module maps directly onto battle-tested EU tooling (**Uptime Kuma EU**, **Sentry Frankfurt `de.sentry.io`**, and **one tiny stateless EU AI router**) with **Maintainer-First Alert Routing** (`Sara's Inbox: 0 interruptions`).

## Monitored DSRPT Portfolio (Simulated Stand-In Data)
- **WordPress (4 Journal Sites):** *Journal of Circular Economy*, *Journal of Sustainability*, *Public Policy Journal*, *Business Administration Journal*
- **Open Journal Systems (PHP Backend):** ~304 active papers, handling editors, editorial assistants, up to 50 reviewers/paper, DOI guard
- **Master Papers Sheet + Google Apps Script:** OJS API sync heartbeat, 6-minute execution limit tracking, `PropertiesService` & `clasp`+Git
- **Finance Sheet + Apps Script:** Peer-reviewer honoraria & payment tracker
- **Invoicing Web App**, **Netlify Paper-Check Tool**, **Editorial Reminder Script**, and **Crossref / DOI Metadata Check Script**

## Local Quickstart (No XAMPP / WAMP / Docker Needed — PHP 8.3–8.5)
macOS / Linux / Windows PHP comes with its own built-in web server and SQLite WAL driver — zero Apache, MySQL, XAMPP, or Composer runtime dependencies required:

```bash
cp .env.example .env
php bin/console migrate
php bin/console seed --fresh
php bin/console verify:rules
php bin/test
php -d expose_php=0 -d display_errors=0 -S 127.0.0.1:8080 -t public public/index.php
```
Then open `http://127.0.0.1:8080` in your browser (press `Ctrl+C` in the terminal to stop).

## Deploying on Laravel Forge (EU Server + HTTPS)
This app is designed to deploy cleanly on **Laravel Forge** (Nginx + PHP-FPM 8.3+ + Let's Encrypt SSL) in under 2 minutes:

1. **Create Site in Forge:**
   - **Web Directory:** `/public` (sole exposed webroot; `.env` and `storage/` remain outside `public/`).
   - **PHP Version:** PHP `8.3`, `8.4`, or `8.5` with `pdo_sqlite`, `mbstring`, `openssl`, `json`.
   - **SSL:** Enable **Let's Encrypt** HTTPS (automatically enables `HSTS` and `__Host-` Secure session cookies when `SESSION_COOKIE_SECURE=auto`).
2. **Environment (`.env` in Forge Site → Environment):**
   ```ini
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-demo-domain.eu
   APP_TIMEZONE=Europe/Berlin
   RATE_LIMIT_HMAC_KEY=<generate 64 hex chars via: php -r "echo bin2hex(random_bytes(32));">
   SESSION_COOKIE_SECURE=auto
   TRUST_PROXY_HTTPS=true
   DEMO_SESSION_TTL_MINUTES=30
   ```
3. **Forge Deploy Script:**
   ```bash
   cd $FORGE_SITE_PATH
   git pull origin $FORGE_SITE_BRANCH

   # Optional if Composer is enabled (zero runtime deps; regenerates optimized classmap)
   $FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

   mkdir -p storage/data storage/logs
   chmod 750 storage storage/data storage/logs

   php bin/console migrate
   php bin/console privacy:prune

   ( flock -w 10 9 || exit 1
       echo 'Reloading PHP-FPM...'
       sudo -S service $FORGE_PHP_FPM reload
   ) 9>/tmp/fpmlock
   ```
4. **Optional Forge Scheduled Job (Every 15 Minutes):**
   ```bash
   php /home/forge/your-demo-domain.eu/bin/console privacy:prune
   ```
   *(Every browser visitor automatically receives an isolated per-session workspace starting at 8/8 Healthy, and inactive sessions auto-prune after 30 minutes.)*

## Quality Gates
- `php bin/test` — Zero-dependency Unit, Feature & Security tests (all warnings/deprecations fail tests on PHP 8.5.2).
- `php bin/console verify:rules` — Automated AST/token architecture, line/complexity budget, view purity & DSGVO canary scanner (Phase 10).
- See [AGENTS.md](AGENTS.md), [ARCHITECTURE.md](ARCHITECTURE.md), and [SECURITY.md](SECURITY.md) for complete standards.
