# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

> **Required Reading:** Always read [AGENTS.md](AGENTS.md) and [docs/REVAMP_IMPLEMENTATION.md](docs/REVAMP_IMPLEMENTATION.md) first for revamp UX/design rules, anti-fraud invariants, and `/baru` module conventions.

## What this is

An internal multi-store retail ERP ("Albarkat ERP") built on **Laravel 13**, running a **Filament v5 (`/baru`)** revamp (Livewire v4 + Tailwind CSS v4) in parallel alongside the legacy **Inertia.js v2 + React 19/TypeScript** UI. It covers Sales (invoicing/POS), Gudang (warehouse/inventory), Finance (keuangan: uang masuk/keluar, utang-piutang, neraca), HR (users), Store/Cabang (branch) management, and Super Admin anti-fraud oversight. Indonesian terms are used throughout the domain (gudang = warehouse, keuangan = finance, uang keluar/masuk = expense/income, cabang = branch/store, pengeluaran = expense).

See [docs/REVAMP_PLAN.md](docs/REVAMP_PLAN.md) for the revamp specification and [docs/REVAMP_IMPLEMENTATION.md](docs/REVAMP_IMPLEMENTATION.md) for full details of what has been built.

## Commands

Backend (PHP / Laravel):
- `composer dev` — runs `php artisan serve` + queue listener + `npm run dev` concurrently (primary local dev entrypoint)
- `php artisan test` or `composer test` — run the full test suite (Pest, run via PHPUnit test suites `Unit`/`Feature`)
- `php artisan test --filter=TestName` or `vendor/bin/pest --filter=TestName` — run a single test
- `php artisan test tests/Feature/Auth/AuthenticationTest.php` — run a single test file
- `php artisan migrate` — run migrations (SQLite locally via `database/database.sqlite`)
- `php artisan db:seed --class=DemoFeatureSeeder` — idempotent demo seeder for testing `/baru` across all roles (`superadmin`, `admintoko`, `admingudang`, `adminacc`, `staffnonaktif`, password `1234`)
- `php artisan tinker` — REPL

Frontend (Node/Vite):
- `npm run dev` — Vite dev server
- `npm run build` / `npm run build:ssr` — production build (SSR variant also builds `resources/js/ssr.tsx`)
- `npm run types` — `tsc --noEmit`, the type-check gate (run this after any `.tsx`/`.ts` change)
- `npm run lint` — ESLint with `--fix`
- `npm run format` / `npm run format:check` — Prettier (with `prettier-plugin-organize-imports` and `prettier-plugin-tailwindcss`)

There is no combined single-command CI script — type-check, lint, and Pest are separate and should be run separately when verifying changes.

## Architecture

### Stack & deployment
### Stack & deployment
- Backend: **Laravel 13**, **Filament v5** (`/baru`, `app/Providers/Filament/BaruPanelProvider.php`) with Livewire v4, Filament Shield v4 (`bezhansalleh/filament-shield` / `spatie/laravel-permission`), and Spatie Activitylog v5 (`spatie/laravel-activitylog`).
- Legacy Frontend (kept running in parallel, including all printables): Inertia (`inertiajs/inertia-laravel`), Ziggy (`route()`), React 19 + TypeScript, TailwindCSS v4, shadcn/radix-ui (`resources/js/components/ui`), DevExtreme (`devextreme-react`), TanStack Query.
- **Do NOT modify legacy print layouts:** `/sales/{id}/print`, `/gudang/surat-jalan/{id}/print`, and `resources/css/print.css` must remain untouched.
- Path alias: `@/*` → `resources/js/*` (defined in both `tsconfig.json` and `components.json`).
- Deployed to a **VPS running PHP 8.5** (`php: ^8.4`, Nginx/Caddy + PHP-FPM + Redis). Production DB is **MySQL** (`DB_CONNECTION=mysql`), local dev & Pest tests use **SQLite** (`database/database.sqlite` / `:memory:`). Don't write engine-specific SQL (like `CAST(... AS SIGNED)` or Postgres-only clauses) when writing migrations/queries — always use `whereDate(...)` for `date`-cast columns and verify both MySQL and SQLite compatibility.
- File storage defaults to the VPS local `public` disk (`storage/app/public`, linked via `php artisan storage:link`), while keeping legacy `http(s)` / Filebase URLs readable.

### Routing & `/baru` Filament Panel
- **Legacy web routes:** `routes/web.php` requires domain files: `settings.php`, `hr.php`, `sales.php`, `auth.php`, `gudang.php`, `finance.php`, `announcements.php`, `stores.php`, each wrapped in `Route::middleware(['auth', 'verified'])->group(...)`.
- **`/baru` Filament v5 Panel:** Configured in `app/Providers/Filament/BaruPanelProvider.php` (Velvet Emerald & Brushed Gold light-only theme in `resources/css/filament/baru/theme.css`, split login in `app/Filament/Pages/Auth/Login.php`, role redirects in `app/Http/Responses/BaruLoginResponse.php`, bottom-left `Keluar` hook in `resources/views/filament/sidebar-logout.blade.php`).
  - Support helpers live in `app/Filament/Support/`: `BranchScope` (store scoping & role labels), `RupiahInput` (live Indonesian dot-thousand formatting `1.000.000`), and `ExcelReportBuilder` (branded `.xlsx` exports via PhpSpreadsheet).
  - `/baru` enforces strictly vertical full-width `Schema` forms/infolists (`$schema->columns(1)` + `->columnSpanFull()->columns(1)`), compact zero-overflow tables (click-row navigation, no horizontal row-action button columns), and clickable drill-down statistics across Dashboard, Uang Masuk, Statistik Penjualan, Piutang, and Laporan Kas Bulanan.

