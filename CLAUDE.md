# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

An internal multi-store retail ERP ("Albarkat ERP") built on Laravel 12 + Inertia.js v2 + React 19/TypeScript. It covers Sales (invoicing/POS), Gudang (warehouse/inventory), Finance (keuangan: income/expense/utang-piutang), HR (users), and Store/Cabang (branch) management. Indonesian terms are used throughout the domain (gudang = warehouse, keuangan = finance, uang keluar/masuk = expense/income, cabang = branch/store, pengeluaran = expense).

## Commands

Backend (PHP / Laravel):
- `composer dev` — runs `php artisan serve` + queue listener + `npm run dev` concurrently (primary local dev entrypoint)
- `php artisan test` or `composer test` — run the full test suite (Pest, run via PHPUnit test suites `Unit`/`Feature`)
- `php artisan test --filter=TestName` or `vendor/bin/pest --filter=TestName` — run a single test
- `php artisan test tests/Feature/Auth/AuthenticationTest.php` — run a single test file
- `php artisan migrate` — run migrations (SQLite locally via `database/database.sqlite`)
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
- Backend: Laravel 12, Inertia (`inertiajs/inertia-laravel`), Ziggy for route helpers in JS (`route()` is globally available in `.tsx` files).
- Frontend: React 19 + TypeScript, TailwindCSS v4, shadcn/radix-ui primitives under `resources/js/components/ui`, DevExtreme (`devextreme-react`) for data grids, TanStack Query for client-side data fetching (used alongside Inertia props, not instead of them — Inertia page props drive the initial render, TanStack Query handles secondary/lazy fetches like lookup dropdowns).
- Path alias: `@/*` → `resources/js/*` (defined in both `tsconfig.json` and `components.json`).
- Deployed to Vercel as PHP serverless functions: `api/index.php` bootstraps `public/index.php` via the `vercel-php` runtime (see `vercel.json`). Production DB is Postgres (`DB_CONNECTION=pgsql` set in `vercel.json` env), local dev DB is SQLite. Don't assume SQLite-only behavior when writing migrations/queries — verify Postgres compatibility too.

### Routing
`routes/web.php` only handles the root redirect and requires one file per domain: `settings.php`, `hr.php`, `sales.php`, `auth.php`, `gudang.php`, `finance.php`, `announcements.php`, `stores.php`. Each domain route file wraps its routes in `Route::middleware(['auth', 'verified'])->group(...)` with its own prefix (e.g. `finance`, `gudang`). When adding a new domain feature, add a new `routes/<domain>.php` and require it from `web.php` rather than growing an existing file with unrelated routes.

### Controllers are the business-logic layer
There's no service/action-class layer — controllers in `app/Http/Controllers/*Controller.php` are large (e.g. `SalesController.php` ~1200 lines, `GudangController.php` ~1080 lines, `FinanceController.php` ~1000 lines) and contain validation, transaction handling, and file storage logic directly. When modifying one of these, read the whole relevant method — don't assume there's a smaller helper/service hiding the logic elsewhere.

Two recurring patterns inside these controllers:
1. **Transaction toggle**: `$useTransaction = env('DB_TRANS', true);` gates `DB::beginTransaction()/commit()/rollBack()` around create/update flows in Finance, Gudang, and Sales controllers. This is a debugging escape hatch (`DB_TRANS=false` in `.env` disables wrapping in a transaction) — preserve this pattern in new mutating endpoints in those controllers rather than hardcoding a transaction.
2. **Dual file storage**: attachment/receipt uploads branch on `config('filesystems.default')` — if `local`/`public`, store on the `public` disk; otherwise store on the `filebase` disk (Filebase, an S3-compatible/IPFS pinning service configured in `config/filesystems.php`) and resolve a public IPFS gateway URL from the object's CID metadata, falling back to a raw S3 URL. This logic is duplicated per-controller (Finance expenses, Gudang product images, Sales attachments) rather than extracted — follow the existing copy when adding a new upload rather than introducing a new abstraction.

### Domain data model
- **Multi-store**: `Store` (`is_main` flags the main/head store). Most operational records (`Product`, `Inventory`, `Expense`, `PendingPayment`, `Invoice`, `User`) carry a `store_id`.
- **Catalog hierarchy**: `Product` → `ProductVariant` → `ProductVariantSize`, with `Inventory` tracking `qty` per `(store_id, product_variant_size_id)`. Stock is always scoped to a store; there's no global stock number.
- **Sales**: `Invoice` → `InvoiceItem` / `InvoicePayment`.
- **Finance**: `Expense` and `PendingPayment` (utang/piutang) both reference a `FinanceLookup` via `description_lookup_id`. `FinanceLookup` (table `finance_lookups`, typed `expense`|`utang`|`piutang`) backs the "description/keterangan" dropdown in the Finance UI — it's a user-extensible lookup table, not an enum. There's also a separate, older `PaymentDescriptionLookup` model — check which one a given payment flow actually uses before assuming they're interchangeable.
- **Stock transfers**: `ProductTransfer` / `ProductTransferItem` move inventory between stores (see `gudang.php` routes: `transfer`, `stock-transfers/{type}`, `return-items`).

### Roles & authorization
Roles are a plain string column on `users.role` (no package like spatie/laravel-permission). Known values: `super_admin`, `admin_toko`, `admin_acc`, `admin_gudang`, and a generic `admin`. There is **no consistent enforcement layer** — check each controller individually:
- `HrController` explicitly checks `auth()->user()?->role !== 'super_admin'` and `abort(403)` in every method (server-side enforced).
- Other controllers (e.g. `FinanceController`) only gate actions in the React layer (`canCreate`/`canEdit`/`canDelete` booleans computed from `user.role` and `user.store.is_main` in the page component) with **no matching server-side role check** on the corresponding routes/endpoints — only `auth`+`verified` middleware. Don't assume a frontend permission check implies a backend one; if you need real enforcement, add it explicitly in the controller.

### Shared Inertia data
`app/Http/Middleware/HandleInertiaRequests.php` shares `auth.user`, `auth.store` (the user's store, via `$request->user()?->store`), `ziggy` (route helper data), and `sidebarOpen` (from a cookie) on every request — these are available as page props in any `.tsx` page without being passed explicitly by the controller.

### Frontend structure
- `resources/js/pages/<domain>/*.tsx` — one Inertia page component per route (e.g. `pages/finance/finance.tsx`, `pages/gudang/gudang-detail.tsx`), often split into `pages/<domain>/components/*Tab.tsx` for tabbed sub-sections (see `pages/finance/components/{ExpenseTab,IncomeTab,PendingTab}.tsx`).
- `resources/js/components/ui/*` — shadcn/radix primitives; treat these as shared library code, not page-specific — a change here affects every page that imports it (e.g. `Combobox` is used in Finance, Sales, Gudang, and HR pages).
- Lookup-style dropdowns (Finance descriptions, payment methods, etc.) are fetched client-side with TanStack Query (`useQuery` against a JSON endpoint like `finance.lookups.index`) rather than passed as Inertia props, so they can be refreshed/invalidated independently (e.g. after inline-creating a new lookup value) without a full page reload.
