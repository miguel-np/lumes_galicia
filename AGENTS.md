# AGENTS.md — Lume Galicia

## Project Overview

**Lume Galicia** (Galician for "Galician Fire") is an open-source wildfire monitoring and citizen reporting platform for the autonomous community of Galicia, Spain. The platform enables citizens to report wildfire sightings with geolocated photos, provides a public dashboard with real-time fire risk visualization via Leaflet + react-leaflet, and integrates satellite fire detection data from NASA FIRMS. A core design goal is to complement — not replace — the emergency 112 system while prioritizing privacy by design through automated image anonymization and GDPR-compliant data handling.

The platform is being built for the Spanish Chapter of the Red Cross (Cruz Roja) as a pro-bono initiative.

## Tech Stack

| Layer       | Technology                              |
|-------------|-----------------------------------------|
| Backend     | Symfony 7.x / PHP 8.5                   |
| Frontend    | Next.js 16 / TypeScript 5.x / Tailwind CSS |
| Database    | PostgreSQL 16 + PostGIS 3.4             |
| Cache/Queue | Redis 7 + Symfony Messenger             |
| Infra       | AWS (ECS Fargate, RDS, ElastiCache, S3) |
| CI/CD       | GitHub Actions                          |
| IaC         | Terraform 1.x                           |

**Key PHP Packages:** Doctrine ORM, API Platform, LexikJWTAuthenticationBundle, Flysystem (S3 adapter), Symfony Messenger, Google Cloud Vision, AWS SDK for PHP (Rekognition).

**Key Node Packages:** Next.js, NextAuth.js, Leaflet + react-leaflet, Zod, React Hook Form, date-fns.

## Repository Structure

```
lumes_galicia/
├── apps/
│   ├── api/          # Symfony 7 backend (REST API + Messenger workers)
│   └── web/          # Next.js 16 frontend
├── packages/
│   ├── types/        # Shared TypeScript type definitions
│   └── ui/           # Shared React UI component library (future)
├── infra/
│   ├── docker/       # Docker Compose files for local development
│   └── terraform/    # IaC: environments/staging, environments/production, modules/
├── docs/
│   ├── adr/          # Architecture Decision Records
│   ├── api/          # OpenAPI specification
│   └── architecture/ # Architecture diagrams and decisions
├── .github/
│   ├── workflows/    # CI/CD pipeline definitions
│   └── ISSUE_TEMPLATE/
└── .opencode/
    ├── instructions.md
    └── skills/       # Domain-specific AI assistant skills
```

## Development Commands

### Root

```bash
# Install all dependencies (PHP + JS)
make install

# Start all services (API, web, PostgreSQL, Redis)
docker compose up -d      # or: make up

# Run all tests
make test

# Run all linters
make lint
```

### Backend (apps/api/)

```bash
composer install                    # Install PHP dependencies
php bin/console doctrine:database:create   # Create dev database
php bin/console doctrine:migrations:migrate # Run migrations
php bin/console doctrine:fixtures:load     # Load test fixtures
php bin/console messenger:consume scoring_high_priority scoring_standard post_publication_watcher   # Start queue worker
php bin/phpunit                    # Run PHP test suite
vendor/bin/php-cs-fixer fix --dry-run    # Check code style
vendor/bin/phpstan analyse --level=8      # Static analysis
php bin/console cache:clear        # Clear Symfony cache
php bin/console debug:router       # List all routes
```

### Frontend (apps/web/)

```bash
npm ci                     # Install dependencies (clean)
npm run dev                # Start Next.js dev server (port 3000)
npm run build              # Production build
npm run lint               # ESLint
npm run typecheck          # TypeScript type checking
npm run test               # Jest + RTL (when available)
```

### Infrastructure (infra/)

```bash
docker compose up -d       # Start local dev environment
docker compose down        # Stop containers
docker compose logs -f     # Tail logs

cd infra/terraform
terraform init             # Initialize Terraform
terraform plan             # Show planned changes
terraform apply            # Apply infrastructure changes
```

## Code Conventions

### PHP

- **Strict types:** Every PHP file must declare `declare(strict_types=1);`
- **ORM:** Doctrine ORM with PHP 8 attributes (NOT annotations). Use `#[Entity]`, `#[Column]`, etc.
- **Framework:** Follow Symfony 7.x best practices. Constructor injection (autowiring), no service locator.
- **Static analysis:** PHPStan level 8 — zero exceptions. All code must pass level 8.
- **Code style:** PSR-12 via PHP CS Fixer. Configured in `apps/api/.php-cs-fixer.dist.php`.
- **Language policy:**
  - User-facing strings (validation messages, email templates): **Spanish**
  - Code (class names, method names, variable names, comments, logs): **English**
  - Database column names and API field names: **English**
