#!/usr/bin/env bash
# Checks that the database stays usable for both this branch and main
# (PLAN-2027.md, ground rule 5):
#   1. on this branch: fresh database, migrate (all migrations)
#   2. on main: composer install, migrate, test suite, every model loads
#      from the branch-migrated database
#   3. back on this branch: composer install, roll back the branch-only
#      migrations, and the schema is the same as main's own schema
#
# Uses a throw-away SQLite file, never the .env database. Needs a clean tree.
# Usage: scripts/check-reversible.sh [main-branch]   (default: main)
set -euo pipefail

MAIN="${1:-main}"
ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"
BRANCH="$(git rev-parse --abbrev-ref HEAD)"
WORK="$(mktemp -d)"
DB="$WORK/check.sqlite"
SNAP="$WORK/schema-snapshot.php"

[ "$BRANCH" != "$MAIN" ] || { echo "Run this from the feature branch, not $MAIN."; exit 1; }
# Untracked files too: they would follow us onto main and break its tests
[ -z "$(git status --porcelain)" ] || { echo "Commit or stash your changes first (untracked files too)."; exit 1; }
[ ! -f bootstrap/cache/config.php ] || { echo "Config is cached (php artisan config:clear) - env overrides would be ignored."; exit 1; }

# Schema snapshot helper, kept outside the repo so it exists on both branches.
cat > "$SNAP" <<'PHP'
<?php
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$schema = Illuminate\Support\Facades\Schema::getFacadeRoot();
$out = [];
foreach ($schema->getTableListing() as $table) {
    $table = preg_replace('/^main\./', '', $table);
    if ($table === 'migrations' || str_starts_with($table, 'sqlite_')) continue;
    $cols = array_map(fn ($c) => $c['name'].' '.$c['type'].($c['nullable'] ? ' null' : ''), $schema->getColumns($table));
    $out[] = $table.': '.implode(', ', $cols);
}
sort($out);
echo implode("\n", $out), "\n";
PHP

export DB_CONNECTION=sqlite DB_DATABASE="$DB"
# After switching code, compiled views and caches from the other branch must go:
# views compiled with Livewire (branch) break main, which has no Livewire.
# Deploying either way needs the same: php artisan optimize:clear.
clear_caches() {
  php artisan optimize:clear -q
  find "${TMPDIR:-/tmp}/dam-testing-storage/framework/views" -name '*.php' -delete 2>/dev/null || true
}
restore() { git checkout -q "$BRANCH" && composer install -q --no-interaction >/dev/null 2>&1 && clear_caches || true; }
trap 'echo "FAILED - back to $BRANCH"; restore; rm -rf "$WORK"' ERR

echo "== 1. $BRANCH: migrate a fresh database"
touch "$DB"
php artisan migrate --force -q
BRANCH_MIGRATIONS=$(ls database/migrations | sort)

echo "== 2. $MAIN: composer install, migrate, tests, models"
git checkout -q "$MAIN"
composer install -q --no-interaction
clear_caches
MAIN_MIGRATIONS=$(ls database/migrations | sort)
php artisan migrate --force
php artisan migrate:status | tail -3
# phpunit.xml's in-memory DB (its <env> doesn't override variables already set)
env -u DB_CONNECTION -u DB_DATABASE php artisan test --compact > "$WORK/tests.txt" 2>&1 || { tail -30 "$WORK/tests.txt"; false; }
grep -E "Tests:" "$WORK/tests.txt"
php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (glob("app/Models/*.php") as $f) {
    $class = "App\\Models\\".basename($f, ".php");
    if (! is_subclass_of($class, Illuminate\Database\Eloquent\Model::class)) continue;
    $class::query()->withoutGlobalScopes()->first();
    echo "  ok $class\n";
}'
# main's own schema, for the comparison in step 3
MAIN_DB="$WORK/main.sqlite"; touch "$MAIN_DB"
DB_DATABASE="$MAIN_DB" php artisan migrate --force -q
DB_DATABASE="$MAIN_DB" php "$SNAP" "$ROOT" > "$WORK/main-schema.txt"

echo "== 3. $BRANCH: roll back the branch-only migrations"
git checkout -q "$BRANCH"
composer install -q --no-interaction
clear_caches
STEPS=$(comm -13 <(echo "$MAIN_MIGRATIONS") <(echo "$BRANCH_MIGRATIONS") | grep -c . || true)
echo "  branch-only migrations: $STEPS"
if [ "$STEPS" -gt 0 ]; then php artisan migrate:rollback --force --step="$STEPS"; fi
php "$SNAP" "$ROOT" > "$WORK/rolled-back-schema.txt"
if diff -u "$WORK/main-schema.txt" "$WORK/rolled-back-schema.txt"; then
  echo "  schema after rollback = $MAIN's schema"
else
  echo "Schema after rollback differs from $MAIN's (diff above)."; false
fi
php artisan migrate --force -q

trap - ERR
rm -rf "$WORK"
echo "OK: $BRANCH and $MAIN both work on the same database, and the branch rolls back cleanly."
