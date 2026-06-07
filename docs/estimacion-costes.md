# Estimación de Costes Operativos — Lume Galicia

**Versión:** 1.0  
**Fecha:** 2024-11-25  
**Autores:** Equipo de Arquitectura y Finanzas  
**Público:** Stakeholders, CTO, Dirección

---

## 1. Resumen Ejecutivo

Lume Galicia está diseñado para operar con costes mensuales contenidos durante la fase MVP, con una arquitectura que permite escalar gradualmente según el crecimiento de usuarios y reportes. El coste mensual estimado para el MVP (hasta 1.000 reportes/mes, <5.000 usuarios registrados) es de aproximadamente **120€/mes**.

Este documento detalla el desglose por servicio, supuestos de uso y escenarios de escalado.

---

## 2. Escenario MVP (Año 1)

### 2.1 Supuestos

| Métrica | Valor MVP |
|---|---|
| Usuarios registrados | 5.000 |
| Usuarios activos mensuales | 1.000 |
| Reportes mensuales | 1.000 |
| Imágenes por reporte (media) | 2.5 |
| Tamaño medio de imagen (compresión) | 2 MB |
| Almacenamiento acumulado imágenes (1 año) | ~180 GB |
| Egress datos mensual (CDN) | 500 GB |
| Zona de disponibilidad | Single-AZ (sin Multi-AZ) |
| Entorno | 1 entorno (producción) |

### 2.2 Desglose de costes mensuales

#### Computación — AWS ECS Fargate

| Servicio | Configuración | Instancias | Coste unitario/mes | Coste total/mes |
|---|---|---|---|---|
| API Symfony (web) | 0.5 vCPU, 1 GB RAM | 1 | ~12€ | **12€** |
| Symfony Workers | 1 vCPU, 2 GB RAM | 2 | ~24€ c/u | **48€** |
| ML Fallback Model | 0.25 vCPU, 512 MB RAM | 0-1 (escalado a 0) | ~8€ | **~4€** (media) |
| **Subtotal computación** | | | | **~64€** |

**Nota sobre el ML Fallback**: El contenedor del modelo local MobileNet escala a 0 cuando no está en uso (estado normal). Estimamos que el circuit breaker se activa <5% del tiempo, resultando en un coste medio de ~4€/mes.

#### Base de datos — AWS RDS PostgreSQL

| Configuración | Coste mensual |
|---|---|
| RDS PostgreSQL 16, t3.medium (2 vCPU, 4 GB RAM) | ~38€ |
| Almacenamiento gp3, 50 GB | ~4€ |
| Backup storage (snapshots automáticos diarios, 35 días retención) | ~8€ |
| Transferencia de datos (mínima, dentro de la misma AZ) | ~2€ |
| **Subtotal base de datos** | **~52€** |

**Nota**: Single-AZ para MVP. Si se activa Multi-AZ para alta disponibilidad, el coste se duplica (~104€/mes).

#### Caché — AWS ElastiCache Redis

| Configuración | Coste mensual |
|---|---|
| ElastiCache Redis, t3.micro (0.5 vCPU, 0.5 GB RAM) | ~12€ |
| **Subtotal caché** | **~12€** |

#### Almacenamiento y CDN — AWS S3 + CloudFront

| Concepto | Volumen estimado | Coste |
|---|---|---|
| Almacenamiento S3 (Standard, 180 GB acumulado) | 180 GB | ~4€ |
| Peticiones S3 (PUT/GET) | ~10.000/mes | <1€ |
| CloudFront egress (500 GB/mes) | 500 GB | ~6€ |
| CloudFront requests | ~50.000/mes | <1€ |
| **Subtotal almacenamiento** | | **~10€** |

#### Colas de mensajería — AWS SQS

| Concepto | Coste |
|---|---|
| SQS FIFO, 3 colas. ~50.000 peticiones/mes | <2€ |
| **Subtotal mensajería** | **~2€** |

**Nota**: Las colas SQS FIFO facturan por número de peticiones API. Con ~50.000 mensajes/mes entre las 3 colas, el coste es negligible.

#### IA y Visión Artificial

