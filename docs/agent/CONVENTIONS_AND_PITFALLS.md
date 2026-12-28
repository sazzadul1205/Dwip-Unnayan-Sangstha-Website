# Conventions & Pitfalls (Agent Guide)

Practical rules, codebase conventions, known sharp edges, and the pre-PR checklist.

---

## 1. Route Ordering & Organization

- `routes/web.php` is the single entry point (note: `api:` is intentionally commented out in `bootstrap/app.php` because `routes/web.php` requires `routes/api.php` directly).
- Required load order in `routes/web.php`:
  1. `api.php` (`/data/*`, `/api/*`)
  2. `newsletter.php` (`/newsletter/*`, `/backend/newsletter/*`)
  3. `auth.php` (`/login/*`, `/register`, `/auth/*`, `/forgot-password`, `/reset-password`)
  4. `job-seeker.php` (`/complete-profile`, `/profile/*`, `/backend/seeker/*`)
  5. `admin/dashboard.php` (`/dashboard`, `/backend/*` — requires `auth`, `verified`, `profile.complete` and includes CMS, jobs, applications, users, roles, settings, backup, locations, categories, notifications, logs, applicant-profiles, applicant, apply, cache)
  6. `admin/email-templates.php`, `admin/audit-logs.php`, `admin/assets.php`, `admin/page-map.php`
  7. `public.php` (`/` home, `/sitemap`, `/image-preview/{path}`, `/unauthorized`, dynamic `/{pageSlug}/{detailSlug}` and `/{pageSlug}` catch-all)
  8. `fallback.php` (must always be last)
- When adding a new static top-level prefix (e.g., `/health-report`), add it to `$excludedPaths` in `routes/public.php` so the dynamic page catch-all does not swallow it.

---

## 2. RBAC Patterns (Backend & Frontend)

- **No `permission:` route middleware alias.** Do not write `->middleware('permission:...')` on routes; it is not registered in `bootstrap/app.php`.
- **Backend checks:** Always authorize inside controller actions using `HasRoles` methods on the authenticated user:
  ```php
  if (!$user->hasPermission('blogs.update')) {
      return redirect()->route('unauthorized.access')
          ->with('error', 'You do not have permission to update blogs.');
  }
  ```
- **Caching:** `$user->permissions` is cached for 300s under `user_permissions_{id}`. After mutating roles/permissions in tests or code, clear the cache via the model helpers (or flush cache in tests).
- **Frontend checks:** Use `useAuth()` (`resources/js/hooks/useAuth.js`) or declarative wrappers in `resources/js/components/Auth/` (`Can`, `CanAny`, `CanRole`, `CanAnyRole`). Remember: frontend hiding is UX only; the backend controller is the security boundary.

---

## 3. Logging & Auditing

- **Audit trail:** `AuditMutations` middleware runs globally on the `web` group and logs POST/PUT/PATCH/DELETE mutations via `App\Services\AuditLogger`. Retention is controlled by `config/audit.php` (`audit:prune` runs daily at 03:30).
- **System / security logs:** Use `App\Services\SimpleLogger` (`SimpleLogger::security(...)`, etc.). Retention is controlled by `config/system-logs.php` (`logs:prune` runs daily at 04:00).
- **Performance:** `PerformanceMonitor` middleware measures controller wall-clock time on `web` routes and logs slow requests to the `performance` channel (threshold via `PERFORMANCE_THRESHOLD_MS`).

---

## 4. Middleware & Security Pitfalls

- **`SanitizeInput` blocks requests with HTTP 400:** Unlike older versions that only logged, `app/Http/Middleware/SanitizeInput.php` now rejects inputs matching SQLi/XSS patterns. When debugging unexpected 400 errors on rich-text or code-editor submissions, check this middleware first.
- **`SecurityHeaders` CSP:**
  - Production forbids `'unsafe-inline'` and `'unsafe-eval'`.
  - Development allows Vite HMR from `http://127.0.0.1:5173` / `ws://127.0.0.1:5173` (and `localhost:5173`). If Vite auto-increments to `5174`, set `VITE_DEV_CSP_SOURCES` in `.env`.