- **Architecture:**
  - Doctrine entities under `src/Entity/`
  - Repositories under `src/Repository/`
  - Service classes under `src/Service/` (stateless, use interfaces)
  - Controllers under `src/Controller/` (thin, delegate to services)
  - DTOs under `src/Dto/` for API input/output
  - Event subscribers under `src/EventSubscriber/`
  - Message handlers under `src/MessageHandler/`
- **Validation:** Symfony Validator constraints on entities and DTOs. Custom validators in `src/Validator/`.
- **Serialization:** API Platform with serializer groups. Normalizers in `src/Serializer/`.
- **UUIDs:** All primary keys use UUID v7 (`symfony/uid`). Do NOT use auto-increment integers.
- **Enums:** Use PHP 8.5 native enums for fixed value sets (e.g., `ReportStatus`, `RiskLevel`). Backed enums (string) for storage.

### TypeScript / React

- **Framework:** Next.js 16 App Router. File-based routing under `apps/web/src/app/`.
- **Component model:** Server Components by default. Add `'use client'` directive ONLY when using hooks, event handlers, or browser APIs.
- **TypeScript:** Strict mode enabled. No `any` unless there is a documented, unavoidable reason. Use branded types for IDs where helpful.
- **Naming:**
  - Components: `PascalCase` (e.g., `FireMap.tsx`, `ReportCard.tsx`)
  - Hooks: `use` prefix (e.g., `useAuth`, `useMapViewport`)
  - Utilities: `camelCase` (e.g., `formatDistance`, `parseCoordinates`)
- **Styling:** Tailwind CSS exclusively. No CSS modules, no styled-components. Use Tailwind utility classes. Custom theme in `tailwind.config.ts`.
- **State management:** Server Components + URL search params for server state. React Context for client-side global state (auth, map viewport). No Redux — too heavy for this app.
- **Forms:** React Hook Form + Zod for validation.
- **API calls:** Centralized fetch wrapper in `apps/web/src/lib/api.ts`. Handle loading, error, and empty states consistently.
- **Maps:** Leaflet + react-leaflet. Wrap in a client component. Free tile sources (OpenStreetMap, Esri satellite, OpenTopoMap).

### Testing

- **PHPUnit:** Tests under `tests/` mirroring `src/` structure.
  - `tests/Unit/` — isolated unit tests, mock external services.
  - `tests/Integration/` — test with real database (test container or SQLite in-memory for speed).
  - `tests/Functional/` — HTTP tests via `Symfony\Bundle\FrameworkBundle\Test\WebTestCase`.
- **Coverage target:** The 14 acceptance criteria from Issue #023 must be fully covered.
- **Frontend tests:** Jest + React Testing Library (planned for future phase, not in initial MVP).
- **Test naming:** `testItDoesSomethingWhenCondition()` or `test_method_scenario()` — follow existing convention.

### Git

