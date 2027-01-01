# Lume Galicia — Plataforma de monitorización de incendios forestais

[![CI](https://github.com/miguel-np/lumes_galicia/actions/workflows/ci.yml/badge.svg)](https://github.com/miguel-np/lumes_galicia/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 8.6](https://img.shields.io/badge/PHP-8.6-777bb4.svg)](https://php.net)
[![Node 26 LTS](https://img.shields.io/badge/Node-26_LTS-339933.svg)](https://nodejs.org)
[![PostgreSQL 19](https://img.shields.io/badge/PostgreSQL-19-336791.svg)](https://postgresql.org)

**Lume Galicia** é un proxecto de información sobre incendios forestais en Galicia. O obxectivo principal é ofrecer datos actuais e históricos de fontes oficiais verificables, con análises propias transparentes, útiles aínda que non exista ningún aviso cidadán.

Un parte oficial dun incendio, unha detección térmica por satélite e un aviso cidadán son tres tipos de evidencia distintos. A aplicación non os transforma en confirmacións equivalentes. A fonte, a data, a cobertura e a precisión da localización deben acompañar os datos; a falta de información non implica ausencia de lume.

**Estado actual:** o backend de deteccións FIRMS almacenadas e o fluxo de avisos cidadáns con moderación humana teñen probas locais e CI. A lectura explícita, conservación local e API de histórico do IGE tamén están implementadas: verificáronse as seleccións 2001–2025 nun entorno desechable, e as comparativas anuais de Galicia e provincias. Non existe aínda unha interface histórica pública nin unha base permanente; 2026 non está dispoñible. A incorporación de partes oficiais actuais e a capa de deteccións satelitais seguen pendentes, non son datos en directo xa integrados. O IRDI municipal permanece non dispoñible mentres non exista unha fonte verificable.

A plataforma **non substitúe** os servizos de emerxencias: 085 para avisos de incendios forestais e 112 para emerxencias. Enviar aquí un aviso non contacta con eses servizos. As fotografías dos avisos permanecen privadas cando non existe unha copia anonimizada acreditada. O uso de datos públicos non supón aval institucional nin certificación de cumprimento legal.

## Inicio rápido

Consulta a [guía de calidade local e CI](docs/development/local-quality.md), que utiliza os runtimes e os contratos de proba actuais, sen despregamento nin credenciais reais. O fluxo Docker Compose de desenvolvemento está documentado nesa guía; o despregamento histórico non está certificado. As imaxes de CI son para validación local, non para produción.

## Estado do proxecto

Prioridade actual (01/01/2027):

1. [#176](https://github.com/miguel-np/lumes_galicia/issues/176), partes actuais de incendios confirmados por fontes oficiais.
2. [#177](https://github.com/miguel-np/lumes_galicia/issues/177), histórico estatístico oficial e comparativas territoriais reproducibles.
3. Capas de evidencia satelital, risco oficial e áreas queimadas diferenciadas; consultar o [catálogo de fontes e criterios de verificación](docs/development/official-data-sources.md).
4. Avisos cidadáns como información adicional; IA, alertas avanzadas, subscricións e despregamento máis adiante.

A calidade e seguridade dos datos son criterios de aceptación: non se reduce ningún control CI por este cambio de enfoque. Os seguintes fitos/KPIs pertencen á planificación anterior e non acreditan resultados actuais.

| Fase | Milestone | Estado |
|------|-----------|--------|
| M1-M2 | [Fundación][m1] — NASA FIRMS, PostGIS, mapa Leaflet, CI/CD | 🚧 En progreso |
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
- [Fontes oficiais, procedencia e límites](docs/development/official-data-sources.md)
- [Guía de contribución](docs/contributing.md)
- [Guía para axentes de IA](AGENTS.md)
- [Runbooks operativos](docs/runbooks/)

## Arquitectura

O seguinte diagrama corresponde á proposta histórica de despregamento (non validada nin activa neste alcance). A arquitectura de calidade actual usa servizos locais e imaxes de proba.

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
    │  PostgreSQL 19   │ │   Redis 8     │ │    S3 Buckets    │
    │  + PostGIS 3.7.1   │ │  Cache/Queue  │ │  (Images/Assets) │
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
| `apps/web/`   | Frontend Next.js 16 con Leaflet                     |
| `packages/`   | Paquetes compartidos TypeScript (tipos, UI)          |
| `infra/`      | Docker Compose e Terraform (staging/produción)       |
| `docs/`       | Documentación, ADRs, especificación OpenAPI          |
| `.github/`    | GitHub Actions (calidade e seguridade; despregamento adiado)                   |
| `.opencode/`  | Skills e instrucións para asistentes de IA           |

## Stack tecnolóxico

| Capa          | Tecnoloxía                                    |
|---------------|-----------------------------------------------|
| Backend       | Symfony 7.4 LTS / PHP 8.6                         |
| Frontend      | Node.js 26 LTS / Next.js 16 / TypeScript 6.0.3 / Tailwind CSS 3.4 |
| Base de datos | PostgreSQL 19 + PostGIS 3.7.1                   |
| Caché/Colas   | Redis 8 + Symfony Messenger                   |
| Infraestrutura| AWS (proposta histórica, non activa)       |
| ML local      | Python 3.14.11 / ONNX Runtime (sen modelo real certificado) |
| CI de calidade | GitHub Actions / Vitest / Playwright / PHPUnit |
| IaC           | Terraform 1.x                                 |

## Equipo

Lume Galicia é mantido por un equipo de voluntariado técnico. Contacto e coordinación a través de GitHub Issues e Discussions neste repositorio.

## Licenza

Este proxecto está licenciado baixo a [Licenza MIT](LICENSE).

Copyright (c) 2024 Lume Galicia Contributors.
