#!/usr/bin/env bash
# Runs the test suite in both admin modes (PLAN-2027.md 2.7):
#   ADMIN_PANEL=filament  the new admin at /admin, Nova off (the switch-over)
#   ADMIN_PANEL=nova      Nova back at /admin, the new admin at /manage (the way back)
# Tests of Nova's own pages skip in the first run; tests of the new admin's
# pages skip in the second.
set -euo pipefail
cd "$(dirname "$0")/.."

status=0
for mode in filament nova; do
    echo "== ADMIN_PANEL=$mode"
    if ! ADMIN_PANEL=$mode php artisan test --compact; then
        echo "FAIL: ADMIN_PANEL=$mode"
        status=1
    fi
done

[ $status -eq 0 ] && echo "PASS: both admin modes"
exit $status
