# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
# PHP / Laravel
php artisan serve              # start dev server
php artisan migrate            # run migrations
php artisan migrate:fresh --seed  # reset DB
php artisan tinker             # REPL
php artisan test               # run all tests
php artisan test --filter=TestName  # single test
./vendor/bin/pint              # lint/format PHP (Laravel Pint)

# Frontend (Vite)
npm run dev                    # start Vite dev server
npm run build                  # production build

# Nova component (Running card)
npm run build-running          # dev build
npm run build-running-prod     # production build

# Artisan commands (scheduled, run manually with php artisan)
php artisan contest:update-results          # rank works, generate diplomas (every 15 min, once judging has closed)
php artisan works:thumbnails                # make missing thumbnails of works' images
php artisan app:send-to-international-contest  # clone rank-1 winners into EN team contest
php artisan app:notify-contest-end          # send emails on contest end
php artisan app:notify-new-contest          # send emails on new contest
```

## Architecture

**Stack:** Laravel 11 + Laravel Nova 4 (admin panel) + Laravel Sanctum (API auth) + Laravel Fortify (auth actions) + Vite frontend.

### Multi-tenancy via Teams

Every resource is scoped to a `Team`. Teams are identified by a `link` field (e.g. `en` for the international team). Users belong to many teams and have a `current_team_id` active at any time.

Global Eloquent scopes enforce isolation automatically:
- `CurrentTeam` — applied to `Contest` (filters by `team_id = current_team_id`)
- `ContestTeam` — applied to `Work` (joins through contest → team)
- `WorkTeam` — applied to `Score`, `WorkDetails` (joins through work → contest → team)

Super admins (`role = superadmin`) bypass all team scopes. Always use `withoutGlobalScopes()` when you intentionally need cross-team data.

### User Roles

`superadmin > admin > organizer > judge > (participant)`

- `is_super_admin()` — bypasses team scopes
- `is_admin()` — admin or superadmin
- `is_organizer()` — can access Nova (`viewNova` gate)
- `judge` — can score works only during `jury_date → ceremony_date` window

### Contest Lifecycle

`Contest` has phases: `local → national → international`. Key dates: `start_date`, `end_date`, `jury_date`, `ceremony_date` (datetime columns; a time of exactly 00:00:00 on `end_date` / `ceremony_date` means the whole day, see `Contest::closesAt()`).

- Submission window: `start_date` → `end_date`; judging window: `jury_date` → `ceremony_date` (`isSubmissionOpen()` / `isJudgingOpen()` and their scopes)
- `contest:update-results` (scheduled every 15 minutes) ranks contests whose judging has closed and that weren't ranked since (`results_calculated_at`): sums scores → ranks works by `(type, age_group)` group → creates `Diploma` records. Nova's **Recalculate results** runs the same `ContestResultsCalculator`
- `app:send-to-international-contest` clones rank-1 works (one per `type+age_group` category) from finished local/national contests into the active EN-team contest

### Scoring

`Score` has `creativity_score`, `link_score`, `aesthetic_score` (0–10 each). `total_score` is computed automatically in the `saving` hook. Scores can be finalized (`is_finalized = true`), after which they cannot be modified.

### Team Settings (Nova)

Settings are stored in `nova_settings` table with an extra `team_id` column (custom schema, not the package default). `TeamSettingsRepository` reads/writes per team. `NovaServiceProvider::register_settings()` loads field definitions from `app/Nova/Settings/*.php` files (each returns an array of Nova fields) and binds the repository via `resolveUsing`/`fillUsing`.

### API

All API routes are under `/api` with Sanctum token auth. Public endpoints: login, register, verify-email, gallery, blogs, content, sponsors, testimonials. Authenticated endpoints: works CRUD, scores, contests, diplomas, user profile.

### Nova Component

`nova-components/Running` is a local Nova card package (webpack-based, not Vite). It lives at `./nova-components/Running` and is loaded as a path repository in `composer.json`.