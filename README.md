# Lume Galicia — Plataforma de monitorización de incendios forestais

[![CI](https://github.com/lume-galicia/lumes_galicia/actions/workflows/ci.yml/badge.svg)](https://github.com/lume-galicia/lumes_galicia/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777bb4.svg)](https://php.net)
[![Node 20](https://img.shields.io/badge/Node-20-339933.svg)](https://nodejs.org)
[![PostgreSQL 16](https://img.shields.io/badge/PostgreSQL-16-336791.svg)](https://postgresql.org)

**Lume Galicia** é unha plataforma de código aberto para a monitorización de incendios forestais e a participación cidadá na Comunidade Autónoma de Galicia. Permite á cidadanía reportar avistamentos de lumes con fotos xeolocalizadas, ofrece un panel público con visualización en tempo real do risco de incendios mediante MapLibre, e integra datos de detección satelital de NASA FIRMS.

O obxectivo principal é **complementar** —non substituír— o sistema de emerxencias 112, priorizando a privacidade desde o deseño mediante a anonimización automática de imaxes e o tratamento de datos conforme ao Regulamento Xeral de Protección de Datos (GDPR).

Desenvolvido para Cruz Roja Española (Capítulo Galego) como iniciativa pro-bono.

## Inicio rápido

```bash
# Clonar o repositorio
git clone https://github.com/lume-galicia/lumes_galicia.git
cd lumes_galicia

# Iniciar o entorno de desenvolvemento (require Docker e Docker Compose)
docker compose up -d

# Instalar dependencias
make install

# Crear a base de datos e cargar datos de exemplo
make db-setup

# Abrir a aplicación
# Frontend: http://localhost:3000
# API: http://localhost:8080/api
# Adminer (DB): http://localhost:8082
```

## Documentación

A documentación completa do proxecto atópase no directorio [`docs/`](docs/README.md):

- [Arquitectura do sistema](docs/architecture/README.md)
- [Decisiones Arquitectónicas (ADRs)](docs/adr/)
- [Especificación da API](docs/api/openapi.yaml)
- [Guía de contribución](docs/CONTRIBUTING.md)
- [Guía para axentes de IA](AGENTS.md)

## Arquitectura

```
┌───────────────────────────────────────────────────┐
│                   CloudFront CDN                    │
└─────────────┬──────────────────────┬───────────────┘
              │                      │
    ┌─────────▼────────┐   ┌────────▼─────────┐
    │  Next.js (ECS)   │   │  Symfony API     │
    │  Frontend Web    │   │  (ECS Fargate)   │
    └──────────────────┘   └──────┬───────────┘
                                  │
              ┌───────────────────┼───────────────────┐
              │                   │                   │
    ┌─────────▼────────┐ ┌───────▼───────┐ ┌─────────▼────────┐
    │  PostgreSQL 16   │ │   Redis 7     │ │    S3 Buckets    │
    │  + PostGIS 3.4   │ │  Cache/Queue  │ │  (Images/Assets) │
    └──────────────────┘ └───────────────┘ └──────────────────┘
              │
    ┌─────────▼──────────────────────────┐
    │  Symfony Messenger Workers (ECS)    │
    │  ┌──────────┐ ┌──────┐ ┌────────┐  │
    │  │ Vision AI│ │Moder.│ │Firms   │  │
    │  │ Processor│ │Worker│ │Poller  │  │
    │  └──────────┘ └──────┘ └────────┘  │
    └────────────────────────────────────┘
```

## Estrutura do monorepo

| Directorio    | Descrición                                          |
|---------------|-----------------------------------------------------|
| `apps/api/`   | Backend Symfony 7 (API REST + traballadores de cola) |
| `apps/web/`   | Frontend Next.js 14 con MapLibre                     |
| `packages/`   | Paquetes compartidos TypeScript (tipos, UI)          |
| `infra/`      | Docker Compose e Terraform (staging/produción)       |
| `docs/`       | Documentación, ADRs, especificación OpenAPI          |
| `.github/`    | GitHub Actions (CI/CD) e templates                   |
| `.opencode/`  | Skills e instrucións para asistentes de IA           |

## Stack tecnolóxico

| Capa          | Tecnoloxía                                    |
|---------------|-----------------------------------------------|
| Backend       | Symfony 7.x / PHP 8.3                         |
| Frontend      | Next.js 14 / TypeScript 5.x / Tailwind CSS    |
| Base de datos | PostgreSQL 16 + PostGIS 3.4                   |
| Caché/Colas   | Redis 7 + Symfony Messenger                   |
| Infraestrutura| AWS (ECS Fargate, RDS, ElastiCache, S3)       |
| CI/CD         | GitHub Actions                                |
| IaC           | Terraform 1.x                                 |

## Equipo

Lume Galicia é mantido por un equipo de voluntariado técnico. Contacto e coordinación a través de GitHub Issues e Discussions neste repositorio.

## Licenza

Este proxecto está licenciado baixo a [Licenza MIT](LICENSE).

Copyright (c) 2024 Lume Galicia Contributors.
