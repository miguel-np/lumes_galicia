# ADR 0003: Transportes separados por prioridad con Symfony Messenger

**Estado:** Aceptado

**Fecha:** 2024-11-17

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, Tech Leads, DevOps Team

---

## Contexto

El pipeline de procesamiento de reportes en Lume Galicia consta de varias etapas asíncronas con diferentes requisitos de latencia:

1. **Validación urgente (`scoring_high_priority`)**: Cuando un ciudadano reporta un incendio, el sistema debe ejecutar la validación cruzada con datos satelitales, EXIF, y APIs de IA de visión en menos de 60 segundos. Estos reportes son potencialmente emergencias reales donde cada minuto cuenta para la respuesta de los equipos de extinción.

2. **Validación estándar (`scoring_standard`)**: Reportes que no han sido marcados como urgentes por el sistema de triaje inicial. Pueden tolerar latencias de 3-5 minutos. Incluyen verificaciones adicionales de reputación de usuario y análisis más profundos de imágenes.

3. **Monitorización post-publicación (`post_publication_watcher`)**: Reportes ya publicados que el sistema monitoriza periódicamente (cada 15 minutos durante las primeras 2 horas) para detectar cambios mediante nuevas imágenes satelitales, corroborando evolución del incendio.

En escenarios de pico (un día de alto riesgo con múltiples incendios simultáneos), podríamos recibir cientos de reportes en minutos. Sin segregación por prioridad, los reportes urgentes compiten en la misma cola con tareas de monitorización post-publicación, y un cuello de botella en los workers podría retrasar la validación de un incendio real.

Además, los fallos en la validación de monitorización post-publicación no deben bloquear ni reintentar sobre la misma infraestructura que la validación de emergencia. Necesitamos aislamiento de fallos entre prioridades.

## Decisión

**Implementaremos tres transportes separados en Symfony Messenger, cada uno con su propia cola y consumidores dedicados.**

### Transportes definidos

| Transporte | Prioridad | Latencia objetivo | Workers dedicados (prod) | Timeout mensaje |
|---|---|---|---|---|
| `scoring_high_priority` | Crítica | <60s | Mínimo 2 | 120s |
| `scoring_standard` | Normal | <5min | Mínimo 2, escalado automático 2-8 | 300s |
| `post_publication_watcher` | Baja | <15min | Mínimo 1, escalado automático 1-4 | 600s |

### Configuración por entorno

**Desarrollo local**: Doctrine transport para todos los transportes. Symfony Messenger almacena mensajes en tablas `messenger_messages`. Sin dependencias externas, usable con `docker compose up`. Comando para consumir: `php bin/console messenger:consume scoring_high_priority scoring_standard post_publication_watcher`.

**Producción**: Amazon SQS como broker principal, con RabbitMQ como alternativa soportada. Configuración determinada por variables de entorno, permitiendo cambio sin modificar código:

```
MESSENGER_TRANSPORT_DSN_HIGH=https://sqs.eu-west-1.amazonaws.com/123456789/lume-scoring-high.fifo
MESSENGER_TRANSPORT_DSN_STANDARD=https://sqs.eu-west-1.amazonaws.com/123456789/lume-scoring-standard.fifo
MESSENGER_TRANSPORT_DSN_WATCHER=https://sqs.eu-west-1.amazonaws.com/123456789/lume-watcher.fifo
```

Las colas SQS serán de tipo FIFO para garantizar orden dentro de cada grupo de mensajes (agrupados por `report_id`).

### Enrutamiento de mensajes

Symfony Messenger enrutará los mensajes según su clase:

```php
// config/packages/messenger.yaml
framework:
    messenger:
        routing:
            'App\Message\HighPriorityScoringMessage': scoring_high_priority
            'App\Message\StandardScoringMessage': scoring_standard
            'App\Message\PostPublicationWatcherMessage': post_publication_watcher
```

En emergencia declarada (activada por el operador desde el panel de administración), los mensajes `StandardScoringMessage` pueden ser reenrutados a `scoring_high_priority` mediante un comando de consola: `php bin/console messenger:reroute --from=scoring_standard --to=scoring_high_priority`.