- **Commits:** [Conventional Commits](https://www.conventionalcommits.org/).
  - `feat:` — new feature
  - `fix:` — bug fix
  - `docs:` — documentation only
  - `refactor:` — code change that neither fixes a bug nor adds a feature
  - `test:` — adding or updating tests
  - `chore:` — build process, tooling, dependencies
  - `ci:` — CI/CD changes
- **Branch naming:** `feature/description`, `fix/description`, `docs/description`
- **PRs:** Require CI green + at least 1 reviewer approval. Squash-merge preferred.
- **No secrets:** Never commit `.env` files, private keys, or API tokens. Use `.env.example` with placeholder values.

## Architecture Principles

1. **Circuit breaker on all external APIs:** If any external service (Google Vision, AWS Rekognition, Hive, NASA FIRMS) exceeds a 30% error rate in a 60-second window, the circuit opens and the system falls back to local-only processing or cached data. Implemented via `symfony/circuit-breaker` bundle.
2. **GDPR by design:** Identity separation in audit logs via `AuditIdentity` (pseudonymous) — never log raw `user_id` in `AuditEvent` tables.
3. **PostGIS from day 1:** All spatial queries (proximity, risk zones, clustering) use PostGIS geometry types. No string-based lat/lng concatenation.
4. **Stateless API:** No PHP sessions. Authentication via JWT (LexikJWTAuthenticationBundle). Each request is self-contained.
5. **Image anonymization before publication:** Citizen-submitted photos remain private until a verified public derivative exists. The deferred S3 configuration expires current originals after three days and expires noncurrent versions separately. S3 lifecycle runs asynchronously.
6. **Queue prioritization:** Symfony Messenger transport with priority routing:
   - `high` — urgent fire reports (human review needed within minutes)
   - `normal` — standard citizen reports
   - `low` — post-publication monitoring, analytics

## Key Entities

| Entity                | Description                                          |
|-----------------------|------------------------------------------------------|
| `CitizenReport`       | A wildfire report submitted by a citizen             |
| `User`                | Registered user (citizen, moderator, admin)          |
| `ModerationQueue`     | Reports pending human moderation                     |
| `AuditEvent`          | Pseudonymized audit log entry                        |
| `AuditIdentity`       | Separated identity table for GDPR compliance         |
| `UserReputation`      | Trust score per user (0.0-1.0) based on report accuracy |
| `MunicipalityRisk`    | Daily fire risk index per Galician municipality      |
| `FirmsDetection`      | Satellite fire detection from NASA FIRMS API         |

## Risk Mitigations (from Security Analysis)

The platform's threat model identifies 14 attack vectors. Each has a documented mitigation:

| ID   | Risk                               | Mitigation                                                                 |
|------|------------------------------------|----------------------------------------------------------------------------|
| R-1  | Fake/spam reports                  | User reputation scoring + manual moderation queue + rate limiting          |
| R-2  | Malicious image upload             | Server-side validation, file type checks, ClamAV scanning, 10MB limit      |
| R-3  | SQL injection                      | Doctrine ORM parameterized queries exclusively; no raw SQL                 |
| R-4  | XSS in user reports                | Output encoding via Twig auto-escaping; React's built-in XSS protection    |
| R-5  | JWT token compromise               | Short-lived access tokens (15 min) + refresh tokens + rotation on use      |
| R-6  | CSRF on state-changing endpoints   | API-only architecture with `Authorization` header; no cookies              |
| R-7  | Rate limiting bypass               | Symfony RateLimiter on all public endpoints; per-IP and per-user limits    |
| R-8  | Enumeration attacks                | UUID v7 keys (non-sequential); generic error messages on auth failures     |
| R-9  | Denial of service (file upload)    | Image processing in async queue; 10MB max upload; local model fallback     |
| R-10 | Privilege escalation               | Symfony Voters for fine-grained authorization; role hierarchy              |
| R-11 | Data leakage via API               | Serializer groups restrict exposed fields; no mass assignment              |
| R-12 | Infrastructure credential exposure | AWS IAM roles (not access keys); secrets in GitHub Secrets / SSM Parameter Store |
| R-13 | Third-party API data leakage       | Circuit breaker limits exposure; images re-encoded strip EXIF before send  |
| R-14 | GPS spoofing                       | Cross-reference with EXIF data + network-derived location (coarse)         |

## External APIs

| API               | Purpose                                    | Auth      | Circuit Breaker |
|-------------------|--------------------------------------------|-----------|-----------------|
| Google Vision     | SafeSearch (explicit content) + label detection | API key   | Yes             |
| AWS Rekognition   | Face blurring, content moderation          | IAM role  | Yes             |
| Hive Moderation   | NSFW/inappropriate content detection       | API key   | Yes             |
| NASA FIRMS        | Satellite fire detection and hotspot data  | API key   | Yes             |
| INE / IGN         | Municipality boundaries and census data    | None      | No (cached)     |
| MeteoGalicia      | Weather data (wind, temperature, humidity) | API key   | Yes             |

## Environment Variables

See `.env.example` in each app directory. Key variables:

- `APP_ENV` — `dev`, `staging`, `production`
- `DATABASE_URL` — PostgreSQL DSN with PostGIS schema
- `REDIS_URL` — Redis DSN
- `JWT_PASSPHRASE` — Private key passphrase
- `S3_*` — AWS S3 bucket configuration
- `GOOGLE_VISION_API_KEY`
- `NASA_FIRMS_API_KEY`
- `HIVE_API_KEY`
- `METEOGALICIA_API_KEY`

**Never commit real values.** Use `.env.local` (git-ignored) for local overrides.
