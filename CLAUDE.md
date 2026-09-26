# CLAUDE.md — Photography Contest Platform

Read `docs/plan.md` (architecture), `docs/PHASES.md` (progress checklist) and `docs/design.md` (UI) before starting a phase.

## Stack
Laravel 13 · PHP 8.4 · MySQL 8 · Redis · Horizon · Inertia + Vue 3 + Tailwind (public, user, judge) · Blade `admin::` namespace (admin) · Pest · Pint · Larastan level 6.

## Commands
- `composer test` — Pest
- `composer lint` — Pint (use `vendor/bin/pint` to fix)
- `composer analyse` — Larastan
- `npm run dev` / `npm run build`
- `php artisan horizon`

## Conventions
- Business logic lives in `app/Actions` (one public `handle()` per class) and `app/Services`; controllers stay thin.
- Enums in `app/Enums`, DTOs in `app/Data` (readonly classes).
- Admin controllers in `App\Http\Controllers\Admin`, routes in `routes/admin.php` (prefix `/admin`, name `admin.`), views via `admin::`.
- Inertia pages in `resources/js/Pages/{Public,User,Judge}`, layouts in `resources/js/Layouts`.
- Money = integer minor units. Dates stored in UTC, displayed in the edition timezone.
- Every new env var goes into `.env.example` with a comment.
- Log state changes with spatie/activitylog.
- Code, comments and commit messages in English. Commit message: `Phase N: <name>`.

## Rules
- Give a plan first; wait for OK before writing code (unless told otherwise).
- Do only the current phase. Leave clearly marked extension points for later phases.
- Every phase ends with test, lint and analyse green, and the boxes in `docs/PHASES.md` ticked.
