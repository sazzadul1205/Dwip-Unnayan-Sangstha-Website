# Development Workflow (Agent Guide)

Step-by-step operational reference for setting up, seeding, running, testing, linting, and deploying the Dwip Unnayan Songstha website.

---

## 1. Local Environment Setup

### Prerequisites
- PHP 8.2+ with extensions: `pdo_mysql`, `pdo_sqlite`, `sqlite3`, `mysqli`, `gd` (with WebP support for image optimization & `/image-preview/*`), `mbstring`, `zip`, `fileinfo`, `intl`
- Composer 2.x
- Node.js 20+ (CI uses Node 22) and npm
- MySQL 8.0+ (XAMPP on Windows or local MariaDB/MySQL) — or SQLite for quick standalone runs

### First-Time Setup
```bash
cp .env.example .env
composer install --no-interaction --prefer-dist
npm install
php artisan key:generate
php artisan storage:link
```

### Important `.env` Keys
| Key | Local Default | Notes |
|-----|---------------|-------|
| `APP_URL` | `http://localhost:8000` | Also used to build `STORAGE_URL` and `GOOGLE_REDIRECT_URI` |
| `DB_CONNECTION` | `mysql` | Matches `.env.example` |
| `DB_DATABASE` | `dus_job_portal` | Create with `utf8mb4_unicode_ci` |
| `CACHE_STORE` | `database` | Default Laravel cache; public CMS uses dedicated `frontend` file store |
| `SESSION_DRIVER` | `database` | Requires `sessions` table from migrations |
| `QUEUE_CONNECTION` | `database` | Requires `jobs` table from migrations |
| `MAIL_MAILER` | `log` (recommended local) | `.env.example` ships `smtp`; use `log` locally to avoid SMTP failures |
| `VITE_DEV_CSP_SOURCES` | commented out | Uncomment if Vite dev server runs on another port than `5173` |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | placeholder | Optional for local dev unless testing OAuth |

---

## 2. Database & Seeding

### Create MySQL Database
```sql
CREATE DATABASE IF NOT EXISTS dus_job_portal
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### Migrate & Seed
```bash
# Run migrations
php artisan migrate

# Recommended safe interactive seeder (warns before truncating demo tables)
php artisan app:seed --with-cms

# Non-interactive / CI fresh seed including demo CMS pages & sections
php artisan app:seed --with-cms --force
```

### Seeding Semantics (Critical)
- `php artisan db:seed` runs `DatabaseSeeder`, which **truncates demo/app tables** but **preserves `DatabaseSeeder::CONTENT_TABLES`** (`pages`, `blogs`, `programs`, `publications`, `about_content`, `custom_section_data`, `shared_data`, `section_configs`, `newsletter_subscriptions`, `newsletter_campaigns`, `newsletter_campaign_recipients`).
- To seed CMS demo content without wiping app data:
  ```bash
  php artisan db:seed --class="Database\Seeders\pages\CmsSeeder"
  ```
- To wipe everything (except `migrations`, `sessions`, `failed_jobs`, `password_reset_tokens`, `personal_access_tokens`) and re-seed:
  ```bash
  php artisan db:seed --class="Database\Seeders\ResetAndSeedAll"
  ```
- **Never run `app:seed` or `DatabaseSeeder` against a production database.**

### Default Seeded Dev Accounts
All seeded accounts use password: `password`

| Role | Email |
|------|-------|
| Super Admin | `superadmin@jobportal.com` |
| Admin | `admin@jobportal.com` |
| Employer / HR Manager | `hrmanager@company.com` |
| Job Seeker | `jobseeker@gmail.com` |
| Test User (created by `DatabaseSeeder`) | `test@example.com` |

---

## 3. Running the Application

### Option A: Single Command (recommended)
```bash
composer run dev
```
Runs `php artisan serve`, `php artisan queue:listen --tries=1`, and `npm run dev` together via `concurrently`.

### Option B: Separate Terminals
```bash
php artisan serve --host=127.0.0.1 --port=8000
npm run dev
php artisan queue:listen --tries=1
```

### Windows / XAMPP Notes
- PowerShell 5.1 does not support `&&` / `||`; chain commands with `;`.
- If running inside a sandboxed shell, TCP connections to `127.0.0.1:3306` (MySQL) and starting long-running servers for browser access require leaving the sandbox.
- Vite is pinned to `127.0.0.1:5173` in `vite.config.js` so CSP accepts the IPv4 dev URL (IPv6 `[::1]` is rejected by browser CSP host-source parsing).

### Key URLs
- Public site: `http://127.0.0.1:8000/`
- Health check: `http://127.0.0.1:8000/up`
- Staff / Admin login: `http://127.0.0.1:8000/login/staff`
- Job seeker login: `http://127.0.0.1:8000/login/seeker`
- Sitemap: `http://127.0.0.1:8000/sitemap`

