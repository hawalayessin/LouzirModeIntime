# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

LouzirModeIntime is a Tunisian lingerie/homewear store: a customized **Bagisto** (Laravel 12, PHP 8.3, MySQL/MariaDB) with a Blade + Vue 3 + Tailwind 3 storefront and admin. Defaults are French, TND (three decimals: `119,900 DT`) and `Africa/Tunis`. The storefront is published in French, English and Arabic (RTL). Project documentation is written in French (`README.md`, `docs/`); deployment is on Railway.

## Commands

```sh
composer install
php artisan migrate
php artisan storage:link
php artisan serve                       # http://127.0.0.1:8000

# After pulling, or when views/config look stale
php artisan optimize:clear && php artisan responsecache:clear

# Formatting (Laravel preset)
vendor/bin/pint --test path/to/file.php
vendor/bin/pint path/to/file.php

# Tests (Pest 3)
php vendor/bin/pest tests/Unit/SvgSanitizerTest.php         # one file, no DB needed
php vendor/bin/pest --filter="part of test name"
php vendor/bin/pest --testsuite="Shop Feature Test"         # suite names: phpunit.xml
node --test packages/Louzir/Shop/tests/Unit/HomeSignature.test.cjs   # *.test.cjs unit tests
node tests/browser/footer-links.cjs     # standalone Playwright scripts; need a running app + Edge

# Frontend: each module has its own package.json / Vite build
npm --prefix packages/Louzir/Shop ci
npm --prefix packages/Louzir/Shop run dev
npm --prefix packages/Louzir/Shop run build                 # same for Admin, Installer

# Diagnostics
php artisan louzir:auth-status          # which auth views are actually loaded, plus agreement settings
php artisan louzir:production-check     # read-only production config check (--json available)
php artisan bagisto:translations:check  # translation consistency across packages (EN is canonical)
php artisan indexer:index               # rebuild price/inventory/flat indices
```

CI (`.github/workflows/quality.yml`) runs `composer validate --no-check-publish`, `composer audit --locked --no-dev`, the SVG sanitizer test, `php -l` on tracked files, `git diff --check`, and `npm ci` / `npm audit` / `npm run build` in the root and the three frontend modules. It does **not** run the full test suite.

### Testing hazards

- `phpunit.xml` does not set a database. Without a `.env.testing`, tests connect to the database in `.env`. Configure a dedicated test database before running anything that touches the DB; never use the regular catalog database. `Tests\TestCase` wraps tests in transactions but does not migrate or seed.
- The full suite has known failures (110 in the last recorded full run, listed in `docs/audits/tests-en-echec-2026-10-28.csv`), many from upstream assumptions about USD, English text or seed data. Compare against that list before attributing a failure to your change.
- `tests/Unit/TunisianStoreDefaultsTest.php` runs on in-memory SQLite and needs `pdo_sqlite`.
- A new package test directory must be registered in `phpunit.xml`, `tests/Pest.php` (`uses(...)->in(...)`) and `autoload-dev`.
- Several MySQL instances may exist on a dev machine and the docs disagree on the port; the DB port in `.env` is authoritative. Do not run `bagisto:install` against an existing database.

### Built assets are committed

`public/themes/{shop,admin,installer}/default/build/` is tracked, with hashed filenames and `manifest.json`. Changing JS, CSS, or using a Tailwind class not already in the compiled CSS requires rebuilding that module and committing the output. Many storefront changes avoid this by using inline CSS in Blade and existing utilities. The root `npm run build` does not build the modules.

## Architecture

### Modules and namespaces

