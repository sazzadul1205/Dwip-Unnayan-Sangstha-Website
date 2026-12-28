# CMS & Dynamic Sections Architecture (Agent Guide)

How public pages are configured in the database, cached, normalized, and rendered in React — plus how to safely add or modify section components and editors.

---

## 1. End-to-End Rendering Pipeline

```
GET /{pageSlug}/{detailSlug?}
  → routes/public.php (catch-all excluding backend/admin/login/register/dashboard/api/storage/...)
  → App\Http\Controllers\Frontend\PageController::show()
      1. Resolves Page via ContentService::getPage($slug) ('blogs' normalizes to 'blog')
      2. Resolves config slug: $detailSlug ? "{$normalized}-details" : $normalized
      3. Loads SectionConfig records via frontend cache ("page_sections_{$configSlug}", 300s)
      4. Determines data needs from section `data_table` & `data_key`
      5. Fetches data (SharedData, Blogs, Programs, Publications, AboutContent, Jobs, CustomSectionData, Pages)
      6. Normalizes payloads via App\Services\SectionPayloadNormalizer
      7. Merges shared data (topbar, navbar, footer, etc.) from SharedDataTrait
      8. Renders Inertia component:
         - Listing / normal pages -> resources/js/pages/Frontend/GenericPage.jsx
         - Detail pages -> AboutDetails, BlogDetails, ProjectsAndProgramsDetails,
                           PublicationDetails, or JobsDetails (falls back to GenericPage)
         - Missing pages -> Frontend/NotFound.jsx (note: currently returns HTTP 200 with notFound=true)
  → resources/js/Sections/_runtime/DynamicSectionRenderer.jsx
      → Looks up component in resources/js/Sections/_runtime/sectionRegistry.js
      → Lazy-loads section component with SectionLoader / skeleton fallback
```

---

## 2. Database Models & `SectionDataTable`

CMS models live under `app/Models/pages/`:
- `Page` — slug, name, title, description, `is_active`, soft deletes
- `SectionConfig` — `page_slug`, `section_key`, `component`, `data_table`, `data_key`, `prop_name`, `display_order`, `is_enabled`, `is_fixed_section`, `is_special_component`, `custom_props`
- `CustomSectionData` — JSON payload per `(page_slug, section_key)`
- `SharedData` — global payloads (`topbar`, `navbar`, `footer`, `banner`, `faq`, `stories`, `upcoming-events`, `publications`)
- `Blog`, `Program`, `Publication`, `AboutContent`

Allowed `data_table` values are defined in `app/Enums/SectionDataTable.php`. Keep backend enum, `PageController::DATA_TABLE_MAP`, `ContentService::getSectionData()`, and frontend helpers (`resources/js/pages/Backend/CMS/Sections/utils/sectionHelpers.js` & `resources/js/utils/sectionHelpers.js`) in sync when adding a new data source.

---

## 3. Section Registry (`resources/js/Sections/_runtime/sectionRegistry.js`)

All 24 registered section components are lazy-loaded with `React.lazy()`:
- **Banners:** `HomeBanner`, `PageBannerSection`, `PageTagBannerSection`
- **Content:** `AboutUsSection`, `TextContentSection`, `HtmlCssSection`, `LegalSection`, `FAQSection`, `CardsSection`
- **Listings & Dynamic Data:** `BlogSection`, `JobsSection`, `OurProgramsSection`, `ProgramImpactSection`, `PublicationsSection`, `StoriesSection`, `UpcomingEventsSection`
- **Contact / Location / Impact:** `AddressSection`, `ContactOfficeSection`, `ContactReachSection`, `FollowUSSection`, `HeroFigureSection`, `OurActionSection`, `WhereWeWorkSection`
- **Galleries:** `ImageGallerySection`, `VideoGallerySection`

Every entry in `SECTION_CONFIGS` passes `{ propName: 'data', isMultiProp: false }`.

---

## 4. Adding a New CMS Section (Checklist)

1. **Create the frontend section component:**
   `resources/js/Sections/MyNewSection/MyNewSection.jsx` (accepts `{ data }`).
2. **Create the admin editor component:**
   `resources/js/Sections/MyNewSection/MyNewEditor.jsx` reusing shared primitives from `resources/js/Shared/SectionEditor/` (`Fields`, `ArrayManager`, `ImageUpload`, `CodePane`, `useSectionEditor`, `useImageUpload`).