---

## 4. Building Assets

```bash
npm run build       # Client bundle -> public/build/ (+ manifest.json)
npm run build:ssr   # Client + SSR bundle (resources/js/ssr.jsx)
```

Note: `public/build/` is gitignored and built at deploy time.

---

## 5. Testing & Quality Checks

### Pest (PHP)
`phpunit.xml` configures SQLite `:memory:`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `BCRYPT_ROUNDS=4`, and `memory_limit=1G` (required because seeder tests repeatedly build full datasets).

```bash
php artisan test                           # Full suite
./vendor/bin/pest                          # Same via Pest binary
php artisan test --testsuite=Unit
php artisan test --testsuite=Feature
php artisan test tests/Feature/Cache/ContentServiceCacheTest.php
```

### JavaScript Unit Suite
```bash
npm run test:js
```
Runs `tests/js/run-all.mjs`, executing:
- `verify-pro-mode.mjs` (CMS Pro Mode defaults & unconfigured state)
- `verify-scope-css.mjs` (CSS scoping & XSS sanitization)
- `verify-utils.mjs` (`resolveImageUrl`, `sectionHelpers`, `DATA_TABLES`)
- `verify-section-registry.mjs` (`SECTION_COMPONENTS` / `SECTION_CONFIGS` parity & file resolution)

Uses `tests/js/esm-extensionless-resolve.mjs` / `esm-extensionless-hook.mjs` to import frontend ESM modules without a bundler.

### Lint, Format & Validation
```bash
npx tsc --noEmit                   # TypeScript type check
./vendor/bin/pint                  # Fix PHP style (PSR-12)
./vendor/bin/pint --test           # Check PHP style without modifying files
npm run lint:check                 # ESLint check without modifying files
npm run lint                       # ESLint --fix
npm run format:check               # Prettier check on resources/
npm run format                     # Prettier write on resources/
composer validate --no-check-publish
composer audit --no-interaction
npm audit
php artisan route:list
```

---

## 6. CI Workflows

- `.github/workflows/tests.yml` — Runs on `master`/`main`/`develop` (and `workflow_dispatch`): PHP 8.4 (`gd`, `pdo_sqlite`, `zip`, `mbstring`, `fileinfo`), Node 22, `composer validate`, `composer install`, `npm ci`, `npm run test:js`, `npx tsc --noEmit`, `npm run build` (`GOMAXPROCS=1`, `RAYON_NUM_THREADS=1`), route check, `./vendor/bin/pest`, plus a `security` job running `composer audit` and `npm audit --audit-level=high`.
- `.github/workflows/lint.yml` — Runs on `master`/`main`/`develop` (and `workflow_dispatch`): non-mutating style checks (`./vendor/bin/pint --test`, `npm run format:check`, `npm run lint:check`) marked `continue-on-error: true` until pre-existing legacy style issues are cleaned up.

---

## 7. Production Deployment (`deploy.sh`)

`deploy.sh` targets shared hosting:
1. `php artisan down` (with `ERR` trap running `php artisan up`).
2. `git pull`.
3. Ensures Node 22 is on `PATH` (fallback `/opt/alt/alt-nodejs22/root/usr/bin`).
4. Sets `GOMAXPROCS=1` and `RAYON_NUM_THREADS=1` to avoid thread-creation failures on shared hosting.
5. `npm install --no-audit --no-fund`, fixes `node_modules` permissions, runs `npm run build`.
6. `php artisan optimize:clear` and `php artisan frontend:clear-cache --all`.
7. `php artisan config:cache`, ensures `public/storage` symlink exists, `php artisan route:cache`.
8. `php artisan up`.

Keep `GOMAXPROCS=1` and `RAYON_NUM_THREADS=1` when editing `deploy.sh`.
