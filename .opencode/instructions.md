# OpenCode Instructions — Lume Galicia

## Project Context

You are working on **Lume Galicia**, an open-source wildfire monitoring and citizen reporting platform for Galicia, Spain. The platform enables citizens to report wildfire sightings with geolocated photos, provides a public dashboard with real-time fire risk visualization, and integrates satellite fire detection data.

The platform is built for the Spanish Red Cross (Cruz Roja) as a pro-bono initiative. It handles sensitive citizen data and must comply with GDPR.

**Critical context:** This is a privacy-first platform. Every feature, database change, and UI component must consider GDPR implications. The architecture separates user identity from audit events. Photos are automatically anonymized before publication. Never compromise on these privacy guarantees.

## How to Use Skills

This project includes specialized skills in `.opencode/skills/`. Load the relevant skill when working on a specific area:

| Task Area          | Skill to Load                     |
|---------------------|-----------------------------------|
| PHP/API development | `skills/symfony-backend.md`       |
| Frontend/Next.js    | `skills/nextjs-frontend.md`       |
| Privacy/GDPR        | `skills/gdpr-compliance.md`       |
| Infra/DevOps        | `skills/infrastructure.md`        |

When starting a task, load at least the skill matching your primary work area. For cross-cutting concerns (e.g., a feature that touches both API and frontend), load both skills.

## Key Rules

### Absolute Requirements (NEVER violate)
- **Never** commit `.env` files, private keys, API tokens, or any secrets.
- **Never** add a `user_id` column to the `audit_event` table. Use `AuditIdentity` separation.
- **Never** use auto-increment integer primary keys — all entities use UUID v7.
- **Never** skip GDPR considerations — every feature review must include a privacy check.
- **Never** create PHP annotations — use PHP 8 attributes exclusively.
- **Never** add `'use client'` to a component unless it uses hooks, event handlers, or browser APIs.
- **Never** commit without running lint, typecheck, and tests.
- **Never** merge a PR without at least one reviewer approval and CI green.

### Always Required
- **Always** start every PHP file with `declare(strict_types=1);`.
- **Always** use UUID v7 for all entity primary keys.
- **Always** add a circuit breaker when integrating with any new external API.
- **Always** write tests for every new feature (unit, integration, or both).
- **Always** use Doctrine ORM parameterized queries — never raw SQL.
- **Always** strip EXIF metadata from uploaded photos before any processing.
- **Always** follow PSR-12 style and pass PHPStan level 8.
- **Always** use Tailwind CSS classes exclusively for frontend styling.

### Language Policy
- User-facing text (validation messages, email templates, UI): **Spanish**
- Code (class names, method names, variables, comments, logs): **English**
- Database column names and API field names: **English**
- Git commit messages: **English** (conventional commits format)

## Testing Requirements

- The 14 acceptance criteria from Issue #023 define the minimum test coverage bar.
- PHP: PHPUnit with unit tests (mock external services), integration tests (real DB), and functional tests (HTTP).
- TypeScript: Jest + React Testing Library (to be added in a future phase; currently not enforced).
- Before submitting any PR, run `make test` and confirm all tests pass.
- For new features, add tests that cover both happy path and at least two edge cases.

## Code Review Checklist

Before marking a PR as ready for review, verify:
- [ ] All tests pass (`make test`)
- [ ] Linting passes (`make lint`)
- [ ] Static analysis passes (`make phpstan` for PHP, `npm run typecheck` for TS)
- [ ] New code follows the conventions in `AGENTS.md`
- [ ] GDPR compliance verified (see `skills/gdpr-compliance.md` checklist)
- [ ] Database migrations included if schema changed
- [ ] API endpoints have OpenAPI documentation updates
- [ ] Environment variable changes documented in `.env.example`
- [ ] No accidentally committed secrets or local config

## Environment Setup

```bash
# First time setup
cp apps/api/.env.example apps/api/.env.local  # Edit as needed
docker compose up -d                           # Start all services
make install                                   # Install dependencies
make db-setup                                  # Create DB, run migrations, load fixtures

# Daily development
docker compose up -d   # Start services
cd apps/api && php bin/console messenger:consume async -vv  # Queue worker
cd apps/web && npm run dev                                   # Frontend dev server

# Before committing
make lint
make test
make phpstan
```

## External API Credentials

To work with external APIs, you'll need API keys for:
- Google Vision API
- AWS Rekognition (IAM credentials)
- Hive Moderation API
- NASA FIRMS API

These are configured via environment variables (see `AGENTS.md` for the full list). For local development, many features work without external APIs by falling back to local-only processing (the circuit breaker opens and uses the local fallback path). Request credentials from the team lead if needed.
