#!/usr/bin/env bash
#
# Run the test suite against one or more Meilisearch versions, each in its own container.
#
#   docker/test-matrix.sh v1.3 v1.10 v1.58
#   docker/test-matrix.sh            # uses the versions in docker/meilisearch-versions.txt
#
# Environment:
#   PHP_IMAGE   PHP image to run the tests in (default: php:8.4-cli)
#   PHPUNIT     extra arguments for phpunit, e.g. PHPUNIT="--filter IndexManagementTest"

set -uo pipefail

cd "$(dirname "$0")/.."

PHP_IMAGE="${PHP_IMAGE:-php:8.4-cli}"
NETWORK="lm-test-matrix"
CONTAINER="lm-test-meilisearch"
KEY="test-matrix-key"

if [ "$#" -gt 0 ]; then
    VERSIONS=("$@")
else
    VERSIONS=()
    while IFS= read -r line; do
        line="${line%%#*}"
        line="$(echo "$line" | xargs)"
        [ -n "$line" ] && VERSIONS+=("$line")
    done < docker/meilisearch-versions.txt
fi

docker network inspect "$NETWORK" >/dev/null 2>&1 || docker network create "$NETWORK" >/dev/null

cleanup() { docker rm -f "$CONTAINER" >/dev/null 2>&1; }
trap cleanup EXIT

declare -a RESULTS=()
FAILED=0

for version in "${VERSIONS[@]}"; do
    echo "=== Meilisearch $version ==="
    cleanup

    if ! docker run -d --name "$CONTAINER" --network "$NETWORK" \
        -e MEILI_MASTER_KEY="$KEY" -e MEILI_NO_ANALYTICS=true \
        "getmeili/meilisearch:$version" >/dev/null; then
        RESULTS+=("$version: could not start image")
        FAILED=1
        continue
    fi

    # wait until Meilisearch is available
    ready=0
    for _ in $(seq 1 60); do
        if docker run --rm --network "$NETWORK" "$PHP_IMAGE" \
            php -r 'exit(@file_get_contents("http://'"$CONTAINER"':7700/health") ? 0 : 1);' >/dev/null 2>&1; then
            ready=1
            break
        fi
        sleep 1
    done

    if [ "$ready" -ne 1 ]; then
        RESULTS+=("$version: did not become healthy")
        FAILED=1
        continue
    fi

    output=$(docker run --rm --network "$NETWORK" -v "$PWD":/app -w /app \
        -e MEILISEARCH_TEST_HOST="http://$CONTAINER:7700" -e MEILISEARCH_TEST_KEY="$KEY" \
        "$PHP_IMAGE" vendor/bin/phpunit --colors=never ${PHPUNIT:-} 2>&1)
    status=$?

    summary=$(echo "$output" | grep -E "^(OK|Tests:)" | tail -1)
    if [ "$status" -eq 0 ]; then
        RESULTS+=("$version: $summary")
    else
        FAILED=1
        RESULTS+=("$version: FAILED $summary")
        echo "$output" | grep -E "^[0-9]+\) " -A6
    fi
done

echo
echo "=== Summary ==="
printf '%s\n' "${RESULTS[@]}"

exit "$FAILED"