| Servicio | Uso estimado | Coste unitario | Coste mensual |
|---|---|---|---|
| AWS Rekognition (classify + detect faces + detect text) | 2.500 imágenes/mes | ~$0.001/imagen | **~2.50€** |
| Google Vision API (análisis secundario) | 2.500 imágenes/mes | ~$0.0015/imagen | **~3.75€** |
| Hive Moderation API | 2.500 imágenes/mes | ~$0.001/imagen | **~2.50€** |
| **Subtotal IA** | | | **~9€** |

**Nota**: Costes calculados con los precios de tier estándar de cada proveedor. El coste real puede variar según el tier de uso (free tier, descuentos por volumen).

#### Otros servicios AWS

| Servicio | Coste mensual |
|---|---|
| Application Load Balancer (ALB) | ~20€ |
| CloudWatch Logs (30 días retención, ~5 GB/mes) | ~3€ |
| Secrets Manager (5 secretos) | ~3€ |
| WAF (Web ACL + reglas) | ~8€ |
| Route 53 (zona DNS pública) | ~1€ |
| NAT Gateway (1 instancia) | ~32€ |
| **Subtotal otros** | **~67€** |

**Nota sobre NAT Gateway**: Representa un coste fijo significativo. Si se usa VPC con endpoints de VPC para S3, DynamoDB y otros servicios AWS, el tráfico hacia esos servicios no pasa por NAT Gateway, reduciendo costes. En MVP se asume 1 NAT Gateway para tráfico externo (APIs de IA, FIRMS).

### 2.3 Resumen MVP

| Categoría | Coste mensual estimado | % del total |
|---|---|---|
| Computación (ECS) | 64€ | 30% |
| Base de datos (RDS) | 52€ | 24% |
| Otros servicios AWS (ALB, WAF, NAT GW, etc.) | 67€ | 31% |
| Caché (Redis) | 12€ | 6% |
| Almacenamiento + CDN (S3 + CloudFront) | 10€ | 5% |
| IA / Visión Artificial | 9€ | 4% |
| Colas (SQS) | 2€ | 1% |
| **TOTAL** | **~216€/mes** | **100%** |

**Ajuste de la estimación inicial**: La estimación inicial de ~120€/mes no consideraba servicios de infraestructura de red (NAT Gateway, ALB). Con estos incluidos, la estimación realista del MVP es **~216€/mes** (~2.600€/año).

---

## 3. Escenarios de Escalado

### 3.1 Escenario B: Crecimiento moderado (Año 1-2)

| Métrica | Valor |
|---|---|
| Usuarios registrados | 20.000 |
| Reportes mensuales | 5.000 |
| Imágenes mensuales | 12.500 |
| Entornos | producción + staging |

| Componente | Cambio | Coste adicional |
|---|---|---|
| API ECS | 2 instancias (load balancing) | +12€ |
| Workers ECS (high) | 3 instancias | +24€ |
| Workers ECS (standard) | 3 instancias (autoescala) | +24€ |
| RDS | t3.medium → t3.large (más memoria para PostGIS) | +34€ |
| Redis | t3.micro → t3.small | +10€ |
| IA/ML | Mayor volumen de imágenes | +25€ |
| Staging environment | Entorno reducido (50% prod) | +100€ |
| **Total escenario B** | | **~445€/mes** |

### 3.2 Escenario C: Escala regional (Año 2-3)

| Métrica | Valor |
|---|---|
| Usuarios registrados | 100.000 |
| Reportes mensuales | 25.000 |
| Imágenes mensuales | 62.500 |

| Componente | Cambio | Coste |
|---|---|---|
| API ECS | 3 instancias (1 vCPU, 2 GB c/u) | ~72€ |
| Workers ECS | 8 instancias combinadas | ~192€ |
| RDS | t3.xlarge + Multi-AZ | ~280€ |
| Redis | m5.large | ~120€ |
| Almacenamiento + CDN | 5 TB egress | ~60€ |
| IA/ML | Alto volumen con descuentos por volumen | ~75€ |
| NAT Gateway | 2 AZs | ~64€ |
| ALB | Mayor tráfico | ~30€ |
| **Total escenario C** | | **~893€/mes** |

### 3.3 Escenario D: Incendio masivo (pico de 24-48h)

Durante un evento de incendios masivos, los costes pueden multiplicarse temporalmente:

