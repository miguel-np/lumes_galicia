# Infrastructure Skill — Lume Galicia

## Context

Infrastructure is managed under `infra/` using **Docker Compose** for local development and **Terraform 1.x** for AWS staging/production environments. The platform runs on **ECS Fargate** (serverless containers), **RDS PostgreSQL 16 with PostGIS**, **ElastiCache Redis 7**, and **S3** for image storage.

---

## Docker Conventions

### Multi-Stage Builds

Every Dockerfile must use multi-stage builds to keep production images small and secure:

```dockerfile
# apps/api/Dockerfile

# Stage 1: Build PHP dependencies
FROM php:8.3-fpm-alpine AS builder
RUN apk add --no-cache postgresql-dev libzip-dev
RUN docker-php-ext-install pdo_pgsql zip opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --optimize-autoloader

# Stage 2: Production image
FROM php:8.3-fpm-alpine
RUN apk add --no-cache postgresql-dev libzip-dev \
    && docker-php-ext-install pdo_pgsql zip opcache \
    && apk del postgresql-dev libzip-dev
RUN addgroup -g 1000 app && adduser -D -u 1000 -G app app
WORKDIR /app
COPY --from=builder /app/vendor ./vendor
COPY . .
RUN php bin/console cache:warmup
USER app
```

### Non-Root Users

All containers must run as a **non-root user** (UID 1000). Never use `USER root` in production stages.

### Health Checks

Every service in `docker-compose.yml` must define a health check:

```yaml
services:
  php:
    image: lume-galicia/api:latest
    healthcheck:
      test: ["CMD", "php", "bin/console", "about"]
      interval: 30s
      timeout: 5s
      retries: 3
      start_period: 15s

  database:
    image: postgis/postgis:16-3.4
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U lume -d lume_galicia"]
      interval: 10s
      timeout: 5s
      retries: 5
```

### Docker Compose File Structure

`infra/docker/compose.yml` is the canonical local dev environment. It must include:
- `php` — Symfony API (port 8080)
- `node` — Next.js dev server (port 3000)
- `database` — PostgreSQL 16 + PostGIS 3.4 (port 5433)
- `redis` — Redis 7 (port 6380)
- `adminer` — Database browser (port 8082, dev only)

All services on non-standard ports locally to avoid conflicts.

---

## Terraform Conventions

### Module Structure

```
infra/terraform/
├── modules/
│   ├── ecs-service/        # Reusable ECS Fargate service module
│   │   ├── main.tf
│   │   ├── variables.tf
│   │   └── outputs.tf
│   ├── rds-postgis/        # RDS PostgreSQL with PostGIS
│   │   ├── main.tf
│   │   ├── variables.tf
│   │   └── outputs.tf
│   └── elasticache/        # ElastiCache Redis
│       ├── main.tf
│       ├── variables.tf
│       └── outputs.tf
├── environments/
│   ├── staging/
│   │   ├── main.tf
│   │   ├── variables.tf
│   │   ├── terraform.tfvars.example
│   │   └── backend.tf
│   └── production/
│       ├── main.tf
│       ├── variables.tf
│       ├── terraform.tfvars.example
│       └── backend.tf
└── global/
    ├── main.tf             # IAM, S3 (global resources)
    ├── variables.tf
    └── outputs.tf
```

### State Management

- Use **S3 backend** with DynamoDB locking.
- Separate state per environment (`staging` / `production`).
- Backend config in `backend.tf`, not passed via CLI.

```hcl
terraform {
  backend "s3" {
    bucket         = "lume-galicia-terraform-state"
    key            = "staging/terraform.tfstate"
    region         = "eu-west-1"
    dynamodb_table = "lume-galicia-terraform-locks"
    encrypt        = true
  }
}
```

### Variable Naming

```hcl
# variables.tf — follow snake_case, use descriptions
variable "ecs_task_cpu" {
  description = "CPU units for the Fargate task (256, 512, 1024, 2048, 4096)"
  type        = number
  default     = 512
}

variable "app_image_tag" {
  description = "Docker image tag to deploy"
  type        = string
}

variable "database_name" {
  description = "RDS database name"
  type        = string
  default     = "lume_galicia"
}
```

Rules:
- `snake_case` for all Terraform identifiers.
- Every variable must have a `description` and `type`.
- Provide sensible `default` values where possible.
- Use `terraform.tfvars.example` (checked in) to document required variables.
- Never commit `terraform.tfvars` (git-ignored).

### Resources Naming Convention

```hcl
# Pattern: {project}-{env}-{resource-type}-{name}
resource "aws_ecs_service" "api" {
  name = "lume-galicia-staging-api"
  # ...
}
```

---

## ECS Deployment Patterns

### Task Definition

- Fargate launch type (not EC2).
- Separate task definitions for API, Web, and Worker services.
- CPU/Memory: start small (512/1024), scale with autoscaling.

### Service Connect

Use ECS Service Connect for inter-service communication (not service discovery):
- API connects to RDS via security groups (same VPC).
- API connects to ElastiCache via security groups.
- Web connects to API via internal ALB.

### CI/CD Pipeline Flow

```
Git Push
  → GitHub Actions (lint + test + security scan)
  → Docker Build + Push to ECR
  → Terraform Apply (update task definition + ECS service)
  → ECS Rolling Deploy (min 100% healthy, max 200%)
  → Health Check Validation
  → Rollback on Failure (via ECS deployment circuit breaker)
```

### Auto Scaling

- **API:** Target tracking on CPU (60%) and request count per target (1000).
- **Workers:** Queue depth-based scaling (e.g., scale up when >100 messages pending).
- **Web:** Target tracking on CPU (70%).
- Min 1, Max 10 in staging; Min 2, Max 20 in production.

---

## S3 Bucket Strategy

```hcl
# Raw uploads — private, 72-hour TTL
resource "aws_s3_bucket" "raw_photos" {
  bucket = "lume-galicia-${var.environment}-raw-photos"
}

resource "aws_s3_bucket_lifecycle_configuration" "raw_photos" {
  bucket = aws_s3_bucket.raw_photos.id
  rule {
    id     = "expire-raw-photos"
    status = "Enabled"
    expiration { days = 3 }
  }
}

# Processed photos — public, 30-day TTL
resource "aws_s3_bucket" "processed_photos" {
  bucket = "lume-galicia-${var.environment}-processed-photos"
}

# Static assets — CDN-backed, no TTL
resource "aws_s3_bucket" "assets" {
  bucket = "lume-galicia-${var.environment}-assets"
}
```

---

## Common Pitfalls to Avoid

- Do NOT hardcode AWS region — use variable with `eu-west-1` default.
- Do NOT expose RDS publicly — private subnet with bastion for emergencies.
- Do NOT store Terraform state locally — always use S3 backend.
- Do NOT commit `.tfvars` files — use `.example` files instead.
- Do NOT skip `terraform fmt` before committing (run `make tf-fmt`).
- Do NOT forget to encrypt RDS and S3 by default.
- Do NOT use `latest` tags in production — pin to Git SHA or semver.
- Do NOT allow 0.0.0.0/0 in security groups — restrict to necessary CIDRs only.
