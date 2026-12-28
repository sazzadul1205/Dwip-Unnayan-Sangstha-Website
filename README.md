# Dwip Unnayan Songstha (DUS) — Job Portal, ATS & CMS Website

> **A full-stack Laravel 12 + Inertia.js 2 + React 19 + Tailwind CSS 4 platform for job listings, applicant tracking, and dynamic content management.**

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/)
[![React](https://img.shields.io/badge/React-19.x-61DAFB?logo=react&logoColor=black)](https://react.dev/)
[![Inertia.js](https://img.shields.io/badge/Inertia.js-2.x-9553E9?logo=inertia&logoColor=white)](https://inertiajs.com/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind-4.x-06B6D4?logo=tailwindcss&logoColor=white)](https://tailwindcss.com/)
[![Vite](https://img.shields.io/badge/Vite-6.x-646CFF?logo=vite&logoColor=white)](https://vite.dev/)
[![License](https://img.shields.io/badge/License-MIT-22C55E.svg)](LICENSE)

### Quick Navigation

| Link | URL |
|------|-----|
| Public Website | `https://dus.sixonicit.com/` |
| Admin / Staff Login | `https://dus.sixonicit.com/login/staff` |
| Job Seeker Login | `https://dus.sixonicit.com/login/seeker` |
| Health Check | `https://dus.sixonicit.com/up` |
| License | MIT |

---

## Table of Contents

- [Overview](#-overview)
- [Features](#-features)
- [Tech Stack](#-tech-stack)
- [Architecture](#-architecture)
- [Installation](#-installation)
- [Environment Setup](#-environment-setup)
- [Database Setup & Seeding](#-database-setup--seeding)
- [Running the Application](#-running-the-application)
- [Project Structure](#-project-structure)
- [API Endpoints](#-api-endpoints)
- [Caching & Image Optimization](#-caching--image-optimization)
- [Security](#-security)
- [Testing & Code Quality](#-testing--code-quality)
- [Deployment](#-deployment)
- [Documentation](#-documentation)
- [Contributing](#-contributing)
- [License](#-license)

---

## Overview

**Dwip Unnayan Songstha (DUS)** combines:

- **Job Portal** — Public job listings, filters, trending/popular feeds, and employer job management
- **Applicant Tracking System (ATS)** — Pure-PHP PDF resume parsing & keyword scoring, CV management, bulk status updates, and exports
- **Content Management System (CMS)** — Database-driven dynamic pages, lazy-loaded section components, Pro Mode HTML/CSS editor, blogs, programs, publications, about content, and shared site elements
- **Role-Based Access Control (RBAC)** — Hierarchical roles with ~350 granular permissions and module-level access
- **Newsletter & Email Templates** — Subscriber management, campaign builder, queued bulk sending, and editable email templates
- **Asset, Audit, Log & Backup Management** — Media library, mutation audit trail, file-based system logs, performance monitoring, and hardened backups

---

## Features

### Job Portal
- Public job browsing with search, category, location, and job-type filtering
- Infinite scroll feeds (`/api/jobs`, `/api/jobs/popular`, `/api/jobs/trending`)
- Job details with related jobs and view tracking
- Dedicated employer job creation wizard and management

### Applicant Tracking System (ATS)
- Resume text extraction via pure-PHP `smalot/pdfparser` (no `shell_exec`)
- Keyword matching and ATS score calculation with retry/recalculation
- Multiple CV uploads per applicant profile with primary CV selection
- Status workflow (`pending` → `shortlisted` → `rejected` → `hired`), bulk operations, email notifications, and CSV/Excel exports

### Content Management System (CMS)
- Dynamic pages & ordered section configurations (`SectionConfig`, `CustomSectionData`)
- 24+ lazy-loaded React section components with dedicated admin editors
- **Pro Mode** HTML/CSS code pane with scoping (`scopeCss.js`) and Tailwind CSS 4 `@source inline` safelist
- Dedicated Create/Edit admin pages for Blogs, Programs, Publications, and About Content
- Centralized `SharedData` for topbar, navbar, footer, FAQ, stories, and upcoming events
- Server-side image optimization via `intervention/image` (`^3.11`, GD required) and progressive 96px WebP previews via `/image-preview/{path}`

### RBAC & Authentication
- Separate Staff/Admin (`/login/staff`) and Job Seeker (`/login/seeker`) login flows
- Google OAuth via Laravel Socialite
- Required email verification and password reset flows with throttling
- Hierarchical roles (`super-admin`, `admin`, `employer`, `job-seeker`) and controller-level permission enforcement via `HasRoles`
- Permission-gated admin dashboard and sidebar

### Operations
- **Newsletter & Campaigns** — Token-based subscribe/unsubscribe, campaign editor, queued delivery (`SendNewsletterBulkEmail`), recipient tracking, and exports
- **Email Templates** — Admin template editor with live preview (`EmailTemplateController`, `EmailTemplateRepository`)
- **Audit Trail & System Logs** — Global `AuditMutations` middleware, `SimpleLogger`, `PerformanceMonitor`, and scheduled pruning commands
- **Backups** — Database and file backup management with hardened storage and path-traversal protection

---

## Tech Stack

### Backend

| Technology | Version | Purpose |
|------------|---------|---------|
| **PHP** | 8.2+ (CI: 8.4; works on 8.5) | Core language (GD extension required for image optimization) |
| **Laravel** | 12.x | Web framework |
| **Inertia Laravel** | 2.x | Server-side SPA bridge |
| **Laravel Sanctum** | 4.x | API authentication |
| **Laravel Socialite** | 5.x | Google OAuth |
| **Tightenco Ziggy** | 2.x | Named Laravel routes in JavaScript |
| **Intervention/Image** | 3.11+ | Image resizing and WebP conversion |
| **Smalot PDF Parser** | 2.x | Pure-PHP PDF text extraction for ATS |
| **FPDF / FPDI** | 1.8 / 2.6 | PDF generation/merging |
| **Pest** | 3.x | PHP testing framework |
| **Laravel Pint** | 1.x | PHP code formatting (PSR-12) |

### Frontend

| Technology | Version | Purpose |
|------------|---------|---------|
| **React** | 19.x | UI library |
| **Inertia.js React** | 2.x | Client-side SPA adapter |
| **Tailwind CSS** | 4.x (`@tailwindcss/vite`) | Utility-first styling (configured in `resources/css/app.css`) |
| **Vite** | 6.x | Build tool & HMR server |
| **TypeScript** | 5.7+ | Mixed JS/JSX/TS/TSX typing |
| **Radix UI / Headless UI** | Latest | Accessible UI primitives |
| **Chart.js / react-chartjs-2** | 4.5 / 5.3 | Dashboard analytics charts |
| **react-pdf / pdfjs-dist** | 10.x / 6.x | PDF previewing |
| **DOMPurify** | 3.x | HTML sanitization |
| **SweetAlert2** | 11.x | Confirmation & alert dialogs |
| **Axios** | 1.x | HTTP client |
| **ESLint / Prettier** | 9.x / 3.x | Linting and formatting |

### Database & Storage

| Technology | Purpose |
|------------|---------|
| **MySQL 8.0+** | Primary relational database (`dus_job_portal`) |
| **SQLite (`:memory:`)** | Automated Pest test database |
| **File cache (`frontend` store)** | Dedicated public CMS cache at `storage/framework/cache/frontend` |
| **Laravel Database Cache/Queue/Session** | Default session, queue, and general cache drivers |
| **Laravel Storage (local / S3 optional)** | Uploaded assets, CVs, previews, and backups |

---

## Architecture

```
React 19 + Inertia.js 2 (resources/js/)
  ├── PublicLayout  → GenericPage / Detail Pages → DynamicSectionRenderer (24+ lazy sections)
  ├── JobSeekerLayout → Profile Wizard, CV Management, Applications
  └── AdminLayout   → Permission-Gated Dashboard, CMS, Jobs, ATS, RBAC, Newsletter, Backups
           │  Inertia.js / JSON API
Laravel 12 Backend (bootstrap/app.php)
  ├── Web Middleware: AuditMutations, SecurityHeaders, SanitizeInput, PerformanceMonitor, HandleInertiaRequests
  ├── Controllers: Admin, Api, Auth, Backend, Backup, Cms, Frontend, JobListing, Profile
  ├── Services: ContentService, ATSService, DashboardMetrics, PageMapService, AuditLogger,
  │             SimpleLogger, AssetLibrary, EmailTemplateRepository, NewsletterContentRenderer,
  │             SectionPayloadNormalizer, CurrentDatabaseTables
  └── Data & Storage: MySQL + `frontend` file cache + queue + `storage/app/public`
```

See [AGENTS.md](AGENTS.md) and [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for full details.

---

## Installation

### Prerequisites
- PHP 8.2+ with `pdo_mysql`, `pdo_sqlite`, `gd` (WebP support), `mbstring`, `zip`, `fileinfo`, `intl`
- Composer 2.x
- Node.js 20+ (CI uses Node 22) and npm
- MySQL 8.0+ (or XAMPP on Windows)

### Setup Steps

```bash
git clone https://github.com/sazzadul1205/Dwip-Unnayan-Sangstha-Website.git
cd Dwip-Unnayan-Sangstha-Website

composer install
npm install

cp .env.example .env
php artisan key:generate
php artisan storage:link
npm run build
```

---

## Environment Setup

> **Security:** Never commit `.env`, credentials, OAuth secrets, SMTP passwords, API keys, or backup archives to Git.

Key variables in `.env`:

```env
APP_NAME="Dwip Unnayan Songstha (DUS)"
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=Asia/Dhaka
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=dus_job_portal
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database

# Use "log" locally to avoid needing live SMTP credentials
MAIL_MAILER=log

# Optional Google OAuth
GOOGLE_CLIENT_ID=your_google_client_id_here.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=your_google_client_secret_here
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"

# Optional: override CSP dev origins if Vite uses a port other than 5173
# VITE_DEV_CSP_SOURCES="http://localhost:5173 http://127.0.0.1:5173 ws://localhost:5173 ws://127.0.0.1:5173"
```

---

## Database Setup & Seeding

### 1. Create the Database
```sql
CREATE DATABASE IF NOT EXISTS dus_job_portal
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2. Migrate & Seed
```bash
php artisan migrate

# Recommended interactive seeder (includes demo CMS pages/sections)
php artisan app:seed --with-cms

# Non-interactive fresh seed (for local setup scripts / CI)
php artisan app:seed --with-cms --force
```

> **Important:** Plain `php artisan db:seed` intentionally **preserves** CMS content tables (`pages`, `blogs`, `programs`, `publications`, `about_content`, `custom_section_data`, `shared_data`, `section_configs`, and newsletter tables). To seed demo CMS content standalone, run:
> ```bash
> php artisan db:seed --class="Database\Seeders\pages\CmsSeeder"
> ```

### 3. Default Seeded Development Accounts
All seeded accounts use password: `password`

| Role | Email |
|------|-------|
| Super Admin | `superadmin@jobportal.com` |
| Admin | `admin@jobportal.com` |
| Employer / HR Manager | `hrmanager@company.com` |
| Job Seeker | `jobseeker@gmail.com` |

---

## Running the Application

### Development Mode

All-in-one (server + queue listener + Vite HMR):
```bash
composer run dev
```

Or in separate terminals:
```bash
php artisan serve --host=127.0.0.1 --port=8000
npm run dev
php artisan queue:listen --tries=1
```

> **Note:** Vite is pinned to `127.0.0.1:5173` in `vite.config.js` so browsers accept it under the development CSP header.

**Local URLs:**
- Public Website: `http://127.0.0.1:8000`
- Staff / Admin Login: `http://127.0.0.1:8000/login/staff`
- Job Seeker Login: `http://127.0.0.1:8000/login/seeker`
- Health Check: `http://127.0.0.1:8000/up`

### Production Build & Optimize
```bash
npm run build
php artisan optimize
php artisan frontend:clear-cache --all
```

### Scheduled Tasks (Cron)
```bash
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```
Scheduled jobs defined in `bootstrap/app.php`:
- `jobs:update-status` — Hourly
- `audit:prune` — Daily at `03:30`
- `logs:prune` — Daily at `04:00`

---

## Project Structure

```
Dwip-Unnayan-Sangstha-Website/
├── app/
│   ├── Console/Commands/       # CachePipelineBenchmark, ClearFrontendCache, PruneAuditLogs, PruneSystemLogs, SeedApplication, UpdateJobStatuses
│   ├── Enums/                  # SectionDataTable
│   ├── Http/
│   │   ├── Controllers/        # Admin/, Api/, Auth/, Backend/, Backup/, Cms/, Frontend/, JobListing/, Profile/, NewsletterController
│   │   ├── Middleware/         # AuditMutations, EnsureApplicantProfileComplete, HandleInertiaRequests, PerformanceMonitor, SanitizeInput, SecurityHeaders, StaticAssetCache
│   │   └── Requests/Auth/      # LoginRequest
│   ├── Jobs/                   # SendNewsletterBulkEmail
│   ├── Mail/                   # ApplicationEmail, EmailTemplatePreview, NewsletterBulkEmail, NewsletterTestEmail, NewsletterWelcomeEmail
│   ├── Models/                 # Core models + pages/ (AboutContent, Blog, CustomSectionData, Page, Program, Publication, SectionConfig, SharedData)
│   ├── Notifications/          # ApplicationStatusUpdated, CustomResetPasswordNotification, CustomVerifyEmailNotification
│   ├── Providers/              # AppServiceProvider, RateLimiterServiceProvider
│   ├── Services/               # ATSService, AssetLibrary, AuditLogger, ContentService, CurrentDatabaseTables, DashboardMetrics, EmailTemplateRepository, NewsletterContentRenderer, PageMapService, SectionPayloadNormalizer, SimpleLogger
│   └── Traits/                 # HasRoles
├── bootstrap/                  # app.php (middleware, commands, schedule, exceptions), providers.php
├── config/                     # app, asset-library, audit, auth, cache, cors, database, filesystems, logging, mail, queue, rate-limiter, sanctum, services, session, system-logs
├── database/
│   ├── factories/              # Model factories + pages/
│   ├── migrations/
│   └── seeders/                # DatabaseSeeder, RBAC/, pages/, ResetAndSeedAll, wrapper seeders
├── docs/
│   ├── agent/                  # DEVELOPMENT_WORKFLOW.md, CMS_AND_SECTIONS.md, CONVENTIONS_AND_PITFALLS.md
│   ├── ARCHITECTURE.md
│   ├── RBAC.md
│   ├── VISUAL_TESTING.md
│   └── routes.md
├── public/                     # Entry point, static assets, manifest.json, robots.txt
├── resources/
│   ├── css/app.css             # Tailwind CSS 4 + CMS @source inline safelist
│   ├── js/
│   │   ├── Sections/           # 24+ CMS section components/editors + _runtime/
│   │   ├── Shared/             # Layout chrome, SectionEditor/, progressive loaders, skeletons
│   │   ├── components/         # Auth/, JobListingSteps/, editor/, EmailModal
│   │   ├── hooks/              # use-appearance, useAuth, useEmailModal, useImagePreloader
│   │   ├── layouts/            # AdminLayout, AuthenticatedLayout, JobSeekerLayout, PublicLayout
│   │   ├── pages/              # Backend/, Frontend/, auth/, dashboard, UnauthorizedAccess (lowercase!)
│   │   ├── types/
│   │   ├── utils/              # createContactImage, resolveImageUrl, scopeCss, sectionHelpers
│   │   ├── app.tsx
│   │   ├── inertia-resolver.ts
│   │   └── ssr.jsx
│   └── views/                  # app.blade.php, emails/, errors/maintenance.blade.php, partials/
├── routes/
│   ├── web.php                 # Master route loader
│   ├── api.php, auth.php, newsletter.php, public.php, fallback.php, job-seeker.php
│   ├── applicant-profiles.php, apply.php, categories.php, locations.php, notifications.php, console.php
│   └── admin/                  # applicant, applications, assets, audit-logs, backup, cms, dashboard, email-templates, job-listings, logs, page-map, roles, settings, users
├── storage/
├── tests/                      # Pest Feature/ + Unit/, Support/, js/verify-pro-mode.mjs
├── AGENTS.md                   # AI agent onboarding & invariants
├── deploy.sh                   # Shared-hosting deployment script
├── phpunit.xml
└── vite.config.js
```

---

## API Endpoints

See [docs/routes.md](docs/routes.md) for the complete route reference.

- **Content JSON (`/data/*`):** `pages.json`, `blogs.json`, `programs.json`, `jobs.json`, `shared_data.json`, `about_content.json`, `section_configs.json`, `custom_section_data.json`, `navigation.json`
- **Jobs API (`/api/jobs*`):** `/api/jobs`, `/api/jobs/filter-options`, `/api/jobs/popular`, `/api/jobs/trending`, `/api/jobs/{identifier}`, `/api/jobs/{slug}/related`
- **Auth:** `POST /login/staff`, `POST /login/seeker`, `POST /register`, `GET /auth/google/redirect`, `GET /auth/google/callback`, `POST /logout`, `POST /forgot-password`, `POST /reset-password`
- **Newsletter:** `POST /newsletter/subscribe`, `GET /newsletter/unsubscribe/{token}`, `GET /newsletter/resubscribe/{token}`, `POST /newsletter/status`, `POST /newsletter/unsubscribe-email`

---

## Caching & Image Optimization

### Dedicated `frontend` Cache Store
Public CMS content, page/section records, and public content APIs use the `frontend` file cache store (`storage/framework/cache/frontend`, configured in `config/cache.php`) so cache hits never query MySQL even when `CACHE_STORE=database`.

| Data | TTL |
|------|-----|
| Public CMS content & page/section config | 5 min (300s) |
| Public content API responses | 5 min (300s) |
| Public job listings & filter options | 30–60 sec |
| Sitemap URLs | 60 min (3600s) |
| Hashed Vite assets | 1 year (`immutable`) |

Clear the frontend cache manually:
```bash
php artisan frontend:clear-cache --all
```

### Image Optimization
Uploaded images are processed via `intervention/image` (`^3.11`, requires PHP **GD**):
- Auto-resizes images wider than 1920px
- Converts JPEG/PNG to WebP (85% quality), preserving PNG transparency
- Serves cached 96px-wide progressive WebP previews via `/image-preview/{path}`

---

## Security

- **Authentication & RBAC:** Multi-role login, Google OAuth, required email verification, and controller-level checks across ~350 permissions (`HasRoles`)
- **HTTP Security Headers:** Environment-aware CSP (`SecurityHeaders` middleware — strict in production, HMR allowed in dev)
- **Input Sanitization:** `SanitizeInput` middleware blocks suspicious SQLi/XSS patterns with HTTP 400
- **Rate Limiting:** `throttle:api` (60/min), login throttling (`LoginRequest`), and `throttle:3,1` on registration and password reset
- **Safe File Handling:** Pure-PHP PDF parsing in `ATSService` (no `shell_exec`), upload MIME/size validation, path-traversal guards on backups, `.htaccess` / `web.config` denying direct web access to `storage/app/backups`, and no automatic `.env` overwrite during backup restore
- **Audit Trail:** Global `AuditMutations` middleware logging state-changing requests

---

## Testing & Code Quality

```bash
# Full Pest test suite (SQLite :memory:, 1G memory limit)
php artisan test

# Individual suites
php artisan test --testsuite=Unit
php artisan test --testsuite=Feature

# JavaScript Pro Mode verification
node --import ./tests/js/esm-extensionless-resolve.mjs tests/js/verify-pro-mode.mjs

# Formatting & linting
./vendor/bin/pint --test
npm run lint
npm run format:check
```

---

## Deployment

Use [deploy.sh](deploy.sh) for shared-hosting deployments. It enables maintenance mode with an `ERR` rollback trap, pulls updates, builds assets with `GOMAXPROCS=1` and `RAYON_NUM_THREADS=1`, clears Laravel and `frontend` caches, caches config and routes, ensures the `public/storage` symlink exists, and brings the application back online.

---

## Documentation

- [AGENTS.md](AGENTS.md) — Concise AI agent onboarding and invariants
- [docs/agent/DEVELOPMENT_WORKFLOW.md](docs/agent/DEVELOPMENT_WORKFLOW.md) — Local setup, seeding, dev servers, tests, CI, deploy
- [docs/agent/CMS_AND_SECTIONS.md](docs/agent/CMS_AND_SECTIONS.md) — CMS pipeline, sections, Pro Mode, caching & images
- [docs/agent/CONVENTIONS_AND_PITFALLS.md](docs/agent/CONVENTIONS_AND_PITFALLS.md) — Routing, RBAC, middleware, pitfalls, checklist
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — Modules, services, and processes
- [docs/RBAC.md](docs/RBAC.md) — Role-Based Access Control schema and usage
- [docs/routes.md](docs/routes.md) — Complete route reference
- [docs/VISUAL_TESTING.md](docs/VISUAL_TESTING.md) — Manual UI/UX visual testing guide

---

## Contributing

1. Create a feature branch (`git checkout -b feature/your-feature-name`)
2. Follow PSR-12 (`./vendor/bin/pint`) and ESLint/Prettier rules (`npm run lint`, `npm run format:check`)
3. Add or update Pest tests for your changes
4. Verify builds (`npm run build`) and tests (`php artisan test`) pass before opening a PR

---

## License

This project is licensed under the MIT License — see [LICENSE](LICENSE).

---

## Support & Issues

- Repository: https://github.com/sazzadul1205/Dwip-Unnayan-Sangstha-Website
- Issues: https://github.com/sazzadul1205/Dwip-Unnayan-Sangstha-Website/issues

<div align="center">
  <p><sub>© 2026 Dwip Unnayan Songstha. All rights reserved.</sub></p>
</div>
