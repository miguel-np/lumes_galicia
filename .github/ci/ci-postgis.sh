#!/usr/bin/env bash
# GitHub-hosted CI only: isolated, synthetic, no repository or user data mounted.
set -euo pipefail
if [[ "${GITHUB_ACTIONS:-}" != true || -z "${RUNNER_TEMP:-}" ]]; then
  echo 'Only the disposable GitHub Actions runner may invoke this helper.' >&2
  exit 2
fi
root=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
name="lume-ci-pg-${GITHUB_RUN_ID:?}-${GITHUB_RUN_ATTEMPT:?}"
redis_name="lume-ci-redis-${GITHUB_RUN_ID}-${GITHUB_RUN_ATTEMPT}"
case "${1:-}" in
  start)
    docker build --pull --file "$root/.github/ci/postgis.Dockerfile" --tag lume-postgis19:ci "$root"
    docker build --pull --file "$root/.github/ci/redis.Dockerfile" --tag lume-redis8:ci "$root"
    docker run -d --name "$redis_name" --publish 127.0.0.1:6379:6379 lume-redis8:ci >/dev/null
    docker run -d --name "$name" --publish 127.0.0.1:5432:5432 \
      -e POSTGRES_DB=lume_galicia_test -e POSTGRES_USER=lume -e POSTGRES_PASSWORD=lume_test \
      lume-postgis19:ci >/dev/null
    for attempt in {1..60}; do
      if docker exec "$name" pg_isready -h 127.0.0.1 -p 5432 -U lume -d lume_galicia_test >/dev/null 2>&1; then
        version=$(docker exec -e PGPASSWORD=lume_test "$name" psql -h 127.0.0.1 -U lume -d lume_galicia_test -At -v ON_ERROR_STOP=1 -c "SELECT (current_setting('server_version_num')::integer / 10000)::text || '|' || postgis_lib_version()")
        printf 'Actual database runtime: %s\n' "$version"
        test "$version" = '19|3.7.1'
        docker exec "$name" id -u | grep -Fx 65532
        if docker exec "$redis_name" redis-cli ping | grep -Fx PONG; then
          docker exec "$redis_name" redis-cli INFO server | tr -d '\r' | grep -Eq '^redis_version:8[.]'
          exit 0
        fi
      fi
      sleep 1
    done
    echo 'PostGIS never reached TCP readiness' >&2
    exit 1
    ;;
  stop)
    docker rm -f -v "$name" "$redis_name" >/dev/null 2>&1 || true
    ;;
  *)
    exit 2
    ;;
esac
