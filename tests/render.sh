#!/bin/sh
set -eu
cd "$(dirname "$0")"
export RENDER_TEST_IMAGE="${1:?Pass the locally built Render image}"
TEST_SECRET=$(openssl rand -hex 24)
export TEST_SECRET
project="ecobazar-render-test-$$"
compose() {
    docker compose -p "$project" -f render.yml "$@"
}
trap 'compose down -v' EXIT
compose up --pull never -d
for boot in first restart; do
    if [ "$boot" = restart ]; then
        compose restart web
    fi
    url="http://$(compose port web 10000)/api"
    curl -fsS --retry 30 --retry-delay 1 --retry-all-errors --max-time 5 "$url/health" >/dev/null || {
        compose logs web
        exit 1
    }
    python3 render.py "$url"
done
