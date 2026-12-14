---
description: Albarkat ERP (/baru) revamp rules, UX constraints, and documentation references
---

# Agent Instructions — Albarkat ERP (`/baru` Revamp)

Before modifying any `/baru` Filament resource, page, widget, theme CSS, database migration, policy, or domain service, **read these documents**:

1. **`docs/REVAMP_IMPLEMENTATION.md`** — Authoritative summary of everything built across `/baru`, all helper classes, UX rules, migrations, anti-fraud controls, demo accounts, and verification commands.
2. **`docs/REVAMP_PLAN.md`** — Locked product/technical decisions, client notes, and future module ideas parked out of scope.
3. **`docs/LEGACY_INVENTORY.md`** — Baseline audit of the legacy React/Inertia system and routes.

*(Note: `CLAUDE.md` holds architectural command/controller notes for both `/baru` and legacy routes.)*

---

## Non-Negotiable Technical Invariants

- **Parallel Rollout (`/baru`):** Filament v5 + Laravel 13 + Livewire v4 + Tailwind CSS v4 lives at `/baru` (`app/Providers/Filament/BaruPanelProvider.php`) sharing the same database and `users` table with the legacy Inertia/React app. Keep legacy routes working until cutover.
- **DO NOT Touch Legacy Printables:** Never alter `/sales/{id}/print`, `/gudang/surat-jalan/{id}/print`, `resources/css/print.css`, `printable-invoice.tsx`, `printable-sales.tsx`, or `printable-surat-jalan.tsx`.
- **Dual DB Compatibility (MySQL + SQLite):** Production is **MySQL** on VPS (PHP 8.5, `php: ^8.4`); local dev and Pest tests run **SQLite**. Avoid engine-specific SQL (e.g., `CAST(... AS SIGNED)`). Always use `whereDate(...)` instead of `whereBetween(...)` on `date`-cast columns.
- **File Storage:** Use Laravel's `public` disk via `app/Services/UploadService.php` (`BranchScope::attachmentUrl()` for display) while preserving readability of legacy `http(s)://` / Filebase URLs. Do not reintroduce Vercel config files.
- **No Minimum 8-Char Password Rule:** `app/Providers/AppServiceProvider.php` sets `Password::defaults(fn () => Password::min(1))`; do not add `min:8` or `minLength(6)` validation to user forms (`UserResource`, `HrController`).
- **RBAC & Anti-Fraud:** Enforce server-side authorization in `app/Policies/*` and Filament Shield (`/baru/shield/roles`, `super_admin` only). Preserve soft deletes + `deleted_by`, `invoice_items.catalog_price` snapshots, `spatie/laravel-activitylog` auditing, and Super Admin bell alerts in `app/Services/FraudNotifier.php`.

---

## Mandatory UX & Design Rules (`/baru`)

Client principles: **"Ngga mau ribet"** (for end-users), **"Enak dilihat setiap hari"**, and **senior-friendly** (older Indonesian users).

- **Strictly Light Velvet Emerald & Brushed Gold Theme:**
  - Keep `->darkMode(false)` and the pre-paint `document.documentElement.classList.remove("dark")` script in `BaruPanelProvider.php`.
  - Styles live in `resources/css/filament/baru/theme.css`. Never place unlayered `color:` rules on shared typography classes (Tailwind v4 `@layer utilities` will be overridden), and keep `.fi-section.fi-section-not-contained` transparent so dashboard summary cards sit directly on the emerald-mist canvas.
- **Zero Horizontal Scrolling Everywhere:**
  - **All Create, Edit & View Schemas Must Be Vertical Full-Width:** Always set `$schema->columns(1)` and `->columnSpanFull()->columns(1)` on every `Section` and `Repeater` (never `columns(2)`, `columns(3)`, `columns(12)`, or partial `columnSpan(...)`).
  - **Compact Tables & Row Click:** Keep tables concise enough to fit without horizontal scroll (like the 4-column `InvoiceResource::table()`), use clickable rows (`->recordUrl(...)`) to open Detail/Edit pages, and avoid horizontal row-action button columns.
  - **Vertical Modals:** Keep multi-branch/detail modals (such as `Cek Ketersediaan Cabang` in `resources/views/filament/products/view-product.blade.php`) stacked vertically.
- **Clickable Statistics With Drill-Down Detail:**
  - All KPI cards, chart bars, and summary breakdowns (`StatistikPenjualan`, `DailyOverviewStatsWidget`, `UangMasukStatsWidget`, `PiutangPage`, `LaporanKasBulanan`) must open inline detail lists/panels when clicked.
- **Heroicons + Clear Indonesian Copy + Dot Rupiah:**
  - Pair every navigation item, section, button, badge, and input with descriptive Heroicons and plain Indonesian labels. Format all Rupiah inputs/displays with dots (`1.000.000` / `Rp 1.000.000`) using `app/Filament/Support/RupiahInput.php`.
- **Branded Excel Exports:**
  - Use `app/Filament/Support/ExcelReportBuilder.php` for `.xlsx` exports; keep `ListProducts` Excel import scanning the first 10 rows for `merk` & `varian` so styled exports round-trip cleanly.
- **Preserved Login & Direct Sidebar Logout:**
  - Preserve the split `/baru/login` view (`resources/views/filament/pages/auth/login.blade.php`) with `/images/bg-login.png` and `/images/logo.PNG`.
  - Preserve the direct bottom-left `"Keluar"` logout button rendered via `PanelsRenderHook::SIDEBAR_FOOTER` (`resources/views/filament/sidebar-logout.blade.php`).

---

## Useful Commands & Verification

- **Seed Demo Data (idempotent):** `php artisan db:seed --class=DemoFeatureSeeder` (accounts: `superadmin`, `admintoko`, `admingudang`, `adminacc`, `staffnonaktif`; password: `1234`).
- **Build Theme/Frontend Assets:** `npm run build`
- **Run Pest Suite (Sales, Finance, Gudang, Revamp):**
  `php vendor/bin/pest tests/Feature/Sales tests/Feature/Finance tests/Feature/Gudang tests/Feature/Revamp`
- **Verify Legacy Printables Untouched:**
  `git diff --stat -- resources/css/print.css resources/views/sales/print.blade.php resources/views/gudang/surat-jalan-print.blade.php`
