# Arquitectura de Lume Galicia

**Versión:** 1.0  
**Fecha:** 2024-11-25  
**Autores:** Equipo de Arquitectura Lume Galicia

---

## 1. Visión General del Sistema

Lume Galicia es una plataforma de monitorización y alerta temprana de incendios forestales en Galicia. El sistema permite a la ciudadanía reportar incendios en tiempo real mediante una aplicación web/móvil, enviando fotos georreferenciadas. La plataforma cruza estos reportes con datos satelitales (FIRMS de la NASA, Sentinel-2 del programa Copernicus), aplica inteligencia artificial para validar la veracidad del reporte, y publica información verificada para conocimiento público y apoyo a los servicios de emergencia.

### 1.1 Objetivos del sistema

- **Detección temprana**: Reducir el tiempo entre el inicio de un incendio y su detección por las autoridades, aprovechando la capilaridad de la ciudadanía
- **Validación automática**: Usar IA y datos satelitales para filtrar reportes falsos o erróneos, minimizando falsas alarmas
- **Información pública verificada**: Proveer un mapa público de incendios activos con datos confiables, evitando la desinformación en redes sociales
- **Soporte a emergencias**: Facilitar a los servicios de extinción información geolocalizada en tiempo real con evidencias visuales
- **Cumplimiento RGPD**: Proteger los datos personales de ciudadanos reportantes y de terceros que aparezcan en imágenes

### 1.2 Principios arquitectónicos

1. **Seguridad pública primero**: La arquitectura prioriza la disponibilidad y rapidez de la validación de reportes sobre cualquier otra consideración
2. **Privacidad por diseño**: RGPD desde la fase de arquitectura, no como una capa añadida posteriormente
3. **Degradación graceful**: El sistema nunca se detiene por fallos de dependencias externas; siempre hay un fallback
4. **Escalabilidad horizontal**: Todos los componentes son stateless y escalables horizontalmente
5. **Observabilidad**: Cada componente expone métricas, logs estructurados y health checks
6. **Monorepo**: Código de API, frontend, infraestructura y modelos ML en un único repositorio versionado

---

## 2. Diagrama de Componentes

### 2.1 Arquitectura a alto nivel

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                              USUARIOS / CLIENTES                              │
├──────────────────────┬───────────────────────────────────────────────────────┤
│  Ciudadanos (Web)    │  Moderadores (Web)    │  Administradores (Web)        │
│  Navegador / Móvil   │  Panel de moderación  │  Dashboard Admin              │
└──────────┬───────────┴───────────┬───────────┴───────────┬───────────────────┘
           │                       │                       │
           └───────────────────────┼───────────────────────┘
                                   │ HTTPS
                                   ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                          CloudFront CDN + WAF                                 │
│  - Distribución de assets estáticos (Next.js, imágenes anonimizadas)         │
│  - AWS WAF: rate limiting, SQL injection, XSS, IP reputation                 │
└─────────────────────────────────────────────────────────────────────────────┘
                                   │
                                   ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                       Application Load Balancer (ALB)                         │
