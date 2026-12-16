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

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v2

- Use all Inertia features from v1 and v2. Check the documentation before making changes to ensure the correct approach.
- New features: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
