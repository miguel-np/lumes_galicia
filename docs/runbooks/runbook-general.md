# Runbook General — Lume Galicia

**Versión:** 1.0  
**Última actualización:** 2024-11-25  
**Propietario:** Equipo de Operaciones Lume Galicia  
**Acceso:** Restringido — Solo personal de operaciones y on-call

---

## 1. Información General del Sistema

### 1.1 Identificación del sistema

| Campo | Valor |
|---|---|
| Nombre del sistema | Lume Galicia — Plataforma de Monitorización de Incendios Forestales |
| Entorno producción | `lume-galicia-prod` |
| Entorno staging | `lume-galicia-staging` |
| Región AWS primaria | `eu-west-1` (Irlanda) |
| Región AWS secundaria | `eu-south-2` (España) — datos de backup y DR |
| Account ID AWS | `123456789012` (Producción) |
| Dominio producción | `https://lumegalicia.gal` |
| API producción | `https://api.lumegalicia.gal` |
| API staging | `https://api.staging.lumegalicia.gal` |
| CDN (CloudFront) | `https://d1234.cloudfront.net` |

### 1.2 Servicios AWS en producción

| Servicio | Nombre/ARN | Descripción |
|---|---|---|
| ECS Cluster | `lume-galicia-cluster` | Clúster principal de contenedores |
| ECS Service API | `lume-galicia-api` | Symfony API (0.5 vCPU, 1 GB RAM) |
| ECS Service Workers | `lume-galicia-workers` | Symfony Messenger consumers (1 vCPU, 2 GB RAM) |
| ECS Service ML Fallback | `lume-galicia-ml-fallback` | MobileNet ONNX contenedor (0.25 vCPU, 512 MB) |
| RDS PostgreSQL 16 | `lume-galicia-db` | Base de datos principal + PostGIS |
| ElastiCache Redis | `lume-galicia-redis` | Caché, sesiones Symfony (rate limiter), estado circuit breaker |
| S3 — Public Media | `lume-galicia-public-media` | Imágenes y assets públicos vía CloudFront CDN |
| S3 — Private Media | `lume-galicia-private-media` | Imágenes originales, backups, logs de auditoría |
| SQS — High Priority | `lume-scoring-high.fifo` | Cola de validación urgente |
| SQS — Standard | `lume-scoring-standard.fifo` | Cola de validación estándar |
| SQS — Watcher | `lume-watcher.fifo` | Cola de monitorización post-publicación |
| CloudWatch Logs | `/aws/ecs/lume-galicia-*` | Logs centralizados de todos los servicios |
| Route 53 | `lumegalicia.gal` | DNS y routing |

### 1.3 URLs de salud y monitorización

| Endpoint | Método | Descripción |
|---|---|---|
| `/api/health` | GET | Health check básico (200 OK si BD, Redis, S3 OK) |
| `/api/health/detailed` | GET | Health check detallado con estado de cada dependencia |
| `/api/health/readiness` | GET | Kubernetes/ECS readiness probe |
| `/api/health/liveness` | GET | Kubernetes/ECS liveness probe |
| CloudWatch Dashboard | `LumeGalicia-Production-Overview` | Dashboard con métricas clave |
| CloudWatch Alarm | `lume-api-5xx-high` | Alarma por tasa de errores 5xx elevada |
| CloudWatch Alarm | `lume-cb-activated` | Alarma por activación de circuit breaker |

---

## 2. Diagrama de Arquitectura (Descripción Textual)

