# Quality-only development baseline

The current phase is local development and CI on synthetic data. No workflow in this phase publishes, deploys or provisions services.

- PHP 8.6 in CI/runtime; minimum PHP 8.4. Mandatory PHP CS Fixer runs on supported PHP 8.5 until upstream supports 8.6. Symfony 7.4 LTS, Composer lock and PHPStan level 8 with Doctrine/PHPUnit support.
- Node.js 26 LTS (26.15.1+), Next.js 16, React 19, Leaflet 1.9 / React Leaflet 5. npm workspace lock is at the repository root. Vitest replaces vulnerable Jest transitive dependencies; the existing component test assertions are retained.
- PostgreSQL 17 / PostGIS 3.5 and Redis 8 are isolated CI services. Tests must use a loopback `_test` database with synthetic data. The browser suite uses the locally built Next.js server and API.
- The security workflow audits dependency locks and scans local runtime images without uploading or deploying them. Production ECS/VPS images and infrastructure remain outside the current phase; they need separate validation before publication. No model weights or actual inference quality are certified by the ML image scan.
- `packages/ml-models/requirements.txt` is a hash-locked serving environment generated from `requirements.in`. Optional training/downloading tooling is separate and must receive its own reviewed lock before use.
- Backup restore, TLS, alerting against real services and CI deployment remain deferred. No lowering of checks, no unreviewed exclusions, and no integration unless Quality Gate and Security Gate succeed on the current PR head and verification is repeated on main.

Pillow was replaced by OpenCV headless because the latest available Pillow 13.0.0 was affected by unpatched GHSA-rr9w-vmjp-9cg9. Python 3.14.11 runtime lock and synthetic decoding/shape/channel tests verify the local dependency change; model accuracy remains unverified. Local image scans now use minimal pinned Alpine PHP/Node and a pinned public Wolfi base with explicitly versioned Python 3.14.11, without deployment. Actual CI image scanning must confirm the new artifacts. No vulnerability exception has been added.

Deployment definitions are archived unchanged outside `.github/workflows` for this phase, avoiding unrelated invalid workflow checks. No deployment job ran; the quality and security workflows remain executable and fail closed. Anonymization cannot currently attest all identifying content, so submissions retain the private original and do not publish an image without a positive safety attestation. This is a conservative temporary guard, not a complete anonymization certification.

JWT authentication uses Lexik 3.2 and Gesdinet 2.3.1 (Symfony 7.4-compatible). The existing `/api/auth/refresh` route is explicitly configured as the refresh authenticator check path; integration tests cover login, successful refresh, access with a refreshed token and invalid-token rejection. Container lint covers dev, test and prod environment configuration using synthetic values only; this does not execute deployment.