│  - Terminación TLS (ACM Certificate)                                         │
│  - Health checks hacia /api/health                                           │
│  - Enrutamiento: /api/* → ECS API Symfony, / → ECS Next.js                   │
└─────────────────────────────────────────────────────────────────────────────┘
           │                                               │
           ▼                                               ▼
┌──────────────────────────┐               ┌──────────────────────────────┐
│   ECS Fargate: API       │               │   ECS Fargate: Frontend      │
│   Symfony 7 / PHP 8.3    │               │   Next.js 15 / React 19      │
│   ───────────────────────│               │   ───────────────────────────│
│   • REST API (/api/*)    │               │   • SSR + CSR híbrido         │
│   • JWT Auth             │               │   • NextAuth.js session mgmt │
│   • Doctrine ORM         │               │   • Tailwind CSS + shadcn/ui  │
│   • PostGIS queries      │               │   • Mapbox GL JS (mapas)     │
│   • Health endpoints     │               │   • PWA (offline support)    │
│   • Rate Limiter         │               │   • i18n (galego, castellano)│
│   0.5 vCPU / 1GB RAM     │               │   0.5 vCPU / 1GB RAM          │
│   Autoescala: 1-4        │               │   Autoescala: 1-2             │
└──────┬───────┬───────────┘               └──────────────────────────────┘
       │       │
       ▼       ▼
┌──────────┐ ┌──────────────────────────────────────────────────────────────┐
│  Redis   │ │  ECS Fargate: Workers (Symfony Messenger Consumers)          │
│  Cache   │ │  ─────────────────────────────────────────────────────────── │
│  ────────│ │  Consumidores por transporte:                                │
│  • Sesión │ │  • scoring_high_priority (2+ workers)                       │
│    rate   │ │  • scoring_standard (2-8 workers autoescala)                │
│    limit  │ │  • post_publication_watcher (1-4 workers autoescala)        │
│  • Circuit│ │                                                             │
│    breaker│ │  Handlers:                                                  │
│    state  │ │  • ExifValidationHandler                                    │
│  • Cache  │ │  • SatelliteCorroborationHandler                            │
│    API    │ │  • ImageClassificationHandler (Rekognition)                 │
│           │ │  • AnonymizationHandler                                     │
│           │ │  • ReputationUpdateHandler                                  │
│           │ │  • PostPublicationWatcherHandler                            │
│           │ │  1 vCPU / 2GB RAM                                           │
│           │ │  Autoescala: 2-8 por transporte                             │
└──────────┘ └──────────────────────────────────────────────────────────────┘
       │                          │
       ▼                          ▼
┌──────────────────────────────────────────────────────────────────────────┐
│                        RDS PostgreSQL 16 + PostGIS                         │
│  ──────────────────────────────────────────────────────────────────────── │
│  Tablas principales:                                                       │
│  • user, citizen_report, citizen_report_media, moderation_action           │
│  • user_reputation, audit_event, audit_identity, refresh_tokens            │
│  • municipality (polígonos GeoJSON), satellite_thermal_spot                │
│  • jwt_revocation_list, messenger_messages (Doctrine transport en dev)     │
│                                                                           │
│  Índices GiST en columnas geometry (reportes, municipios, focos sat.)     │
│  t3.medium, 20GB gp3, Multi-AZ opcional (single-AZ para MVP)              │
└──────────────────────────────────────────────────────────────────────────┘
       │
       ▼
┌──────────────────────────────────────────────────────────────────────────┐
│                           S3 Buckets + CloudFront                          │
│  ──────────────────────────────────────────────────────────────────────── │
│  lume-galicia-public-media/                                                │
│  ├── reports/{id}/anonymized/   (imágenes con blur, acceso público CDN)   │
│  ├── municipalities/            (polígonos GeoJSON estáticos)              │
│  └── assets/                    (static assets Next.js)                    │
│                                                                           │
│  lume-galicia-private-media/                                               │
│  ├── reports/{id}/original/     (imágenes crudas, acceso restringido)     │
│  └── backups/gdpr/              (backups temporales de supresiones RGPD)   │
└──────────────────────────────────────────────────────────────────────────┘
       │
       ▼
┌──────────────────────────────────────────────────────────────────────────┐
│                         APIs Externas (con Circuit Breaker)                │
│  ──────────────────────────────────────────────────────────────────────── │
│  AWS Rekognition     → Clasificación de imágenes (humo/llamas)            │
│                      → Detección facial y OCR para anonimización           │
│  Google Vision API   → Análisis secundario de imágenes                    │
│  Hive Moderation API → Moderación de contenido sensible                   │
│  NASA FIRMS API      → Datos de focos térmicos satelitales                │
│  Copernicus Sentinel  → Imágenes satelitales (cada 5 días)                │
└──────────────────────────────────────────────────────────────────────────┘
       │
       ▼
┌──────────────────────────────────────────────────────────────────────────┐
│              Modelo Local de Fallback (ECS Fargate separado)               │
│  ──────────────────────────────────────────────────────────────────────── │
│  Contenedor: Python 3.11 + ONNX Runtime + FastAPI                         │
│  Modelos:                                                                  │
│  • MobileNet v2 cuantizado (INT8) → clasificación humo/no-humo            │
│  • MobileNet SSD → detección facial                                        │
│  • Tesseract OCR → detección de texto                                      │
│                                                                           │
│  0.25 vCPU / 512 MB RAM. Escalado a 0 cuando no está en uso.              │
│  Solo se activa cuando el circuit breaker de una API externa salta.        │
└──────────────────────────────────────────────────────────────────────────┘
```

---

## 3. Flujo de Datos

### 3.1 Pipeline de procesamiento de un reporte

```
ETAPA 1: CREACIÓN DEL REPORTE
─────────────────────────────────
Ciudadano → Next.js Web App
  → Sube foto(s) desde dispositivo (cámara o galería)
  → El navegador extrae metadatos EXIF de la imagen (GPS, timestamp, dispositivo)
  → El usuario confirma o corrige la ubicación en el mapa interactivo
  → POST /api/reports con: location (lat/lon), description, phone (opcional)

ETAPA 2: VALIDACIÓN EXIF
─────────────────────────────────
Worker (scoring_high_priority) → ExifValidationHandler
  → Compara coordenadas EXIF de la imagen vs coordenadas reportadas por el usuario
  → Si distancia > 100m: flag EXIF_MISMATCH, score reducido
  → Si no hay EXIF: flag NO_EXIF_DATA, score ligeramente reducido
  → Éxito/fallo registrado en métricas

ETAPA 3: CLASIFICACIÓN DE IMAGEN (IA)
─────────────────────────────────
Worker → ImageClassificationHandler
  → Envía imagen a AWS Rekognition (detect_labels, detect_moderation_labels)
  → Clasifica: humo, llamas, vegetación, urbano, agua, etc.
  → Puntuación de confianza Rekognition: 0.0 – 1.0
  → Si circuit breaker OPEN → modelo local MobileNet (degradado)
  → Éxito/fallo registrado en métricas del circuit breaker

ETAPA 4: CORROBORACIÓN SATELITAL
─────────────────────────────────
Worker → SatelliteCorroborationHandler
  → Consulta API NASA FIRMS: ¿foco térmico detectado en {lat, lon} ± tolerancia en últimas 24h?
  → Consulta PostgreSQL con ST_DWithin: ¿foco térmico registrado en BD en radio de 500m?
  → También consulta base Sentinel-2 si está disponible en el periodo
  → Score de corroboración: 0.0 (sin datos) a 1.0 (detección FIRMS de alta confianza)

ETAPA 5: SCORING COMPUESTO
─────────────────────────────────
Worker → ScoringService
  → Calcula score compuesto:
    score = 0.30 * reputación_usuario
          + 0.35 * corroboración_satelital
          + 0.20 * calidad_imagen
          + 0.15 * consistencia_exif
  → Aplica umbrales:
    • score ≥ 0.85 → PUBLICACIÓN AUTOMÁTICA (con anonimización)
    • 0.60 ≤ score < 0.85 → cola de moderación humana
    • 0.30 ≤ score < 0.60 → moderación con flag de verificación
    • score < 0.30 → archivo automático

ETAPA 6: ANONIMIZACIÓN (si procede a publicación)
─────────────────────────────────
Worker → AnonymizationHandler
  → AWS Rekognition detect_faces + detect_text
  → Intervention/image aplica Gaussian blur en bounding boxes
  → Imagen anonimizada → S3 público (CDN)
  → Imagen original → S3 privado (acceso restringido)
  → Si falla → moderación manual con flag ANONYMIZATION_FAILED

ETAPA 7: MODERACIÓN HUMANA (si aplica)
─────────────────────────────────
Moderador → Panel de moderación (Next.js)
  → Ve reporte, imágenes, puntuación compuesta, datos satelitales
  → Aprueba, rechaza, o solicita más información
  → La acción de moderación actualiza el reporte y recalcula reputación del usuario

ETAPA 8: PUBLICACIÓN
─────────────────────────────────
Reporte aprobado → Publicado en mapa público
  → Se despacha PostPublicationWatcherMessage
  → Notificaciones push a usuarios suscritos en la zona afectada
  → El reporte aparece en el mapa público con indicador de confianza

ETAPA 9: MONITORIZACIÓN POST-PUBLICACIÓN
─────────────────────────────────
Worker (post_publication_watcher) → PostPublicationWatcherHandler
  → Cada 15 minutos durante 2 horas:
    • Consulta nuevas detecciones satelitales en la zona
    • Verifica si el incendio crece/decrece (cambio en área afectada)
    • Actualiza estado público del reporte
  → Tras 2 horas sin cambios, el watcher se desactiva para ese reporte
```

---

## 4. Decisiones de Escalado y Resiliencia

### 4.1 Estrategia de escalado

| Componente | Métrica de escalado | Escalado | Mínimo | Máximo |
|---|---|---|---|---|
| API Symfony | CPU Utilization > 70% | Step scaling | 1 | 4 |
| Workers (high_priority) | SQS Queue Depth > 10 | Step scaling | 2 | 6 |
| Workers (standard) | SQS Queue Depth > 20 | Step scaling | 2 | 8 |
| Workers (watcher) | SQS Queue Depth > 50 | Step scaling | 1 | 4 |
| Frontend Next.js | Request Count per Target > 100/min | Step scaling | 1 | 2 |
| ML Fallback | Circuit breaker OPEN → 1 | Manual/event | 0 | 2 |

### 4.2 Estrategia de resiliencia

| Riesgo | Estrategia | Componente |
|---|---|---|
| Caída de API externa de IA | Circuit breaker → modelo local MobileNet | ADR-0007 |
| Caída de PostgreSQL | RDS Multi-AZ (si se habilita), snapshots diarios | RDS |
| Caída de Redis | Degradación graceful: circuit breaker state en BD, rate limiter en BD | Redis |
| Caída de SQS | Mensajes se almacenan en BD (Doctrine transport fallback) | Messenger |
| Caída de región AWS eu-west-1 | DR plan con failover a eu-south-2 (datos replicados) | Infra |
| Pico masivo de reportes | Autoescalado ECS + modo emergencia (reduce umbrales) | ECS |
| Ataque DDoS | AWS WAF + Shield Standard + rate limiting en ALB y API | WAF |
| Fuga de datos personales | Anonimización pre-publicación + separación identidad/auditoría | ADR-0005, ADR-0006 |

---

## 5. Modelo de Datos

### 5.1 Entidades principales

```
┌──────────────┐       ┌────────────────────┐       ┌──────────────────────┐
│    user      │       │  citizen_report     │       │  citizen_report_media │
├──────────────┤       ├────────────────────┤       ├──────────────────────┤
│ id (UUID) PK │──┐    │ id (UUID) PK        │──┐    │ id (UUID) PK          │
│ email        │  │    │ reporter_id FK ─────┘ │    │ report_id FK ────────┘ │
│ password_hash│  │    │ location GEOGRAPHY    │    │ media_type             │
│ display_name │  │    │ description TEXT       │    │ s3_key_original        │
│ roles (JSON) │  │    │ status ENUM            │    │ s3_key_anonymized      │
│ token_version│  │    │ score FLOAT            │    │ exif_data JSONB        │
│ deleted_at   │  │    │ phone_hash VARCHAR     │    │ anonymization JSONB    │
│ created_at   │  │    │ exif_validation JSONB  │    │ created_at             │
└�┈┈┈┈┈┈┈┈┈┈┈┈┈┈┈  │    │ satellite_corrob JSONB  │    └──────────────────────┘
       │             │    │ published_at           │
       │             │    │ created_at             │
       │             │    │ personal_data_erased_at│
       ▼             │    └────────────────────────┘
┌──────────────────┐ │    
│ user_reputation  │ │    ┌──────────────────────┐       ┌────────────────────┐
├──────────────────┤ │    │  audit_event          │       │  audit_identity    │
│ user_id (FK) ────┘ │    ├──────────────────────┤       ├────────────────────┤
│ alpha_posterior    │    │ id (UUID) PK          │       │ id (UUID) PK       │
│ beta_posterior     │    │ event_type VARCHAR    │       │ user_id FK ──────┐ │
│ total_reports      │    │ entity_type VARCHAR   │       │ session_hash ──┐ │ │
│ total_validated    │    │ entity_id UUID        │       │ session_started │ │ │
│ last_calculated_at │    │ session_hash VARCHAR──┼───────│ session_expires ├─┘ │
└──────────────────┘     │ ip_address_hash VARCHAR│       │ identity_deleted │<──┘
                          │ payload JSONB          │       │ created_at       │
                          │ created_at             │       └──────────────────┘
                          └──────────────────────┘

┌──────────────────────┐       ┌─────────────────────────┐
│  municipality         │       │  satellite_thermal_spot │
├──────────────────────┤       ├─────────────────────────┤
│ id (UUID) PK         │       │ id (UUID) PK             │
│ name VARCHAR          │       │ location GEOGRAPHY       │
│ inegi_code VARCHAR    │       │ confidence FLOAT         │
│ geometry GEOMETRY     │       │ brightness FLOAT         │
│ area_km2 FLOAT        │       │ satellite_source ENUM    │
│ forest_area_km2 FLOAT │       │ detected_at TIMESTAMP    │
│ created_at            │       │ created_at               │
└──────────────────────┘       └─────────────────────────┘

┌──────────────────────┐       ┌──────────────────────┐
│  moderation_action    │       │  refresh_tokens       │
├──────────────────────┤       ├──────────────────────┤
│ id (UUID) PK         │       │ id (UUID) PK          │
│ report_id FK ──────┐ │       │ username VARCHAR      │
│ moderator_id FK    │ │       │ refresh_token VARCHAR │
│ action ENUM         │ │       │ valid BOOLEAN         │
│ comment TEXT        │ │       │ created_at            │
│ created_at          │ │       │ expires_at            │
└─────────────────────┘│       └──────────────────────┘
                        │
┌──────────────────────┐│       ┌──────────────────────────┐
│  notification         ││       │  jwt_revocation_list      │
├──────────────────────┤│       ├──────────────────────────┤
│ id (UUID) PK         ││       │ jti VARCHAR PK            │
│ user_id FK ────────┐ ││       │ revoked_at TIMESTAMP      │
│ report_id FK ──────┤ ││       │ reason VARCHAR            │
│ type ENUM           │ ││       └──────────────────────────┘
│ read BOOLEAN         │ ││
│ created_at           │ ││
└──────────────────────┘ ││
                         ││
         ┌───────────────┘│
         ▼                ▼
    citizen_report     citizen_report
```

### 5.2 Relaciones clave

- `user` 1→N `citizen_report`: Un usuario puede crear múltiples reportes
- `citizen_report` 1→N `citizen_report_media`: Un reporte tiene múltiples imágenes
- `citizen_report` 1→N `moderation_action`: Historial de moderación de un reporte
- `citizen_report` *→1 `municipality`: Georreferenciación por polígono administrativo (relación espacial, no FK directa; se resuelve con `ST_Contains`)
- `user` 1→1 `user_reputation`: Reputación del usuario
- `audit_identity` *→* `audit_event`: Vinculación por `session_hash`
- `user` 1→N `audit_identity`: Sesiones del usuario (hasta que se eliminan por RGPD)
- `satellite_thermal_spot` se relaciona espacialmente con `citizen_report` mediante `ST_DWithin`

---

## 6. Estrategia de Seguridad

### 6.1 Autenticación y autorización

- **API**: JWT stateless con RS256. Access tokens de 15 minutos. Refresh tokens de 24 horas con rotación. [`LexikJWTAuthenticationBundle`](https://github.com/lexik/LexikJWTAuthenticationBundle) + [`gesdinet/jwt-refresh-token-bundle`](https://github.com/markitosgv/JWTRefreshTokenBundle).
- **Frontend**: NextAuth.js con Credentials Provider. Sesiones en cookies `HttpOnly`, `Secure`, `SameSite=Lax`.
- **Roles**: `ROLE_USER`, `ROLE_MODERATOR`, `ROLE_ADMIN`. Symfony Voters para permisos granulares.
- **Rate limiting en login**: 5 intentos/IP/15min, 10 intentos/usuario/15min (Symfony RateLimiter + Redis).

### 6.2 Protección de API

- **Rate limiting por IP**: 60 peticiones/min para endpoints públicos, 120/min para autenticados
- **Rate limiting por usuario**: 200 peticiones/min (Symfony RateLimiter)
- **CORS**: Restringido a `https://lumegalicia.gal` y `https://api.lumegalicia.gal`
- **Headers de seguridad**: `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Content-Security-Policy`
- **Validación de entrada**: Validación estricta en DTOs (Symfony Validator), sanitización de HTML, límite de tamaño de upload (10 MB por imagen)

### 6.3 Protección de infraestructura

- **AWS WAF**: Reglas de rate limiting, SQL injection, XSS, IP reputation, Geo-match (allowlist: ES, PT)
- **Security Groups**: Principio de mínimo privilegio. API solo accede a RDS y Redis; Workers acceden a RDS, Redis, SQS, S3
- **S3**: Buckets con cifrado SSE-S3, políticas de bucket restrictivas (sin acceso público al bucket privado), presigned URLs para acceso a imágenes originales
- **RDS**: Cifrado en reposo (AES-256), cifrado en tránsito (SSL/TLS), sin acceso público (solo desde VPC)
- **Secrets**: AWS Secrets Manager para credenciales de BD, claves JWT, API keys externas. Nunca en variables de entorno planas

### 6.4 Cumplimiento RGPD

- **Separación identidad/auditoría**: `audit_event` (inmutable) + `audit_identity` (expirable) → ADR-0005
- **Anonimización pre-publicación**: Blur automático de rostros y matrículas → ADR-0006
- **Derecho al olvido**: Procedimiento documentado en runbook → `runbook-rgpd-derecho-olvido.md`
- **Datos en S3**: Cifrados en reposo. Política de retención: 180 días para originales, 30 días para backups de supresión
- **Registro de actividades de tratamiento**: `audit_event` con tipos específicos (`report.created`, `user.login`, `gdpr.right_to_erasure.executed`)

---

## 7. Observabilidad

### 7.1 Logging

- **Formato**: JSON estructurado (Monolog JSON formatter) para todos los logs de aplicación
- **Niveles**: DEBUG (desarrollo), INFO (staging), WARNING (producción por defecto), ERROR (siempre)
- **Contexto obligatorio en cada log**: `correlation_id` (trazabilidad de petición), `user_id` (si está autenticado), `service` (api, worker, ml-fallback)
- **Destino**: CloudWatch Logs (ECS), con retención de 30 días

### 7.2 Métricas

- **Infraestructura**: CloudWatch metrics estándar de ECS, RDS, SQS, ALB, Redis
- **Aplicación**: CloudWatch custom metrics (vía AWS SDK desde PHP):
  - `ReportCreated`: contador de reportes creados
  - `ReportScored`: distribución de scores
  - `CircuitBreakerState`: estado de cada breaker (0/1/2)
  - `MessageProcessingTime`: histograma de tiempos de procesamiento por handler
  - `ApiLatency`: p50, p95, p99 de latencia de API
- **Dashboards CloudWatch**: `LumeGalicia-Production-Overview`, `LumeGalicia-Business-Metrics`, `LumeGalicia-ML-Insights`

### 7.3 Alertas

Definidas en el runbook general (`runbook-general.md`), Sección 6.

### 7.4 Trazas (futuro)

Se evaluará AWS X-Ray o OpenTelemetry para trazabilidad distribuida entre API → Workers → APIs externas → BD. No incluido en MVP por complejidad adicional.

---

## 8. Stack Tecnológico

| Categoría | Tecnología | Versión |
|---|---|---|
| Backend API | PHP / Symfony | 8.3 / 7.x |
| Frontend | Next.js / React / TypeScript | 15.x / 19.x / 5.x |
| Base de datos | PostgreSQL + PostGIS | 16 |
| ORM | Doctrine ORM + jsor/doctrine-postgis | 3.x |
| Caché / Sesiones | Redis (ElastiCache) | 7.x |
| Mensajería | Symfony Messenger + SQS (o Doctrine en dev) | - |
| Autenticación | LexikJWTAuthBundle + NextAuth.js | - |
| Almacenamiento | AWS S3 + CloudFront | - |
| Contenedores | Docker + ECS Fargate | - |
| IaC | Terraform | 1.x |
| CI/CD | GitHub Actions | - |
| IA/ML (principal) | AWS Rekognition + Google Vision | - |
| IA/ML (fallback) | MobileNet v2 + ONNX Runtime + Tesseract | - |
| Monitoreo | CloudWatch + PagerDuty | - |
| Calidad de código | PHP CS Fixer, PHPStan (nivel 8), ESLint, Prettier | - |

---

## 9. ADRs Relacionados

| ADR | Título |
|---|---|
| [ADR-0001](../adr/0001-record-architecture-decisions.md) | Registrar decisiones de arquitectura |
| [ADR-0002](../adr/0002-postgresql-con-postgis.md) | PostgreSQL 16 con PostGIS como BD principal |
| [ADR-0003](../adr/0003-estrategia-colas-mensajeria.md) | Transportes separados por prioridad |
| [ADR-0004](../adr/0004-modelo-reputacion-usuarios.md) | Sistema de reputación bayesiano |
| [ADR-0005](../adr/0005-separacion-identidad-auditoria-rgpd.md) | Separación identidad/auditoría RGPD |
| [ADR-0006](../adr/0006-anonimizacion-pre-publicacion.md) | Estrategia de anonimización pre-publicación |
| [ADR-0007](../adr/0007-circuit-breaker-modelo-local.md) | Circuit breaker con modelo local de fallback |
| [ADR-0008](../adr/0008-autenticacion-jwt-symfony.md) | Autenticación JWT con Symfony Security |

---

## 10. Referencias

- [Documentación oficial de Symfony](https://symfony.com/doc/current/index.html)
- [Documentación de Next.js](https://nextjs.org/docs)
- [PostGIS Documentation](https://postgis.net/documentation/)
- [AWS Well-Architected Framework](https://aws.amazon.com/architecture/well-architected/)
- [NASA FIRMS](https://firms.modaps.eosdis.nasa.gov/)
- [Copernicus Emergency Management Service](https://emergency.copernicus.eu/)