```
                                    ┌──────────────────────────┐
                                    │  CloudFront CDN           │
                                    │  (Assets públicos, fotos  │
                                    │   anonimizadas)           │
                                    └────────────┬─────────────┘
                                                 │
┌───────────────┐    HTTPS     ┌─────────────────┴──────────────┐
│  Usuarios Web │──────────────▶│     Application Load Balancer  │
│  (Next.js)    │               │     (ALB público)              │
└───────────────┘               └──────┬──────────────┬──────────┘
                                       │              │
                          ┌────────────▼──┐   ┌───────▼──────────┐
                          │  ECS Fargate   │   │  ECS Fargate     │
                          │  API Symfony   │   │  Workers Symfony  │
                          │  (Web)         │   │  Messenger        │
                          │  0.5vCPU 1GB   │   │  1vCPU 2GB        │
                          └──┬──┬──┬──────┘   └──┬──┬──┬─────────┘
                             │  │  │              │  │  │
                    ┌────────▼┐ │  │  ┌───────────▼┐ │  │
                    │  RDS     │ │  │  │  SQS Colas  │ │  │
                    │  PG 16   │◄┘  │  │  (3 colas)  │◄┘  │
                    │  +PostGIS│    │  └─────────────┘    │
                    └──────────┘    │                     │
                    ┌──────────┐    │  ┌──────────────────▼──────────┐
                    │  Redis    │◄───┘  │  S3 Buckets                 │
                    │  Cache    │       │  (Public CDN + Private)      │
                    └──────────┘       └─────────────────────────────┘
                    
                    ┌──────────────────────────────────────────────────┐
                    │  APIs Externas (protegidas por Circuit Breaker)    │
                    │  • AWS Rekognition (clasificación + anonimización) │
                    │  • Google Vision API (corroboración secundaria)    │
                    │  • Hive Moderation API (contenido sensible)        │
                    └──────────────────────────────────────────────────┘
                    
                    ┌──────────────────────────────────────────────────┐
                    │  Modelo Local de Fallback (ECS Fargate 0.25vCPU)   │
                    │  • MobileNet v2 cuantizado (ONNX Runtime)          │
                    │  • Tesseract OCR (detección de texto)              │
                    └──────────────────────────────────────────────────┘
```

---

## 3. Contactos de Emergencia

### 3.1 Roles (no nombres — contactar vía canal de on-call)

| Rol | Canal de contacto | Responsabilidades |
|---|---|---|
| **On-Call Engineer (primario)** | PagerDuty: `Lume Galicia - Primary` | Primera línea de respuesta 24/7 |
| **On-Call Engineer (secundario)** | PagerDuty: `Lume Galicia - Secondary` | Escalamiento si primario no responde en 15 min |
| **Tech Lead / Arquitecto** | Slack: `#lume-tech-leads` | Decisiones técnicas durante incidentes |
| **CTO** | Slack: `#lume-cto`, Canal DM | Autorización de cambios mayores, comunicación externa |
| **DPO (Data Protection Officer)** | Email: `dpo@lumegalicia.gal` | Incidentes con datos personales, ejercicios RGPD |
| **Equipo de IA/ML** | Slack: `#lume-ml-team` | Problemas con modelos de IA y circuit breaker |
| **Equipo de Seguridad** | Slack: `#lume-security` | Brechas de seguridad, intentos de ataque |
| **AWS Support (Business Plan)** | AWS Support Center | Incidencias de infraestructura AWS |

### 3.2 Canales de comunicación durante incidentes

- **Canal Slack de incidentes**: `#lume-incidents` (abierto a todo el equipo técnico)
- **War room (videollamada)**: Enlace permanente en el topic del canal `#lume-incidents`
- **Actualizaciones a stakeholders**: Publicar cada 30 minutos durante incidentes Severity 1-2 en `#lume-status`
- **Post-mortem**: Documentar en Notion/Confluence en las 48h posteriores a la resolución

---

## 4. Cómo Acceder a Logs

### 4.1 CloudWatch Logs (Método primario)

Los logs de todos los servicios ECS se envían a CloudWatch Logs con retención de 30 días.

**Grupos de logs principales:**

| Log Group | Contenido |
|---|---|
| `/aws/ecs/lume-galicia-api` | Symfony API (peticiones HTTP, errores, accesos) |
| `/aws/ecs/lume-galicia-workers` | Symfony Messenger (procesamiento de mensajes, errores) |
| `/aws/ecs/lume-galicia-ml-fallback` | Modelo local MobileNet (inferencias, errores) |
| `/aws/rds/postgresql/lume-galicia-db` | Logs de PostgreSQL (consultas lentas >500ms, errores) |
| `/aws/ecs/nginx-lume` | nginx reverse proxy (accesos, errores TLS) |

