# AGENTS.md

Guide for AI coding agents working in the **Dwip Unnayan Songstha (DUS)** repository — a Laravel 12 + React 19 + Inertia.js 2 + Tailwind CSS 4 + Vite 6 Job Portal, ATS, and dynamic CMS platform.

---

## Tech Stack (verified)

- **Backend:** PHP 8.2+ (CI runs 8.4; works on 8.5), Laravel 12, Sanctum 4, Socialite 5 (Google OAuth), Inertia Laravel 2, Ziggy 2, Intervention/Image 3.11+ (requires GD), Smalot PDF Parser 2, FPDF/FPDI
- **Frontend:** React 19, Inertia.js 2, TypeScript 5.7 (mixed `.js`/`.jsx`/`.ts`/`.tsx`), Tailwind CSS 4 (`@tailwindcss/vite`), Vite 6, Radix UI, Headless UI, Chart.js, DOMPurify, SweetAlert2, `react-pdf` / `pdfjs-dist`
- **Database:** MySQL 8.0+ in local/prod (`dus_job_portal`); SQLite `:memory:` in Pest tests
- **Testing & Quality:** Pest 3 (PHP), Node ESM test runner (`npm run test:js` → `tests/js/run-all.mjs`), TypeScript (`npx tsc --noEmit`), Laravel Pint, ESLint 9, Prettier 3

---

## Quick Commands

```bash
# First-time setup
cp .env.example .env
composer install
npm install
php artisan key:generate
php artisan storage:link
php artisan migrate
php artisan app:seed --with-cms

# Development (all-in-one or separate terminals)
composer run dev                # artisan serve + queue:listen + vite concurrently
php artisan serve               # backend only (http://localhost:8000)
npm run dev                     # Vite HMR pinned to http://127.0.0.1:5173

# Build
npm run build                   # client bundle -> public/build/
npm run build:ssr               # client + SSR bundle

# Tests & checks
composer test                   # config:clear + full Pest suite (SQLite :memory:, 1G limit)
php artisan test                # full Pest suite
php artisan test --testsuite=Unit
php artisan test --testsuite=Feature
npm run test:js                 # all Node ESM frontend unit & registry tests
npx tsc --noEmit                # TypeScript type check
php artisan route:list
composer validate --no-check-publish

# Code style
./vendor/bin/pint               # PHP (PSR-12)
npm run lint                    # ESLint --fix
npm run format:check            # Prettier check on resources/
npm run format                  # Prettier write on resources/

# Cache & maintenance
php artisan frontend:clear-cache --all
php artisan jobs:update-status
php artisan audit:prune
php artisan logs:prune
php artisan dus:cache-benchmark
```

---

## Repository Map

| Area | Path | Notes |
|------|------|-------|
| Bootstrap | `bootstrap/app.php` | Middleware, commands, schedule, 503 handler (no `Kernel.php`) |
| Routes | `routes/web.php` | Includes API, newsletter, auth, job-seeker, admin, public, fallback |
| Admin routes | `routes/admin/*.php` | Dashboard, CMS, jobs, applications, users, roles, settings, backup, logs, assets, audit-logs, email-templates, page-map |
| Controllers | `app/Http/Controllers/` | `Admin/`, `Api/`, `Auth/`, `Backend/`, `Backup/`, `Cms/`, `Frontend/`, `JobListing/`, `Profile/` |
| Models | `app/Models/` | Core models + `app/Models/pages/` for CMS content |
| Services | `app/Services/` | `ContentService`, `ATSService`, `DashboardMetrics`, `PageMapService`, `AuditLogger`, `SimpleLogger`, `AssetLibrary`, `EmailTemplateRepository`, `NewsletterContentRenderer`, `SectionPayloadNormalizer`, `CurrentDatabaseTables` |
| Seeders | `database/seeders/` | `DatabaseSeeder`, `RBAC/`, `pages/`, `ResetAndSeedAll` |
| Frontend entry | `resources/js/app.tsx`, `resources/js/inertia-resolver.ts` | Lazy `import.meta.glob('./pages/**/*.{tsx,jsx}')` |
| CMS Sections | `resources/js/Sections/` | 24+ section components + editors, `_runtime/sectionRegistry.js`, `_runtime/DynamicSectionRenderer.jsx` |
| Styles | `resources/css/app.css` | Tailwind CSS 4 `@import 'tailwindcss'` + `@source inline(...)` |
| Blade | `resources/views/` | `app.blade.php`, `emails/`, `errors/maintenance.blade.php`, `partials/preloader*.blade.php` |
| Tests | `tests/` | Pest `Feature/` + `Unit/` (services, security, RBAC, workflows), `Support/`, `js/run-all.mjs` |
| CI & Deploy | `.github/workflows/`, `deploy.sh` | `tests.yml`, `lint.yml`, shared-hosting deploy script |

