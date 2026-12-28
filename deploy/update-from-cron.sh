#!/usr/bin/env bash
# Finishes an update on a host without a terminal. Add it as a cron job, wait for the result file, then
# delete the cron job. Each action runs once per release, however often cron starts it.
#
#   update-from-cron.sh                 migrate, clear caches, show what currency:to-toman would do
#   update-from-cron.sh cheques 1       switch the cheques and bank accounts module on for company 1
#   update-from-cron.sh toman 1         convert company 1, amounts by their stored rate
#   update-from-cron.sh toman 1 10      convert company 1, ten rials to one toman
#
# Result: storage/logs/update-result.txt

set -uo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)" || exit 1
cd "$project_dir" || exit 1

php_bin="${PHP_BIN:-php}"
action="${1:-update}"
company="${2:-1}"
rate="${3:-}"
result="storage/logs/update-result.txt"

case "$action" in update|cheques|toman) ;; *) echo "Unknown action: $action" >&2; exit 2 ;; esac
[[ "$company" =~ ^[0-9]+$ && ( -z "$rate" || "$rate" =~ ^[0-9]+$ ) ]] || { echo "Company and rate must be numbers" >&2; exit 2; }

# A new upload changes this script's release file, which allows the update to run again.
release="$(cat deploy/release.txt 2>/dev/null || echo none)"
marker="storage/framework/update-${action}-${company}-${release}"

# mkdir is atomic: a second cron start while the first is still working stops here.
mkdir "$marker" 2>/dev/null || exit 0

{
    echo "== $(date '+%Y-%m-%d %H:%M:%S') $action (release $release)"
    "$php_bin" -v | head -1

    if [ "$action" = update ]; then
        # The payment-requests migration stops once on long table prefixes and succeeds the second time.
        "$php_bin" artisan migrate --force --no-interaction || "$php_bin" artisan migrate --force --no-interaction
        status=$?
        "$php_bin" artisan optimize:clear || status=$?
        "$php_bin" artisan currency:to-toman "$company"
    elif [ "$action" = cheques ]; then
        "$php_bin" artisan module:install cheques "$company" "${APP_LOCALE:-fa-IR}" --no-interaction
        status=$?
        "$php_bin" artisan cache:clear || status=$?
    else
        "$php_bin" artisan currency:to-toman "$company" --force ${rate:+--rial-per-toman="$rate"}
        status=$?
    fi

    [ "$status" -eq 0 ] && echo "RESULT: OK" || echo "RESULT: FAILED ($status)"
} >> "$result" 2>&1