**Comandos útiles para consultar logs desde AWS CLI:**

```bash
# Ver logs de API en los últimos 30 minutos, filtrando errores
aws logs filter-log-events \
  --log-group-name /aws/ecs/lume-galicia-api \
  --start-time $(date -d '30 minutes ago' +%s)000 \
  --filter-pattern 'ERROR' \
  --region eu-west-1

# Ver logs de un worker específico con grep en el mensaje
aws logs filter-log-events \
  --log-group-name /aws/ecs/lume-galicia-workers \
  --start-time $(date -d '1 hour ago' +%s)000 \
  --filter-pattern 'CircuitBreaker'

# Obtener las últimas 50 líneas de logs de API
aws logs tail /aws/ecs/lume-galicia-api \
  --follow \
  --region eu-west-1
```

### 4.2 ECS Exec (Acceso directo al contenedor)

Para debug en tiempo real, se puede acceder al shell del contenedor (requiere habilitar ECS Exec en el servicio):

```bash
# Listar tareas activas
aws ecs list-tasks \
  --cluster lume-galicia-cluster \
  --service-name lume-galicia-api \
  --region eu-west-1

# Conectarse a una tarea
aws ecs execute-command \
  --cluster lume-galicia-cluster \
  --task <TASK_ID> \
  --container lume-galicia-api \
  --command "/bin/bash" \
  --interactive \
  --region eu-west-1

# Una vez dentro del contenedor:
tail -f var/log/prod.log
php bin/console messenger:stats
php bin/console about
```

### 4.3 Logs de auditoría (RGPD)

Los eventos de auditoría se almacenan en la base de datos, no en CloudWatch Logs. Para consultas de auditoría:

```bash
# Acceder al shell del contenedor API (ver sección 4.2) y luego:
php bin/console audit:events --from="2024-11-01" --to="2024-11-25" --type="report.created"
php bin/console audit:user-activity <USER_UUID> --days=30
```

---

## 5. Cómo Verificar el Estado del Sistema

### 5.1 Health Check endpoints

```bash
# Health check básico (¿está vivo el sistema?)
curl -s https://api.lumegalicia.gal/api/health | jq .
# Respuesta esperada:
# { "status": "ok", "timestamp": "2024-11-25T10:30:00+00:00" }

# Health check detallado (estado de cada dependencia)
curl -s https://api.lumegalicia.gal/api/health/detailed | jq .
# Respuesta esperada:
# {
#   "status": "ok",
#   "checks": {
#     "database": { "status": "ok", "latency_ms": 12 },
#     "redis": { "status": "ok", "latency_ms": 2 },
#     "s3_public": { "status": "ok", "latency_ms": 45 },
#     "sqs_high": { "status": "ok", "messages_waiting": 3 },
#     "sqs_standard": { "status": "ok", "messages_waiting": 17 },
#     "sqs_watcher": { "status": "ok", "messages_waiting": 0 },
#     "circuit_breakers": {
#       "aws_rekognition": "closed",
#       "google_vision": "closed",
#       "hive_moderation": "closed"
#     }
#   }
# }
```

### 5.2 Dashboards CloudWatch

1. Acceder a AWS Console → CloudWatch → Dashboards
2. Dashboard principal: `LumeGalicia-Production-Overview`
   - Métricas: peticiones/minuto, latencia p95, tasa de errores 4xx/5xx, mensajes en cola por transporte, estado circuit breaker, CPU/memoria ECS, conexiones RDS
3. Dashboard de negocio: `LumeGalicia-Business-Metrics`
   - Reportes creados/hora, tasa de aprobación, distribución de scores, usuarios activos
4. Dashboard de IA/ML: `LumeGalicia-ML-Insights`
   - Precisión de modelos, latencia de inferencia, tasa de activación de circuit breaker, uso de fallback local

### 5.3 Comandos Symfony de diagnóstico

