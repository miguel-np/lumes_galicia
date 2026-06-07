# Documentación de Lume Galicia

**Plataforma de Monitorización de Incendios Forestales en Galicia**  
[https://lumegalicia.gal](https://lumegalicia.gal)

---

## Índice de Documentación

### Decisiones de Arquitectura (ADR)

Los Architecture Decision Records documentan las decisiones técnicas significativas del proyecto, su contexto, alternativas consideradas y consecuencias.

| ADR | Título | Fecha | Estado |
|---|---|---|---|
| [ADR-0001](./adr/0001-record-architecture-decisions.md) | Registrar decisiones de arquitectura | 2024-11-15 | Aceptado |
| [ADR-0002](./adr/0002-postgresql-con-postgis.md) | PostgreSQL 16 con extensión PostGIS como base de datos principal | 2024-11-16 | Aceptado |
| [ADR-0003](./adr/0003-estrategia-colas-mensajeria.md) | Transportes separados por prioridad con Symfony Messenger | 2024-11-17 | Aceptado |
| [ADR-0004](./adr/0004-modelo-reputacion-usuarios.md) | Sistema de reputación bayesiano para validación de reportes | 2024-11-18 | Aceptado |
| [ADR-0005](./adr/0005-separacion-identidad-auditoria-rgpd.md) | Separación de identidad en el log de auditoría para cumplimiento RGPD | 2024-11-19 | Aceptado |
| [ADR-0006](./adr/0006-anonimizacion-pre-publicacion.md) | Estrategia de anonimización pre-publicación | 2024-11-20 | Aceptado |
| [ADR-0007](./adr/0007-circuit-breaker-modelo-local.md) | Circuit breaker con fallback a modelo local de emergencia | 2024-11-21 | Aceptado |
| [ADR-0008](./adr/0008-autenticacion-jwt-symfony.md) | Autenticación JWT con Symfony Security | 2024-11-22 | Aceptado |

---

### Runbooks Operativos

Guías paso a paso para la operación y respuesta a incidentes de la plataforma.

| Runbook | Descripción |
|---|---|
| [Runbook General](./runbooks/runbook-general.md) | Información general del sistema, contactos, acceso a logs, verificación de estado, códigos de alerta y severidad |
| [Runbook Circuit Breaker](./runbooks/runbook-circuit-breaker.md) | Activación del circuit breaker de APIs de visión: diagnóstico, acciones y recuperación |
| [Runbook Colas de Mensajería](./runbooks/runbook-colas-mensajeria.md) | Gestión de colas de Symfony Messenger: monitoreo, reruteo, pausa, drenado |
| [Runbook RGPD — Derecho al Olvido](./runbooks/runbook-rgpd-derecho-olvido.md) | Procedimiento de ejercicio de derecho de supresión (Art. 17 RGPD): paso a paso |

---

### Documentación General

| Documento | Descripción |
|---|---|
| [Arquitectura del Sistema](./arquitectura.md) | Visión general de la arquitectura, diagrama de componentes, flujo de datos, modelo de datos, decisiones de escalado y resiliencia, estrategia de seguridad, stack tecnológico |
| [Guía de Setup Local](./setup-local.md) | Instrucciones para configurar el entorno de desarrollo: requisitos, clonación, Docker, base de datos, fixtures, tests |
| [Guía de Contribución](./contributing.md) | Flujo de trabajo Git, convenciones de commits, proceso de PR, estándares de código, cómo escribir tests, cómo reportar issues, cómo proponer ADRs |
| [Estimación de Costes](./estimacion-costes.md) | Desglose de costes operativos del MVP, escenarios de escalado, optimizaciones de coste, proyección anual |

---

## Resumen del Proyecto

Lume Galicia es una plataforma de monitorización y alerta temprana de incendios forestales en Galicia. Permite a la ciudadanía reportar incendios en tiempo real con fotos georreferenciadas, cruza estos reportes con datos satelitales (NASA FIRMS, Copernicus Sentinel-2), aplica inteligencia artificial para validar la veracidad, y publica información verificada para conocimiento público y apoyo a los servicios de emergencia.

### Stack Tecnológico Principal

- **Backend**: PHP 8.3 / Symfony 7, Doctrine ORM, PostgreSQL 16 + PostGIS
- **Frontend**: Next.js 15 / React 19 / TypeScript, Tailwind CSS, NextAuth.js
- **Infraestructura**: AWS (ECS Fargate, RDS, ElastiCache, S3, CloudFront, SQS, Rekognition), Docker, Terraform, GitHub Actions
- **IA/ML**: AWS Rekognition, Google Vision, Hive Moderation, MobileNet v2 (fallback local con ONNX Runtime)
- **Mensajería**: Symfony Messenger con transportes separados por prioridad

### Principios Arquitectónicos

1. **Seguridad pública primero**: La arquitectura prioriza la disponibilidad y rapidez de validación de reportes
2. **Privacidad por diseño**: RGPD desde la fase de arquitectura, no como capa añadida posterior
3. **Degradación graceful**: El sistema nunca se detiene por fallos de dependencias externas
4. **Escalabilidad horizontal**: Componentes stateless y escalables horizontalmente
5. **Observabilidad**: Cada componente expone métricas, logs estructurados y health checks

### Estado del Proyecto

- **Fase actual**: Desarrollo MVP (Q4 2024 - Q1 2025)
- **Próximos hitos**:
  - [ ] Lanzamiento beta cerrada (100 usuarios) — Q1 2025
  - [ ] Lanzamiento público en Galicia — Q2 2025
  - [ ] Integración con servicios de emergencia de la Xunta — Q3 2025
  - [ ] Expansión a otras comunidades autónomas — Q1 2026

---

## Enlaces Útiles

| Recurso | URL |
|---|---|
| Repositorio GitHub | `https://github.com/lume-galicia/lume-galicia` |
| Producción | `https://lumegalicia.gal` |
| API Producción | `https://api.lumegalicia.gal` |
| Staging | `https://staging.lumegalicia.gal` |
| API Staging | `https://api.staging.lumegalicia.gal` |
| AWS Console | `https://console.aws.amazon.com` |
| CloudWatch Dashboards | `https://eu-west-1.console.aws.amazon.com/cloudwatch` |

---

## Glosario

| Término | Definición |
|---|---|
| **IRDI** | Índice de Riesgo Diario de Incendio — indicador compuesto calculado por municipio |
| **EXIF** | Exchangeable Image File Format — metadatos incrustados en imágenes digitales (GPS, timestamp, dispositivo) |
| **FIRMS** | Fire Information for Resource Management System — sistema de detección de fuegos activos de la NASA basado en satélites MODIS y VIIRS |
| **Sentinel-2** | Satélite del programa Copernicus de la ESA que proporciona imágenes multiespectrales cada 5 días |
| **PostGIS** | Extensión espacial para PostgreSQL que añade soporte para objetos geográficos y funciones de análisis espacial |
| **GiST** | Generalized Search Tree — tipo de índice en PostgreSQL optimizado para datos geométricos y espaciales |
| **JWT** | JSON Web Token — estándar para transmitir claims de autenticación entre partes como objeto JSON firmado |
| **RGPD / GDPR** | Reglamento General de Protección de Datos — normativa europea sobre protección de datos personales |
| **DPO** | Data Protection Officer / Delegado de Protección de Datos |
| **DLQ** | Dead Letter Queue — cola donde van mensajes que no pudieron procesarse tras repetidos intentos |
| **ADR** | Architecture Decision Record — registro de decisión arquitectónica |
| **ECS** | Elastic Container Service — servicio de orquestación de contenedores de AWS |
| **ALB** | Application Load Balancer — balanceador de carga de capa 7 de AWS |
| **SQS** | Simple Queue Service — servicio de colas de mensajes de AWS |
| **WAF** | Web Application Firewall — firewall de aplicaciones web de AWS |
| **CDN** | Content Delivery Network — red de distribución de contenido |

---

*Documentación mantenida por el Equipo de Arquitectura de Lume Galicia.*  
*Última actualización: 25 de noviembre de 2024.*