---

## Non-Negotiable Invariants & Sharp Edges

1. **Laravel 12 bootstrap only:** Register middleware, console commands, scheduled tasks, and exception handlers in `bootstrap/app.php`. Do not create `app/Console/Kernel.php` or `app/Http/Kernel.php`.
2. **Content-preserving seeding:** `php artisan db:seed` intentionally preserves `DatabaseSeeder::CONTENT_TABLES` (pages, blogs, programs, publications, about_content, custom_section_data, shared_data, section_configs, newsletter tables). To populate demo CMS pages/sections, explicitly run `php artisan app:seed --with-cms` (or `php artisan db:seed --class="Database\Seeders\pages\CmsSeeder"`).
3. **Dedicated `frontend` cache store:** Public CMS data uses the `frontend` file cache store (`config/cache.php` → `storage/framework/cache/frontend`, 300s TTL in `ContentService`). Any CMS write/delete/reorder MUST invalidate the relevant keys or clear the `frontend` store.
4. **Case-sensitive Inertia page resolution:** `resources/js/inertia-resolver.ts` lazily globs lowercase `./pages/**/*.{tsx,jsx}`. Always place Inertia pages under `resources/js/pages/` with exact case matching the `Inertia::render(...)` string (Linux production filesystems are case-sensitive).
5. **Tailwind CSS 4 without `tailwind.config.js`:** Styling lives in `resources/css/app.css` via `@tailwindcss/vite`. Keep the `@source inline(...)` safelist intact — CMS HTML/CSS sections store utility classes in the database that Tailwind cannot discover by file scanning.
6. **Controller-level RBAC (no `permission:` route middleware alias):** Default roles in `RolesSeeder` are `super-admin` (100), `admin` (90), `employer` (50), `job-seeker` (20, `is_default: true`). Permissions (~350 granular slugs via `HasRoles`, cached 5 minutes under `user_permissions_{id}`) are checked inside controllers with `$user->hasPermission(...)`.
7. **Web middleware pipeline (`bootstrap/app.php`):** Every `web` request passes through `AuditMutations`, `SecurityHeaders`, `SanitizeInput`, and `PerformanceMonitor`.
   - `SecurityHeaders` enforces strict CSP in production (no `'unsafe-inline'`/`'unsafe-eval'`) and permits Vite HMR in dev via `VITE_DEV_CSP_SOURCES` and IPv4-pinned `127.0.0.1:5173` in `vite.config.js`.
   - `SanitizeInput` **blocks** suspicious SQLi/XSS patterns with HTTP 400 — test rich CMS/HTML form inputs against it.
8. **Security invariants — do not regress:**
   - Never reintroduce `shell_exec()` in `ATSService.php` (PDF parsing uses pure-PHP `smalot/pdfparser`).
   - Never auto-restore `.env` from backup archives in `BackupController.php`.
   - Keep `storage/app/backups/.htaccess` and `web.config` intact and preserve path-traversal checks on backup downloads.
   - Keep rate limiting on auth routes in `routes/auth.php` (`throttle:3,1` on register/forgot/reset).
9. **Route order:** `routes/web.php` must keep `routes/public.php` (dynamic `/{pageSlug}` catch-all) and `routes/fallback.php` at the very end.
10. **Shared-hosting deploy constraints:** `deploy.sh` pins `GOMAXPROCS=1` and `RAYON_NUM_THREADS=1` for Vite/Tailwind/esbuild builds — do not remove them.

---

## Deeper Documentation

- [docs/agent/DEVELOPMENT_WORKFLOW.md](docs/agent/DEVELOPMENT_WORKFLOW.md) — Environment setup, seeding, dev server, testing, CI, deploy
- [docs/agent/CMS_AND_SECTIONS.md](docs/agent/CMS_AND_SECTIONS.md) — Dynamic CMS pipeline, adding sections/editors, Pro Mode, cache & image optimization
- [docs/agent/CONVENTIONS_AND_PITFALLS.md](docs/agent/CONVENTIONS_AND_PITFALLS.md) — Routing, RBAC, logging, frontend patterns, sharp edges, pre-PR checklist
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — Domain modules, services, processes, permission overview
- [docs/RBAC.md](docs/RBAC.md) — Roles, permissions schema, `HasRoles`, seeding order
- [docs/routes.md](docs/routes.md) — Full route map
- [docs/VISUAL_TESTING.md](docs/VISUAL_TESTING.md) — Manual UI/UX visual verification guide