Nearly all code lives in `packages/Louzir/<Module>`, but the PHP namespace is still `Webkul\<Module>\` (mapped in `composer.json`). **Do not rename** Webkul/Bagisto namespaces, events, helpers, package ids or icon fonts: the engine depends on them. Keep upstream license and copyright notices.

Each module usually has two providers, registered in different places:
- `<Module>ServiceProvider` in `bootstrap/providers.php`: routes, views, translations, migrations, config merging, events.
- `ModuleServiceProvider` in `config/concord.php`: registers models with Konekt Concord.

Models come as a triplet: `Contracts\X`, `Models\X`, `Models\XProxy`. Relations and observers go through `XProxy` so models stay replaceable. Data access goes through repositories (`Webkul\Core\Eloquent\Repository`, on top of prettus/l5-repository), which controllers receive by injection. Cross-module reactions use string events such as `catalog.product.update.after` or `checkout.order.save.after`, wired in each module's `EventServiceProvider`.

`app/` is thin: rate limiters (`louzir-login`, `louzir-mail`, `louzir-two-factor`, applied to routes via `throttle:`), the `louzir:*` commands, and middleware. `bootstrap/app.php` deliberately removes Laravel's `ConvertEmptyStringsToNull` and replaces the maintenance middleware, so empty form fields arrive as `''`.

### Configuration is data, not files

Merchant settings are stored in `core_config`, scoped by channel and locale, and read with `core()->getConfigData('a.b.c')`. The admin screens are generated from declarative arrays: `packages/Louzir/Admin/src/Config/system.php` (which includes `shipping.php`), with `menu.php` and `acl.php` for navigation and permissions. Settings do not travel with git; production defaults are applied by idempotent migrations in `database/migrations/2026_10_*`. Those preserve explicit merchant choices, and new ones should too.

Storefront content and design (home page, hero, marquee, colors, fonts, motion) have a single schema: `packages/Louzir/Shop/src/Config/home.php`. `Shop\Helpers\HomeContent` reads it with type validation and fallbacks, and `Admin/src/Config/louzir-home.php` generates the admin form from it. To add a field, add it to the schema and add its `admin::louzir-home.*` labels. Avoid hard-coding colors or copy that the schema already exposes.

### Catalog

Products use EAV attributes (`Attribute` module), with behavior per product type in `Product/src/Type/*` (registered in `Config/product_types.php`). The storefront reads denormalized data (`product_flat`, price and inventory indices) built by `Product/src/Helpers/Indexers`. Writing products directly to the DB leaves these stale: go through the repositories/events or run `indexer:index`. Elasticsearch is an optional search backend.

Product and category URLs have no dedicated routes: `Route::fallback` sends unmatched paths to `ProductsCategoriesProxyController`.

Product recommendations (`Shop/src/Services/Recommendation*`) cache only ordered product ids and re-validate status, price and stock on read. `ShopServiceProvider` invalidates that cache on catalog, config and channel events.

### Storefront and admin views

- Views resolve through `Theme\ThemeViewFinder`: a published view in `resources/themes/default/views/` (shop), `resources/admin-themes/default/views/` (admin) or `resources/views/vendor/shop/` can shadow the package view. If an edit has no effect, check for an override (`louzir:auth-status`) and clear caches.
- Vue components are mostly **inline in Blade**, inside `@pushOnce('scripts')`: a `<script type="text/x-template">` plus a `<script type="module">` calling `app.component(...)` on the global `window.app` created in `Resources/assets/js/app.js`. Use `@{{ }}` for Vue interpolation.
- `<x-shop::...>` / `<x-admin::...>` are anonymous Blade components in `Resources/views/components`. Admin and customer listings are `DataGrid` classes rendered by the datagrid component.
- `view_render_event('...')` hooks in Blade are extension points; keep them.
- Storefront interactions call JSON endpoints in `Shop/src/Routes/api.php`.
- Public GET pages use the `cache.response` middleware (FPC module / response cache), so stale HTML may need `responsecache:clear`.
- Storefront strings go through `@lang('shop::...')` in `Resources/lang`; add at least `fr`, `en` and `ar`. Use logical CSS properties so layouts work in RTL.

### Checkout, shipping, payment, mail

Payment methods and carriers are declared in each module's `Config/payment-methods.php` or `Shipping/src/Config/carriers.php` and paired with admin fields. Guest and customer checkout share the same flow. Addresses use Tunisian governorate/municipality/postal code data (`Shop\Helpers\TunisiaMunicipalities`, `Shop/src/Data/postal-code.json`).

Mail uses the `bagisto-dynamic-smtp` mailer (`Core/src/Mail/Transport/DynamicSmtpTransport.php`): admin SMTP settings first, `.env` as fallback, with the stored password encrypted using `APP_KEY`. A newly placed order sends an acknowledgement; the admin "confirm" action emits `sales.order.confirm.after`. Mail locale comes from the order, not the admin or worker. Notification failures must not break order placement. See `docs/customer-email.md`.

## Feature docs

Before changing one of these areas, read the matching file in `docs/`: `hero-carousel`, `marquee-admin`, `product-recommendations`, `product-settings-and-delivery`, `responsive-storefront`, `storefront-stitch-theme`, `typographie`, `customer-email`, `catalog-and-local-development` (demo seeders), `audit-production` (known production issues).
