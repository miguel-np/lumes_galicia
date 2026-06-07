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

## Estado do proxecto

| Fase | Milestone | Estado |
|------|-----------|--------|
| M1-M2 | [Fundación][m1] — NASA FIRMS, PostGIS, mapa MapLibre, CI/CD | 🚧 En progreso |
| M2-M3 | [MVP][m2] — Alertas push, geofencing, IRDI, EFFIS, app móbil | 📋 Planificado |
| M3-M4 | [Lanzamento][m3] — Galego, tendas, SEO, restricións queimas | 📋 Planificado |
| M4-M6 | [Comunidade e IA][m4] — Reportes cidadáns, validación IA, moderación | 📋 Planificado |
| M6-M12 | [Crecemento][m5] — Premium, dashboard concellos, API pública | 📋 Planificado |
| M12+ | [Expansión][m6] — Asturias, Cantabria, Portugal | 💡 Futuro |

[m1]: https://github.com/miguel-np/lumes_galicia/milestone/1
[m2]: https://github.com/miguel-np/lumes_galicia/milestone/2
[m3]: https://github.com/miguel-np/lumes_galicia/milestone/3
[m4]: https://github.com/miguel-np/lumes_galicia/milestone/4
[m5]: https://github.com/miguel-np/lumes_galicia/milestone/5
[m6]: https://github.com/miguel-np/lumes_galicia/milestone/6

### KPIs obxectivo

| Métrica | M3 | M6 | M12 |
|---------|----|----|-----|
| Usuarios activos/mes | 500 | 2.000 | 8.000 |
| App installs | 200 | 1.500 | 6.000 |
| Reportes cidadáns validados | — | 50 | 500 |
| Clientes B2G (concellos) | 0 | 0–1 | 3–5 |
| Ingresos mensuais | 0 € | 100 € | 1.000 €+ |

## Documentación

A documentación completa do proxecto atópase no directorio [`docs/`](docs/README.md):

- [Arquitectura do sistema](docs/arquitectura.md)
- [Decisiones Arquitectónicas (ADRs)](docs/adr/)
- [Especificación da API](docs/api/openapi.yaml)
- [Guía de contribución](docs/contributing.md)
- [Guía para axentes de IA](AGENTS.md)
- [Runbooks operativos](docs/runbooks/)
- [Estimación de custos](docs/estimacion-costes.md)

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
