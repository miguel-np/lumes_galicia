# Quality-only development baseline

The current phase is local development and CI on synthetic data. No workflow in this phase publishes, deploys or provisions services.

- PHP 8.5 in CI; minimum PHP 8.4. Symfony 7.4 LTS, Composer lock and PHPStan level 8 with Doctrine/PHPUnit support.
- Node.js 24 LTS (24.15+), Next.js 16, React 19, Leaflet 1.9 / React Leaflet 5. npm workspace lock is at the repository root. Vitest replaces vulnerable Jest transitive dependencies; the existing component test assertions are retained.
- PostgreSQL 17 / PostGIS 3.5 and Redis 8 are isolated CI services. Tests must use a loopback `_test` database with synthetic data. The browser suite uses the locally built Next.js server and API.
- The security workflow audits dependency locks and scans local runtime images without uploading or deploying them. Production ECS/VPS images and infrastructure remain outside the current phase; they need separate validation before publication. No model weights or actual inference quality are certified by the ML image scan.
- `packages/ml-models/requirements.txt` is a hash-locked serving environment generated from `requirements.in`. Optional training/downloading tooling is separate and must receive its own reviewed lock before use.
- Backup restore, TLS, alerting against real services and CI deployment remain deferred. No lowering of checks, no unreviewed exclusions, and no integration unless Quality Gate and Security Gate succeed on the current PR head and verification is repeated on main.

Known blocker: the latest available Pillow 13.0.0 is affected by GHSA-rr9w-vmjp-9cg9 (OSV reports all releases through 13.0.0 affected). The Python audit remains failing until a safe version or reviewed alternative is validated. No exception has been added.