| Componente | Multiplicador | Coste durante pico (48h) |
|---|---|---|
| Workers ECS | x3 (escalado automático a 6 workers) | ~5€ extra |
| IA/ML (imágenes) | x5 (1.250 imágenes en 48h vs 80/día normal) | ~3€ extra |
| SQS | x10 mensajes | <1€ extra |
| **Coste adicional del pico** | | **~9€** |

Este coste adicional es insignificante comparado con el beneficio social de una detección temprana efectiva.

---

## 4. Optimizaciones de Coste

### 4.1 Implementadas en el diseño

| Optimización | Impacto |
|---|---|
| **ML Fallback escala a 0**: El contenedor del modelo local solo consume recursos cuando el circuit breaker está activo | Ahorro ~4€/mes vs mantenerlo siempre encendido |
| **Doctrine transport en desarrollo**: Sin coste de SQS en entorno local | Ahorro en desarrollo |
| **Imágenes comprimidas antes de upload**: Reduce almacenamiento S3 y egress CDN | Ahorro ~15% en costes S3/CDN |
| **Single-AZ en MVP**: Reduce RDS a la mitad vs Multi-AZ | Ahorro ~52€/mes |
| **Procesamiento asíncrono**: Workers independientes permiten escalar solo lo necesario, no la API completa | Ahorro ~30% vs escalar todo junto |
| **Caché agresiva en API**: Reduce consultas a RDS y por tanto necesidad de instancia más grande | Ahorro ~20% en RDS |

### 4.2 Futuras optimizaciones (no incluidas en MVP)

| Optimización | Descripción | Ahorro estimado |
|---|---|---|
| **Reserved Instances (RDS, ElastiCache)** | Compromiso 1 año, pago upfront parcial | 30-40% en BD y Redis |
| **Savings Plans (ECS Fargate)** | Compromiso de gasto compute | 20-30% en ECS |
| **S3 Intelligent Tiering** | Mueve imágenes antiguas a tier más barato automáticamente | 20-30% en almacenamiento S3 |
| **CloudFront Reserved Capacity** | Compromiso de tráfico mínimo mensual | 15-25% en CDN |
| **VPC Endpoints en lugar de NAT Gateway** | Tráfico a S3, SQS, Rekognition no pasa por NAT | ~32€/mes |
| **Procesamiento batch con Spot Instances** | Para tareas no urgentes de ML | ~10% en compute |
| **Caché de resultados de IA** | No re-procesar imágenes duplicadas con Rekognition | ~15% en costes IA |

---

## 5. Costes No Incluidos

Los siguientes costes no están incluidos en esta estimación y deben presupuestarse aparte:

| Concepto | Motivo de exclusión |
|---|---|
| **Dominio lumegalicia.gal** | ~20€/año. No incluido por ser coste fijo y mínimo. |
| **Certificados SSL** | Gratuitos con AWS Certificate Manager (ACM). |
| **Herramientas de desarrollo** | GitHub Team (~4€/usuario/mes). Depende del tamaño del equipo, no de la infraestructura. |
| **Monitorización externa** | PagerDuty, Sentry, Datadog (si se adoptan). Se asume CloudWatch como opción base gratuita/incluida. |
| **Personal** | Salarios del equipo de desarrollo, operaciones y moderación. |
| **Formación** | Cursos, certificaciones, conferencias. |
| **Marketing y comunicación** | Campañas de difusión a la ciudadanía gallega. |
| **Soporte jurídico / DPO** | Asesoría legal para cumplimiento RGPD continuado. |
| **Seguro de responsabilidad civil** | Cobertura por posibles incidencias derivadas de la plataforma. |

---

## 6. Comparativa con Alternativas

### 6.1 ¿Por qué no serverless (Lambda + API Gateway + DynamoDB)?

Una arquitectura completamente serverless podría reducir costes en el arranque inicial pero:

- **PostGIS es difícil en serverless**: Aurora Serverless v2 soporta PostgreSQL y PostGIS, pero tiene costes base más altos (~50€/mes mínimo) y latencia de arranque en frío
- **Procesamiento de imágenes**: Lambda tiene límite de 15 minutos de ejecución y 10 GB de almacenamiento temporal. Procesar imágenes grandes con modelos ML puede exceder estos límites
- **Costes impredecibles en picos**: Un pico masivo de reportes podría disparar el coste de Lambda mucho más allá que ECS Fargate con autoescalado controlado
- **Symfony Messenger**: El modelo de workers de larga duración de Messenger encaja mejor con ECS que con Lambda