### Controllers & shared domain services
Core controllers in `app/Http/Controllers/*Controller.php` are large (e.g. `SalesController.php`, `GudangController.php`, `FinanceController.php`) and contain validation and transaction orchestration directly. Shared cross-cutting domain logic is extracted into `app/Services/`:
- `app/Services/UploadService.php` — stores uploads on `public` disk (with legacy `filebase` fallback when configured) and safely deletes owned local files without breaking external legacy URLs.
- `app/Services/DocumentNumberService.php` — generates sequential `YYYYMMDDxxxxCODE` invoice numbers and `TRF-{IN|OUT}-YYYYMMDDxxxxCODE` transfer numbers.
- `app/Services/InventoryService.php` — handles stock deduction, invoice-cancel restoration, and strict branch-to-branch transfers.
- `app/Services/FraudNotifier.php` — sends database bell notifications to active `super_admin` users when items sell below `catalog_price`, invoices are cancelled, non-super-admins modify/delete financial records, or backdated transactions are created.

One recurring pattern inside these controllers:
1. **Transaction toggle**: `$useTransaction = env('DB_TRANS', true);` gates `DB::beginTransaction()/commit()/rollBack()` around create/update flows in Finance, Gudang, and Sales controllers. This is a debugging escape hatch (`DB_TRANS=false` in `.env` disables wrapping in a transaction) — preserve this pattern in new mutating endpoints in those controllers rather than hardcoding a transaction.

### Domain data model
- **Multi-store**: `Store` (`is_main` flags the main/head store). Most operational records (`Product`, `Inventory`, `Expense`, `PendingPayment`, `Invoice`, `User`) carry a `store_id`.
- **Catalog hierarchy**: `Product` → `ProductVariant` → `ProductVariantSize`, with `Inventory` tracking `qty` per `(store_id, product_variant_size_id)`. Stock is always scoped to a store; there's no global stock number.
- **Sales**: `Invoice` → `InvoiceItem` / `InvoicePayment`.
- **Finance**: `Expense` and `PendingPayment` (utang/piutang) both reference a `FinanceLookup` via `description_lookup_id`. `FinanceLookup` (table `finance_lookups`, typed `expense`|`utang`|`piutang`) backs the "description/keterangan" dropdown in the Finance UI — it's a user-extensible lookup table, not an enum. There's also a separate, older `PaymentDescriptionLookup` model — check which one a given payment flow actually uses before assuming they're interchangeable.
- **Stock transfers**: `ProductTransfer` / `ProductTransferItem` move inventory between stores (see `gudang.php` routes: `transfer`, `stock-transfers/{type}`, `return-items`).

### Roles & authorization
- **Users & passwords:** `users.role` holds `super_admin`, `admin_toko`, `admin_gudang`, `admin_acc` (or legacy `admin`), and `users.is_active` controls panel access. `AppServiceProvider` sets `Password::defaults(fn () => Password::min(1))` (short passwords such as `1234` are intentionally allowed).
- **`/baru` Panel RBAC:** Strictly enforced server-side via Policies under `app/Policies/` (`InvoicePolicy`, `InvoicePaymentPolicy`, `ExpensePolicy`, `PendingPaymentPolicy`, `ProductPolicy`, `ProductTransferPolicy`, `AnnouncementPolicy`, `UserPolicy`, `StorePolicy`, `RolePolicy`) and `bezhansalleh/filament-shield` (`/baru/shield/roles`, restricted to `super_admin`).
- **Legacy React controllers:** `HrController` explicitly checks `auth()->user()?->role !== 'super_admin'`, whereas several other legacy controllers only gate actions in React — check each legacy endpoint individually rather than assuming controller parity with `/baru` policies.

### Shared Inertia data
`app/Http/Middleware/HandleInertiaRequests.php` shares `auth.user`, `auth.store` (the user's store, via `$request->user()?->store`), `ziggy` (route helper data), and `sidebarOpen` (from a cookie) on every request — these are available as page props in any `.tsx` page without being passed explicitly by the controller.

### Frontend structure
- `resources/js/pages/<domain>/*.tsx` — one Inertia page component per route (e.g. `pages/finance/finance.tsx`, `pages/gudang/gudang-detail.tsx`), often split into `pages/<domain>/components/*Tab.tsx` for tabbed sub-sections (see `pages/finance/components/{ExpenseTab,IncomeTab,PendingTab}.tsx`).
- `resources/js/components/ui/*` — shadcn/radix primitives; treat these as shared library code, not page-specific — a change here affects every page that imports it (e.g. `Combobox` is used in Finance, Sales, Gudang, and HR pages).
- Lookup-style dropdowns (Finance descriptions, payment methods, etc.) are fetched client-side with TanStack Query (`useQuery` against a JSON endpoint like `finance.lookups.index`) rather than passed as Inertia props, so they can be refreshed/invalidated independently (e.g. after inline-creating a new lookup value) without a full page reload.
