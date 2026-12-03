#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"
repo_root=$(cd ../.. && pwd)
export CONTACT_E2E_PROJECT="contact-ui-e2e-$$-$RANDOM"
export CONTACT_E2E_PORT="${CONTACT_E2E_PORT:-18084}"

if [[ ! "$CONTACT_E2E_PORT" =~ ^[1-9][0-9]{3,4}$ ]] || (( CONTACT_E2E_PORT > 65535 )); then
    printf '%s\n' 'Set CONTACT_E2E_PORT to a free port between 1000 and 65535.' >&2
    exit 1
fi

# Keep the bundled browser's app data separate from Firefox profiles on the host.
firefox_data=$(mktemp -d "${TMPDIR:-/tmp}/contact-ui-firefox.XXXXXX")
export MOZ_APP_DATA="$firefox_data"

compose() {
    docker compose --env-file /dev/null -f "$repo_root/compose.test.yaml" -p "$CONTACT_E2E_PROJECT" --profile e2e "$@"
}

cleanup() {
    local status=$?
    trap - EXIT
    if (( status != 0 )); then
        mkdir -p test-results
        compose logs --no-color ui-app mysql-test > test-results/compose.log 2>&1 || true
    fi
    compose down --volumes || { if (( status == 0 )); then status=1; fi; }
    rm -rf -- "$firefox_data"
    exit "$status"
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
compose up -d --build --wait --wait-timeout 180 ui-app ui-fixtures
./node_modules/.bin/playwright test "$@"
