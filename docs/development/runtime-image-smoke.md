# Runtime image smoke tests (#144 / #145 / #13)

The image build and security scan alone did not prove the API image would
actually start: the container deliberately excludes .env files, and a
production Symfony boot without that file and without explicit runtime
configuration raises a Dotenv PathException (confirmed locally). The
production quality image now disables dotenv and uses explicitly supplied
environment variables; no real environment secret is embedded.

After scanning each real image, the existing Security workflow now starts
that exact local image and fails closed on a failed smoke check:

- API: start pinned PostgreSQL/PostGIS 17/3.5 and Redis 8 on a dedicated
  internal Docker network; generate ephemeral database, app and JWT
  parameters, migrate the empty synthetic DB, and exercise the real
  non-root API container's readiness endpoint. It must report healthy
  database, Redis and limiter, and explicitly not-checked external providers.
- Web: start the actual standalone non-root Next image without network
  access and require an HTTP 200 real rendered landing page.
- ML: start the actual non-root inference image without network; require
  its expected MODEL_NOT_LOADED 503. It is not a real inference/model test.

All containers, network and temporary environment file are cleaned up.
No host ports are published, no real provider or notification is contacted,
no images are pushed and no deployment is performed. The two test service
image manifests are pinned consistently in CI and smoke (official registry
manifests inspected 1 January 2027 for amd64 availability); future updates
must verify compatibility and repeat security checks.

The old standalone manual integration workflow attempted obsolete PHP and
Python dependencies and ignored some setup failures. Its exact previous
definition is archived as a disabled reference under legacy-ci. The current
CI workflow already supports workflow_dispatch and runs stricter integration,
functional, browser and static checks; Security Scan also supports manual
execution. No required test is removed by archiving the obsolete duplicate.

Local production Symfony boot red/green and script/YAML validation are
available. The actual container smoke has not been executed until a real
GitHub Actions run confirms it; image configuration is not production
deployment certification.

Local preflight also checked all three shell branches using a mocked Docker
CLI solely to validate control flow, no published host ports, cleanup, and
nonzero exit on migration/readiness failure. This does not substitute for
the actual Docker execution in GitHub CI.

## First actual CI run: two probe regressions

The first real image scan passed for all three images. The subsequent API
smoke failed at migration immediately after reporting PostGIS ready (connection
refused over TCP). The official PostgreSQL container initializes a temporary
socket-only server before the final listener; `pg_isready` without `-h` can
report that temporary instance. The smoke now checks `postgres:5432` on the
isolated Docker network, and host CI services check TCP readiness too. The
actual migration/readiness checks remain mandatory; no sleeps or retries of
failed migrations are used to hide errors.

The web container was running, but the readiness predicate incorrectly
expected the contiguous raw HTML string `LumeGalicia`. The actual standalone
HTTP response has a naturally styled split brand and the document title.
The predicate now requires HTTP 200, HTML content, the actual title and
both emergency-number links plus the report entry point. An error document
with the correct title alone fails.

Regression: both mocked-CLI probe cases failed before the change and pass
after it, including rejection of the 200 error document. The corrected web
predicate also passed against the actual locally built standalone server.
Official [Postgres Docker entrypoint documentation](https://github.com/docker-library/docs/blob/master/postgres/README.md)
documents the socket-only initialization stage. The CI runner still must
verify the exact Docker images and actual API migration over the network;
local socket creation is unavailable in this sandbox. No security controls
or deployment boundaries were changed.