```bash
# Dentro del contenedor API:

# Ver configuración del sistema
php bin/console about

# Estado de las colas de mensajería
php bin/console messenger:stats

# Mensajes fallidos
php bin/console messenger:failed:show

# Estado de la base de datos
php bin/console doctrine:query:sql "SELECT version(), postgis_full_version();"

# Verificar conexión Redis
php bin/console cache:pool:list

# Estado de circuit breakers
php bin/console app:circuit-breaker:status
```

---

## 6. Códigos de Alerta y Severidad

### 6.1 Definiciones de severidad

| Severidad | Código | Descripción | Tiempo de respuesta | Tiempo de resolución |
|---|---|---|---|---|
| **SEV1** | Crítica | Sistema caído o funcionalidad core no disponible | <15 min | <2 horas |
| **SEV2** | Alta | Degradación significativa (latencia >5s, tasa error >10%) | <30 min | <4 horas |
| **SEV3** | Media | Componente no crítico degradado, con workaround disponible | <2 horas | <24 horas |
| **SEV4** | Baja | Incidencia menor, sin impacto en usuarios | <8 horas | <1 semana |

### 6.2 Catálogo de alertas

| Alerta | Severidad | Disparador | Acción |
|---|---|---|---|
| `API_DOWN` | SEV1 | Health check falla en 3 AZ consecutivas | Investigar ECS, ALB, RDS |
| `DB_UNAVAILABLE` | SEV1 | RDS no acepta conexiones en 2 min | Verificar RDS, seguridad groups |
| `API_5XX_HIGH` | SEV2 | Tasa errores 5xx >5% en 5 min | Verificar logs API, posible bug deploy |
| `API_LATENCY_HIGH` | SEV2 | p95 >2s en 5 min | Verificar RDS slow queries, Redis, ECS CPU |
| `SQS_DLQ_MESSAGES` | SEV2 | Mensajes en DLQ >0 | Verificar mensajes fallidos, posible bug |
| `CB_ACTIVATED` | SEV2 | Circuit breaker pasa a OPEN | Runbook específico de circuit breaker |
| `S3_ACCESS_ERRORS` | SEV2 | Errores acceso S3 >1% | Verificar IAM, bucket policies |
| `RDS_STORAGE_LOW` | SEV2 | Almacenamiento RDS <20% libre | Ampliar almacenamiento o purgar datos |
| `ECS_CPU_HIGH` | SEV3 | CPU ECS Workers >85% en 15 min | Escalar workers, investigar mensajes atascados |
| `QUEUE_DEPTH_HIGH` | SEV3 | >100 mensajes pendientes en cola | Verificar workers, posible pico de reportes |
| `REDIS_EVICTIONS` | SEV3 | Redis evictions >0 | Ampliar Redis o revisar TTL de caché |
| `JWT_REFRESH_ANOMALY` | SEV3 | Tasa de refresh tokens >normal | Posible ataque de fuerza bruta |
| `SSL_EXPIRY_SOON` | SEV3 | Certificado SSL expira en <14 días | Renovar certificado ACM |

### 6.3 Procedimiento de escalamiento

```
SEV1/SEV2 detectado
    → On-call primario acusa recibo en #lume-incidents (<5 min)
    → Si no hay respuesta en 15 min → Escalar a on-call secundario
    → Si no hay resolución en 30 min → Notificar a Tech Lead
    → Si no hay resolución en 1 hora → Involucrar a CTO
    → Actualizaciones cada 30 min en #lume-status
    → Post-mortem documentado en 48h tras resolución
```

---

## 7. Procedimientos de Emergencia Rápida

### 7.1 Rollback de deploy

```bash
# 1. Identificar el task definition anterior
aws ecs describe-task-definition \
  --task-definition lume-galicia-api \
  --region eu-west-1 | jq '.taskDefinition.revision'

# 2. Actualizar el servicio forzando redeploy con la revisión anterior (N-1)
aws ecs update-service \
  --cluster lume-galicia-cluster \
  --service lume-galicia-api \
  --task-definition lume-galicia-api:<REVISION_N-1> \
  --force-new-deployment \
  --region eu-west-1
```

