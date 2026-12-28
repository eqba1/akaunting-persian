#!/usr/bin/env bash
# Control the isolated E2E stack. Every wait is bounded; failures exit non-zero.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
COMPOSE=(docker compose -f "$ROOT/docker-compose.e2e.yml")
RUNTIME="$ROOT/tests/e2e/.runtime"
APP_URL="${E2E_BASE_URL:-http://localhost:8010}"

prepare_dirs() {
    mkdir -p "$RUNTIME/mock" \
        "$RUNTIME/storage/app/uploads" "$RUNTIME/storage/app/public" "$RUNTIME/storage/app/temp" \
        "$RUNTIME/storage/framework/cache/data" "$RUNTIME/storage/framework/sessions" \
        "$RUNTIME/storage/framework/views" "$RUNTIME/storage/logs" "$RUNTIME/storage/debugbar" \
        "$RUNTIME/storage/fonts"
}

wait_http() {
    local url="$1" deadline=$((SECONDS + ${2:-90}))
    until curl -sS -o /dev/null -m 5 -w '%{http_code}' "$url" 2>/dev/null | grep -qE '^(200|302)$'; do
        if (( SECONDS >= deadline )); then
            echo "Timed out waiting for $url" >&2
            "${COMPOSE[@]}" ps >&2 || true
            "${COMPOSE[@]}" logs --tail=40 app >&2 || true
            return 1
        fi
        sleep 1
    done
}

case "${1:-}" in
    up)
        prepare_dirs
        "${COMPOSE[@]}" up -d --wait --wait-timeout 180 mysql mock
        "${COMPOSE[@]}" up -d app
        wait_http "http://localhost:8090/__mock/health" 30
        # The application must reach the provider mock server-side, over the compose network.
        "${COMPOSE[@]}" exec -T app php -r 'exit(@file_get_contents("http://mock:8090/__mock/health", false, stream_context_create(["http" => ["timeout" => 5]])) === "ok" ? 0 : 1);' \
            || { echo "app container cannot reach http://mock:8090" >&2; exit 1; }
        ;;
    reset)
        prepare_dirs
        "${COMPOSE[@]}" exec -T app timeout 420 php -d memory_limit=1G artisan e2e:reset --force
        curl -sS -m 5 -X POST http://localhost:8090/__mock/reset > /dev/null
        wait_http "$APP_URL/auth/login" 90
        ;;
    artisan)
        shift
        "${COMPOSE[@]}" exec -T app timeout 300 php artisan "$@"
        ;;
    down)
        "${COMPOSE[@]}" down
        ;;
    destroy)
        "${COMPOSE[@]}" down -v
        ;;
    logs)
        "${COMPOSE[@]}" logs --tail="${2:-100}" app mock
        ;;
    *)
        echo "usage: $0 up|reset|artisan <cmd>|down|destroy|logs" >&2
        exit 2
        ;;
esac