### 6.2 ¿Por qué no un VPS tradicional (Hetzner, DigitalOcean)?

Un VPS de 20-30€/mes podría ejecutar toda la aplicación. Descartado para MVP porque:

- **Escalabilidad**: En picos de incendios, no se puede escalar horizontalmente sin intervención manual
- **Servicios gestionados AWS**: RDS (backups automáticos, point-in-time recovery), ElastiCache, SQS, Rekognition — implementarlos on-premise o en VPS requiere mucho más esfuerzo operativo
- **Cumplimiento**: AWS ofrece certificaciones de cumplimiento (GDPR, ISO 27001) que un VPS autogestionado requeriría implementar manualmente

---

## 7. Proyección Anual (MVP)

| Mes | Reportes | Usuarios | Coste mensual estimado |
|---|---|---|---|
| 1 | 200 | 500 | 216€ |
| 2 | 300 | 800 | 216€ |
| 3 | 400 | 1.200 | 220€ |
| 4 | 500 | 1.800 | 220€ |
| 5 | 600 | 2.500 | 225€ |
| 6 | 700 | 3.000 | 225€ |
| 7 (verano) | 2.000 | 4.000 | 280€ |
| 8 (verano) | 2.500 | 4.500 | 300€ |
| 9 (verano) | 2.000 | 5.000 | 280€ |
| 10 | 800 | 5.200 | 230€ |
| 11 | 700 | 5.500 | 230€ |
| 12 | 600 | 5.800 | 225€ |
| **TOTAL ANUAL** | | | **~2.870€** |

Los meses de verano (julio-septiembre) concentran la mayor parte de los reportes debido a la temporada de incendios forestales en Galicia. El autoescalado de ECS absorbe estos picos sin requerir dimensionamiento para el peor caso todo el año.

---

## 8. Resumen de Costes de Infraestructura por Etapa

| Etapa | Periodo | Coste mensual medio | Coste anual |
|---|---|---|---|
| **MVP** | Año 1 | ~220€ | ~2.640€ |
| **Crecimiento moderado** | Año 2 | ~445€ | ~5.340€ |
| **Escala regional** | Año 3 | ~893€ | ~10.716€ |

---

## 9. Estrategia de Financiación

### 9.1 Subvenciones y ayudas públicas aplicables

Al ser un proyecto de interés público para Galicia, Lume Galicia puede optar a:

- **Subvenciones de la Xunta de Galicia**: Programas de innovación tecnológica para protección civil
- **Fondos Europeos Next Generation**: Digitalización de servicios públicos, prevención de catástrofes naturales
- **Programa Copernicus**: Financiación de la UE para proyectos que usen datos satelitales del programa Copernicus
- **Fundaciones medioambientales**: Entidades privadas con programas de prevención de incendios

### 9.2 Modelo de sostenibilidad a largo plazo

- Convenio con la Xunta de Galicia para el servicio de monitorización
- API de datos agregados para aseguradoras y entidades de análisis de riesgos
- Colaboración con universidades gallegas para investigación con datos anonimizados

---

## 10. Referencias

- [AWS Pricing Calculator](https://calculator.aws/)
- [Amazon ECS Fargate Pricing](https://aws.amazon.com/fargate/pricing/)
- [Amazon RDS for PostgreSQL Pricing](https://aws.amazon.com/rds/postgresql/pricing/)
- [Amazon ElastiCache Pricing](https://aws.amazon.com/elasticache/pricing/)
- [Amazon S3 Pricing](https://aws.amazon.com/s3/pricing/)
- [Amazon CloudFront Pricing](https://aws.amazon.com/cloudfront/pricing/)
- [Amazon SQS Pricing](https://aws.amazon.com/sqs/pricing/)
- [AWS Rekognition Pricing](https://aws.amazon.com/rekognition/pricing/)
- [Google Cloud Vision Pricing](https://cloud.google.com/vision/pricing)