## Consecuencias

### Positivas

- **Aislamiento de fallos**: Si los workers de `post_publication_watcher` colapsan por una incidencia, la validación de reportes urgentes no se ve afectada. Cada transporte opera con workers independientes.
- **Escalado independiente**: En picos de incendios, podemos escalar exclusivamente los workers de `scoring_high_priority` sin desperdiciar recursos en las otras colas. En periodos de calma, los workers de monitorización pueden reducirse a 0 para ahorrar costes.
- **Observabilidad granular**: Podemos monitorizar la profundidad de cada cola, latencia p95, tasa de errores y throughput por separado en CloudWatch, permitiendo detectar problemas específicos de cada pipeline.
- **Control de flujo**: Symfony Messenger permite pausar/reanudar consumidores por transporte. Durante mantenimiento programado podemos drenar `post_publication_watcher` sin detener la validación urgente.
- **Priorización real**: Los workers de `scoring_high_priority` consumen exclusivamente de su cola; nunca compiten con mensajes de baja prioridad.
- **Simplicidad en desarrollo**: Doctrine transport permite desarrollar y testear el sistema completo sin AWS ni RabbitMQ, solo con PostgreSQL.

### Negativas

- **Complejidad operativa**: Tres transportes requieren tres conjuntos de workers, tres colas SQS (o vhosts/exchanges en RabbitMQ), tres alarmas CloudWatch, y tres configuraciones de autoescalado.
- **Duplicación de infraestructura**: En entornos pequeños, el overhead de mantener tres transportes puede ser desproporcionado. En desarrollo local esto no es problema gracias a Doctrine transport.
- **Riesgo de configuración errónea**: Si un mensaje de alta prioridad se enruta accidentalmente al transporte equivocado, podría sufrir latencia inaceptable. Mitigado con tests de integración que verifican el enrutamiento correcto por clase de mensaje.
- **Coste SQS**: Tres colas SQS FIFO tienen costes de API calls independientes. Estimado en <5€/mes adicionales, insignificante frente al coste total de infraestructura.

---

## Alternativas consideradas

### Cola única con prioridades de mensaje

Usar un solo transporte (por ejemplo RabbitMQ) con mensajes de diferentes prioridades y workers que consuman primero los de mayor prioridad.

**Descartado por**: Aunque RabbitMQ soporta prioridades, los workers comparten el mismo pool de procesos, y si un mensaje de baja prioridad ocupa un worker en procesamiento largo, bloquea la capacidad de atender mensajes urgentes. Además, SQS no soporta prioridades nativas. Finalmente, el aislamiento de fallos es inferior: un bug en un handler de baja prioridad que cause OOM mataría también a los workers que procesan emergencias si comparten proceso.

### Single transport, single worker con lógica de prioridad en aplicación

Recibir todos los mensajes en un solo worker y decidir programáticamente cuál procesar primero.

**Descartado por**: Viola el principio de responsabilidad única del transporte. El worker se convierte en un scheduler ad-hoc, añadiendo complejidad de código y dificultando la observabilidad. No ofrece aislamiento de fallos.

### AWS Step Functions para orquestación del pipeline

Usar Step Functions para coordinar las etapas del pipeline como una máquina de estados serverless.

**Descartado para MVP por**: Complejidad adicional en la definición de state machines, vendor lock-in fuerte con AWS, y dificultad para ejecutar localmente en desarrollo. Podría reconsiderarse en el futuro si el pipeline crece en complejidad de orquestación.

---

## Referencias

- Symfony Messenger. ["Multiple Transports"](https://symfony.com/doc/current/messenger.html#transports)
- Amazon SQS. ["FIFO Queues"](https://docs.aws.amazon.com/AWSSimpleQueueService/latest/SQSDeveloperGuide/FIFO-queues.html)
- Symfony Messenger + SQS integration. ["Amazon SQS Bridge"](https://symfony.com/doc/current/messenger.html#amazon-sqs)