- **`ATSService`:** Never reintroduce `shell_exec()` or unescaped external binaries (`pdftotext`, `antiword`). PDF extraction uses pure-PHP `smalot/pdfparser`.
- **`BackupController`:** Never auto-overwrite the live `.env` file on restore (only extract `.env.example` and log a warning). Keep `storage/app/backups/.htaccess` and `web.config` in place, plus path-traversal validation on downloads.
- **Auth rate limiting:** `routes/auth.php` throttles `register`, `forgot-password`, and `reset-password` with `throttle:3,1`. `LoginRequest` also enforces login throttling.

---

## 5. Frontend Conventions & Pitfalls

- **Lowercase `pages/` directory:** `resources/js/inertia-resolver.ts` resolves `./pages/**/*.{tsx,jsx}`. Even though some older file comments say `Pages/`, the real directory on disk is lowercase `resources/js/pages/`. Always use lowercase `pages` in imports and paths.
- **Ziggy `route()` global:** Declared globally in `resources/js/app.tsx` (`const route: typeof routeFn`). Always use named routes (`route('backend.cms.pages.index')`) instead of hardcoding URLs.
- **Rich text editor:** Active CSS is `resources/js/components/editor/RichTextEditor.css` (imported by `RichTextEditor.jsx`). Always sanitize rendered HTML with `DOMPurify` where untrusted/CMS content is injected.
- **App-ready preloader:** `AppReady` in `resources/js/app.tsx` dispatches `window.dispatchEvent(new Event('app:ready'))` after two animation frames so `resources/views/partials/preloader.blade.php` dismisses cleanly. Do not break that event.
- **Static assets:** Use `resolveImageUrl()` (`resources/js/utils/resolveImageUrl.js`) to handle `/storage/...`, `asset:...`, and external URLs consistently.
- **Prettier/ESLint:** `eslint.config.js` enforces `react/jsx-no-target-blank`, `react/jsx-key`, `import/no-duplicates`, `import/no-unresolved`, `eqeqeq`, and `no-var`.

---

## 6. Known Minor Quirks in the Repo

- `Frontend\PageController::renderNotFound()` returns HTTP **200** with `notFound: true` Inertia props rather than HTTP 404. Do not change this blindly without updating tests and confirming desired SEO/UX behavior.
- `resources/js/pages/Backend/CMS/Shared/utils/contentFormUtils.js` and `useContentForm.js` are shared by Blogs/Programs/Publications/About create & edit pages.
- `tests/js/verify-pro-mode.mjs` runs directly under Node (no Jest/Vitest) with `--import ./tests/js/esm-extensionless-resolve.mjs`.
- **Shared `frontend` cache store during tests:** `phpunit.xml` sets `CACHE_STORE=array`, but the dedicated `frontend` file store (`storage/framework/cache/frontend`) is still shared with local dev. After running `php artisan test`, run `php artisan frontend:clear-cache --all` if the local site starts serving stale or test-fixture CMS data (e.g., `Frontend/NotFound` on `/`).
- **PHP 8.5 deprecation notice:** `config/database.php` still references `PDO::MYSQL_ATTR_SSL_CA` (deprecated in PHP 8.5 in favor of `Pdo\Mysql::ATTR_SSL_CA`), which flags Pest tests as deprecated without breaking them.

---

## 7. Pre-PR Verification Checklist

Before finishing a task or opening a PR, run the relevant checks:

- [ ] `php artisan test` (or targeted Pest test files + affected suites)
- [ ] `node --import ./tests/js/esm-extensionless-resolve.mjs tests/js/verify-pro-mode.mjs` (if touching CMS section editors or Pro Mode)
- [ ] `npm run build` (if touching any frontend JS/TS/CSS/Blade assets)
- [ ] `php artisan route:list` (if touching `routes/` or controllers)
- [ ] `./vendor/bin/pint --test` (PHP formatting)
- [ ] `npm run lint` and `npm run format:check` (JS/TS/CSS formatting)
- [ ] Confirm `frontend` cache invalidation for any CMS mutation change
- [ ] Confirm controller-level `$user->hasPermission(...)` checks for any new backend endpoint
