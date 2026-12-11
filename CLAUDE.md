# CLAUDE.md

STMS (Sports Tournament Management System) is a Laravel + Inertia/React app. It currently runs the SAF 2026 games in production at <https://saf.utem.edu.my/>. This file holds the technical rules for working in the code. [`AGENTS.md`](AGENTS.md) holds the workflow: reading order, milestone focus and prohibited actions. [`CURRENT_STATE.md`](CURRENT_STATE.md) records what is actually built.

## 1. Production warning

- The server folder `E:\others\saf` (also reached over a network share) **is the live production site**. The IIS docroot is the project root. A PHP edit there goes live at once, and other people edit that folder too.
- Never develop in the production folder. Work in a separate clone, open a PR, and after the merge deploy with `git pull --ff-only` on the server. Leave alone any uncommitted files you did not touch.
- Do not run `composer install`, `npm install`/`npm run build` or `migrate` on the server. Follow [Deploy](#3-deploy).
- Before any destructive action on production (deleting files, overwriting them, changing data), confirm with the maintainer.

## 2. Commands (in a local clone)

| Task | Command |
|---|---|
| PHP tests | `php artisan test` (see the SQLite note below) |
| PHP style | `vendor/bin/pint --test` |
| TypeScript | `npm run typecheck` |
| Build | `npm run build`, then `npm run build:budget` |
| Tenant check | `npm run check:tenant-bypasses` |
| Inventory | `npm run check:inventory` (fails when the counts of routes, migrations, controllers or tests change: update `CURRENT_STATE.md`, `README.md` and `docs/architecture/system-overview.md`) |
| E2E | `npm run test:e2e` (Playwright) |

- `phpunit.xml` points at a MySQL test database. Without a local MySQL, PHPUnit **hangs without any error**. Run on SQLite: `DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array QUEUE_CONNECTION=sync SESSION_DRIVER=array`. Details: [`docs/testing/README.md`](docs/testing/README.md).
- A fresh clone needs `cp .env.example .env && php artisan key:generate`.
- On Windows, `npm run build:budget` can fail on `app.css` even on an unchanged `master`; CI on Linux is the reference.
- Write files with LF line endings; Pint rejects CRLF.

## 3. Deploy

Full runbooks: [`docs/deployment/operations-runbook.md`](docs/deployment/operations-runbook.md) and [`docs/deployment/release-runbook.md`](docs/deployment/release-runbook.md). Points that are easy to miss:

- `composer` fails on a UNC path. Build `vendor/` with `--no-dev` in a local folder, `robocopy /MIR` it to the server, then run `php artisan package:discover`.
- `public/build` is not in git. Build locally with `APP_NAME=SAF` in `.env` (otherwise page titles end in "- Laravel"), copy the assets first and `manifest.json` last. Do not build on the server: its `node_modules` is stale.
- Production uses a route cache: run `php artisan route:cache` after every route change. Config is not cached.
- The production database cannot be reached from a development PC. A migration is applied by the maintainer through phpMyAdmin: give one simple SQL statement per run with literal values (no `INSERT … SELECT`, no `UNION`), plus an `INSERT` into `migrations`.
- Production has no queue worker or scheduler. Do not count on a queued job running by itself.

## 4. Domain rules

- Hierarchy: `Organization → Session → Tournament → Sport → Event → Match → Result`. Every record belongs to a Session. Never assume a tournament happens every year.
- Do not hardcode sport names, medal systems, ranking formulas, tournament formats or point calculations. They are data or configuration.
  - Known exception: the SAF Phase 1/2 dates in `resources/js/Pages/Public/Index.tsx`. They move to Session data after SAF.
- Multi-tenant: every tenant-aware model has `organization_id`, and every query is scoped to it (global scope or trait). Never leak data between organizations.
- **Production SAF has exactly one organization.** Every non-super-admin user (including admin-sport) **must** have an `organization_id`. A user with NULL organization sees data but fails every save ("The selected … id is invalid"). Organization-less global users are not supported.

## 5. Backend (applies now)

- Laravel 13, PHP 8.4, PSR-12 (Pint).
- Business logic lives in **Services** and **Actions**. Controllers stay thin: no business logic and no direct DB queries.
- Validation through **Form Requests**, authorization through **Policies** (Spatie Permission for roles).
- **UUID** primary keys on domain models (exceptions: `Setting` and `DashboardMetricSnapshot` use auto-increment), foreign key constraints, soft deletes where appropriate, audit through Spatie Activity Log.
- Naming: plural snake_case tables, PascalCase models.

## 6. Frontend and UI

- React 18 + Inertia 2 + TypeScript + Tailwind 3. New pages are `.tsx`.
- Design system: shadcn/ui. Allowed: shadcn/ui, Radix UI, Tailwind, Lucide React, class-variance-authority, TanStack Table.
- Forbidden without approval: Material UI, Ant Design, Chakra UI, Mantine, Flowbite, DaisyUI, PrimeReact, Bootstrap, FilamentPHP. Icons: Lucide only (no FontAwesome, HeroIcons or Bootstrap Icons).
- Before creating a component: check `resources/js/components/ui/`, reuse it or extend it, and create a new one only when necessary.
- Dialogs use Dialog / Sheet / Alert Dialog. Never use `alert()`.
- Styling: Tailwind utilities, CVA variants, CSS variables. Avoid inline styles, large custom CSS files and `!important`.

## 7. Tests and documentation

- New features need Feature and/or Unit tests; bug fixes need a regression test.
- CI enforces at least 74.5% coverage (target 80%).
- When behaviour changes, update `CHANGELOG.md` and `TODOS.md`. When the architecture changes, add or update an ADR in `docs/adr/`.

## 8. Not built yet (do not build without instructions)

These are long-term targets, not current requirements:

- REST API `/api/v1` with API Resources and OpenAPI. The app is web/Inertia only: there is no `routes/api.php` and no `app/Http/Resources`.
- Repository Pattern: there is no `app/Repositories`. Use Services and Actions.
- Multi-language beyond BM/English, and support for many organizations at once in production.