3. **Register the section:**
   - Add lazy import + `SECTION_CONFIGS` entry in `resources/js/Sections/_runtime/sectionRegistry.js`.
   - Wire the editor & metadata into `resources/js/pages/Backend/CMS/Sections/utils/SectionConfigData.js` and `components/SectionEditModal.jsx`.
4. **Update backend if it uses a new data table or payload shape:**
   - `app/Enums/SectionDataTable.php`
   - `app/Services/ContentService.php`
   - `app/Http/Controllers/Frontend/PageController.php`
   - `app/Services/SectionPayloadNormalizer.php`
5. **Seed/config:** Add `SectionConfig` (and `CustomSectionData` if applicable) in `database/seeders/pages/`.
6. **Cache & tests:** Ensure CMS mutations invalidate the `frontend` cache store, run `npm run build`, and add/update Feature tests under `tests/Feature/Backend/Cms/` and `tests/Feature/Cache/`.

---

## 5. Pro Mode (HTML/CSS Code Editing)

- Admin section editors support a **Pro Mode** code pane (`resources/js/Shared/SectionEditor/CodePane.jsx`, `formatCode.js`, `codeHighlight.js`).
- Pure helper logic lives in `resources/js/pages/Backend/CMS/Sections/utils/proMode.js`.
- Custom CSS is scoped with `resources/js/utils/scopeCss.js` so section styles do not leak globally.
- Verify Pro Mode changes with:
  ```bash
  node --import ./tests/js/esm-extensionless-resolve.mjs tests/js/verify-pro-mode.mjs
  ```

---

## 6. Tailwind CSS 4 Safelist for CMS HTML

`resources/css/app.css` uses `@source inline(...)` to pre-emit common Tailwind utility classes (colors, spacing, flex/grid, typography, borders, responsive prefixes). Because admins type Tailwind classes directly into database-backed CMS HTML/CSS sections, Tailwind's static file scanner cannot see them.

- Do **not** remove `@source inline(...)` directives.
- When expanding CMS styling capabilities, prefer broad families rather than one-off classes to keep CSS bundle size reasonable.

---

## 7. Dedicated `frontend` Cache Store

Defined in `config/cache.php`:
```php
'frontend' => [
    'driver' => 'file',
    'path' => storage_path('framework/cache/frontend'),
    'lock_path' => storage_path('framework/cache/frontend'),
],
```
Why a separate file store? Even when `CACHE_STORE=database`, public page reads avoid hitting MySQL just to check cache entries.

- `ContentService` caches `page.{slug}`, `sections.{pageSlug}`, `section_data.{pageSlug}.{sectionKey}`, `shared.{type}`, etc. for **300 seconds (5 minutes)**.
- `Frontend\PageController` caches `page_sections_{configSlug}` (300s) and `sitemap_urls` (3600s).
- `ContentApiController` caches `/data/*.json` and `/api/*` public feeds for 300s; job feeds use shorter 30–60s TTLs.
- Manual clear:
  ```bash
  php artisan frontend:clear-cache --all
  ```
  or `POST /backend/cache/clear` (admin).

---

## 8. Image Optimization & Progressive Previews

- **Uploads:** `App\Services\CmsImageService` centralizes base64 validation (`finfo` binary MIME inspection, strict raster allowlist — SVG rejected), resizing >1920px, and WebP conversion via `intervention/image` (`^3.11`, **GD** required) with matching file extensions. Used by `EditorImageUploadController`, `SectionController`, and `SharedDataController`.
- **Site branding icons:** `App\Services\SiteIconResolver` caches `public/images/*` branding icon lookups in the `frontend` cache store (`site_icons`, 3600s) instead of statting disk inside `app.blade.php` on every request.
- **Previews:** `GET /image-preview/{path}` in `routes/public.php` generates and caches 96px-wide WebP placeholders under `storage/app/public/image-previews/` with `Cache-Control: public, max-age=31536000, immutable`.
- **Frontend resilience & speed:**
  - `DynamicSectionRenderer.jsx` wraps each section in a `SectionErrorBoundary` and always supplies `data` alongside custom camelCase `prop_name`.
  - `ContentService::getCustomSectionDataBatch()` batches uncached `custom_section_data` reads into a single `WHERE IN` query.
  - `ImagePreloader.jsx` and `ProgressiveHtmlContent.jsx` load full images in parallel (no sequential waterfall), and `priority` banners skip preview placeholders for faster LCP.
  - `SecurityHeaders` issues a per-request CSP nonce via `Vite::useCspNonce()` used by `@routes`, inline theme init, and preloader tags.
