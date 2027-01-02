#!/usr/bin/env bash
# Exercise the exact image already built and scanned in this job. All
# containers, data and credentials are synthetic, local and ephemeral.
set -euo pipefail
umask 077

kind="${1:-}"
case "$kind" in api|web|ml|postgres|redis) ;; *) echo "Unsupported image"; exit 2 ;; esac
image="lume-${kind}:scan"
suffix="lume-smoke-${GITHUB_RUN_ID:-local}-${GITHUB_RUN_ATTEMPT:-0}-${RANDOM}"
runtime="${suffix}-runtime"
database="${suffix}-database"
redis="${suffix}-redis"
network="${suffix}-network"
envfile=$(mktemp)

cleanup() {
  docker rm -f -v "$runtime" "$database" "$redis" >/dev/null 2>&1 || true
  docker network rm "$network" >/dev/null 2>&1 || true
  rm -f "$envfile"
}
trap cleanup EXIT

wait_for() {
  local label=$1
  shift
  local attempt
  for attempt in {1..40}; do
    if "$@" >/dev/null 2>&1; then
      printf '%s: verified\n' "$label"
      return 0
    fi
    sleep 1
  done
  printf '%s: failed to become ready\n' "$label" >&2
  docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$runtime" >&2 2>/dev/null || true
  return 1
}

case "$kind" in
  api)
    # Same pinned and patched service build as the quality workflow.
    # The runtime network itself is internal and has no egress.
    root=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
    pg_image='lume-postgis19:smoke'
    redis_image='lume-redis8:smoke'
    docker build --pull --file "$root/.github/ci/postgis.Dockerfile" --tag "$pg_image" "$root" >/dev/null
    docker build --pull --file "$root/.github/ci/redis.Dockerfile" --tag "$redis_image" "$root" >/dev/null
    docker network create --internal "$network" >/dev/null
    db_password=$(openssl rand -hex 16)
    app_secret=$(openssl rand -hex 32)
    jwt_passphrase=$(openssl rand -hex 32)
    db_url=$(printf '%s://%s:%s@%s:%s/%s?serverVersion=19&charset=utf8' postgresql lume "$db_password" postgres 5432 lume_smoke_test)
    docker run -d --name "$database" --network "$network" --network-alias postgres \
      -e POSTGRES_DB=lume_smoke_test -e POSTGRES_USER=lume -e "POSTGRES_PASSWORD=$db_password" \
      "$pg_image" >/dev/null
    docker run -d --name "$redis" --network "$network" --network-alias redis "$redis_image" >/dev/null
    # The image initializes with a socket-only PostgreSQL before its final TCP listener.
    wait_for 'Isolated PostGIS TCP' docker exec "$database" pg_isready -h postgres -p 5432 -U lume -d lume_smoke_test
    wait_for 'Isolated Redis' docker exec "$redis" redis-cli ping
    actual_version=$(docker exec -e "PGPASSWORD=$db_password" "$database" psql -h 127.0.0.1 -U lume -d lume_smoke_test -At -v ON_ERROR_STOP=1 -c "SELECT (current_setting('server_version_num')::integer / 10000)::text || '|' || postgis_lib_version()")
    test "$actual_version" = '19|3.7.1'

    cat > "$envfile" <<VARS