### 7.2 Escalar workers manualmente

```bash
# Duplicar workers de alta prioridad en pico de incendios
aws ecs update-service \
  --cluster lume-galicia-cluster \
  --service lume-galicia-workers \
  --desired-count 4 \
  --region eu-west-1
```

### 7.3 Drenar cola de mensajes en emergencia

```bash
# Desde el contenedor API, mover mensajes de standard a high_priority
php bin/console messenger:reroute --from=scoring_standard --to=scoring_high_priority
```

### 7.4 Activar plan de emergencia por incendio masivo

Cuando la Xunta declara alerta roja por riesgo extremo de incendios, ejecutar:

```bash
# 1. Escalar API a 2 instancias para absorber tráfico
aws ecs update-service --cluster lume-galicia-cluster --service lume-galicia-api --desired-count 2 --region eu-west-1

# 2. Escalar workers de alta prioridad a 6
aws ecs update-service --cluster lume-galicia-cluster --service lume-galicia-workers --desired-count 6 --region eu-west-1

# 3. Pausar cola de monitorización para liberar workers
php bin/console messenger:stop-workers post_publication_watcher

# 4. Activar modo emergencia (reduce umbrales de moderación automática)
php bin/console app:emergency-mode --activate
```

---

## 8. Información de Backup y Recuperación

| Elemento | Método de backup | Frecuencia | Retención |
|---|---|---|---|
| RDS PostgreSQL | Snapshots automáticos RDS | Diario (05:00 UTC) | 35 días |
| RDS PostgreSQL | Snapshots manuales pre-deploy | Manual | 90 días |
| S3 Private Media | Versionado S3 + replicación cross-region | Continuo | 180 días versiones |
| S3 Public Media | Versionado S3 | Continuo | 30 días versiones |
| Redis | Sin backup (datos efímeros) | N/A | N/A |
| ECS Task Definitions | Versionado automático ECS | Cada deploy | Ilimitado |

### Restauración RDS

```bash
# Restaurar snapshot a nueva instancia
aws rds restore-db-instance-from-db-snapshot \
  --db-instance-identifier lume-galicia-db-restore \
  --db-snapshot-identifier lume-galicia-db-snapshot-2024-11-25 \
  --region eu-west-1
# Luego actualizar variables de entorno en ECS para apuntar al nuevo endpoint
```

---

## 9. Procedimientos de Mantenimiento Programado

### 9.1 Ventana de mantenimiento

- **Día preferente**: Miércoles 03:00–05:00 UTC (madrugada, mínimo tráfico en España)
- **Notificación**: Avisar en `#lume-status` con 24h de antelación
- **Ventana de despliegue**: Miércoles 03:00–04:00 UTC para deploy, 04:00–05:00 para verificación

### 9.2 Checklist pre-deploy

- [ ] Migraciones de BD probadas en staging
- [ ] Rollback plan documentado
- [ ] Equipo on-call notificado
- [ ] Snapshot manual de RDS creado
- [ ] Tests de humo automatizados pasan en staging
- [ ] Changelog publicado en `#lume-status`

---

## 10. Glosario de Acrónimos

| Acrónimo | Significado |
|---|---|
| **IRDI** | Índice de Riesgo Diario de Incendio |
| **EXIF** | Exchangeable Image File Format (metadatos de fotos) |
| **FIRMS** | Fire Information for Resource Management System (NASA) |
| **SQS** | Amazon Simple Queue Service |
| **ALB** | Application Load Balancer |
| **ECS** | Elastic Container Service |
| **RDS** | Relational Database Service |
| **DLQ** | Dead Letter Queue |
| **DPO** | Data Protection Officer (Delegado de Protección de Datos) |
| **JWT** | JSON Web Token |
| **RGPD / GDPR** | Reglamento General de Protección de Datos |
| **ADR** | Architecture Decision Record |
| **IoU** | Intersection over Union (métrica de solapamiento) |