APP_SECRET=$app_secret
DATABASE_URL=$db_url
DATABASE_TEST_URL=$db_url
REDIS_URL=redis://redis:6379
REDIS_CACHE_URL=redis://redis:6379/1
REDIS_RATE_LIMITER_URL=redis://redis:6379/2
REDIS_MESSENGER_URL=redis://redis:6379/3
MESSENGER_TRANSPORT_DSN=doctrine://default
JWT_SECRET_KEY=/tmp/smoke-private.pem
JWT_PUBLIC_KEY=/tmp/smoke-public.pem
JWT_PASSPHRASE=$jwt_passphrase
JWT_TOKEN_TTL=3600
DEFAULT_URI=http://127.0.0.1:8000
MAILER_DSN=null://null
CORS_ALLOW_ORIGIN=http://127.0.0.1:3000
S3_ENDPOINT=http://127.0.0.1:9
S3_BUCKET=synthetic-smoke-only
S3_REGION=eu-west-1
S3_ACCESS_KEY=synthetic-smoke-only
S3_SECRET_KEY=synthetic-smoke-only
SENTRY_DSN=
NASA_FIRMS_API_KEY=
METEOGALICIA_API_KEY=
GOOGLE_VISION_API_KEY=
AWS_REKOGNITION_KEY=
AWS_REKOGNITION_SECRET=
HIVE_MODERATION_API_KEY=
CIRCUIT_BREAKER_THRESHOLD=0.3
CIRCUIT_BREAKER_WINDOW=60
CIRCUIT_BREAKER_COOLDOWN=600
CIRCUIT_BREAKER_MIN_REQUESTS=5
IMAGE_MIN_WIDTH=640
IMAGE_MIN_HEIGHT=480
IMAGE_MAX_SIZE_BYTES=10485760
REPORT_SIMILARITY_MAX_DISTANCE=8
REPORT_SIMILARITY_RADIUS_METERS=1000
VARS
    # Prod runtime configuration comes from the actual image built in this
    # job; if the image incorrectly depends on a .env file, migration fails.
    docker run --rm --network "$network" --env-file "$envfile" "$image" \
      php -d variables_order=EGPCS bin/console doctrine:migrations:migrate --no-interaction
    docker run -d --name "$runtime" --network "$network" --env-file "$envfile" "$image" >/dev/null
    wait_for 'API runtime core readiness' docker exec "$runtime" php -r '
      $body = @file_get_contents("http://127.0.0.1:8000/api/health");
      if (false === $body) { exit(1); }
      $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
      if (($data["scope"] ?? null) !== "core_readiness" || ($data["status"] ?? null) !== "healthy") { exit(1); }
      foreach (["database", "redis", "rate_limiter"] as $service) {
          if (($data["services"][$service]["status"] ?? null) !== "healthy") { exit(1); }
      }
      foreach (["google_vision", "aws_rekognition", "hive_moderation"] as $service) {
          if (($data["services"][$service]["status"] ?? null) !== "not_checked") { exit(1); }
      }
    '
    ;;
  postgres)
    db_password=$(openssl rand -hex 16)
    docker run -d --name "$runtime" --network none \
      -e POSTGRES_DB=lume_smoke_test -e POSTGRES_USER=lume -e "POSTGRES_PASSWORD=$db_password" "$image" >/dev/null
    wait_for 'Scanned PostGIS TCP' docker exec "$runtime" pg_isready -h 127.0.0.1 -p 5432 -U lume -d lume_smoke_test
    actual_version=$(docker exec -e "PGPASSWORD=$db_password" "$runtime" psql -h 127.0.0.1 -U lume -d lume_smoke_test -At -v ON_ERROR_STOP=1 -c "SELECT (current_setting('server_version_num')::integer / 10000)::text || '|' || postgis_lib_version()")
    printf 'Actual scanned PostGIS runtime: %s\n' "$actual_version"
    test "$actual_version" = '19|3.7.1'
    docker exec "$runtime" id -u | grep -Fx 65532
    ;;
  redis)
    docker run -d --name "$runtime" --network none "$image" >/dev/null
    wait_for 'Scanned Redis readiness' docker exec "$runtime" redis-cli ping
    docker exec "$runtime" redis-cli INFO server | tr -d '\r' | grep -Eq '^redis_version:8[.]'
    ;;
  web)
    # No external network or backend needed to serve the actual built page.
    docker run -d --name "$runtime" --network none \
      -e HOSTNAME=0.0.0.0 -e PORT=3000 -e NEXTAUTH_URL=http://127.0.0.1:3000 \
      -e "NEXTAUTH_SECRET=$(openssl rand -hex 32)" "$image" >/dev/null
    wait_for 'Standalone web runtime' docker exec "$runtime" node -e '
      fetch("http://127.0.0.1:3000/", {signal: AbortSignal.timeout(3000), redirect: "error"})
        .then(async r => {
          const html = await r.text();
          const correctPage = r.status === 200 && (r.headers.get("content-type") || "").includes("text/html")
            && /<title>Lume Galicia[^<]*<\/title>/.test(html)
            && ["tel:085", "tel:112", "/map?report=true"].every(href => html.includes(`href="${href}"`));
          if (!correctPage) process.exitCode = 1;
        })
        .catch(() => { process.exitCode = 1; })
    '
    ;;
  ml)
    docker run -d --name "$runtime" --network none "$image" >/dev/null
    # No model weights are installed or fetched. A real responding service
    # must explicitly report unavailability rather than claiming inference.
    wait_for 'ML runtime explicit model unavailability' docker exec "$runtime" /venv/bin/python -c '
import json
from urllib.request import urlopen
from urllib.error import HTTPError
try:
    urlopen("http://127.0.0.1:8000/health", timeout=3)
except HTTPError as exc:
    data = json.loads(exc.read())
    assert exc.code == 503 and data["detail"]["error"]["code"] == "MODEL_NOT_LOADED"
else:
    raise SystemExit(1)
'
    ;;
esac
