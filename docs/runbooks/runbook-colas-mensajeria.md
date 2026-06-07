# Runbook: Gestión de Colas de Symfony Messenger

**Versión:** 1.0  
**Última actualización:** 2024-11-25  
**Propietario:** Equipo de Operaciones  
**DevOps severity:** SEV3 (Media) — Operaciones rutinarias  
**ADR de referencia:** [ADR 0003 — Transportes separados por prioridad](../adr/0003-estrategia-colas-mensajeria.md)

---

## 1. Descripción

Lume Galicia utiliza Symfony Messenger con tres transportes de colas independientes para el procesamiento asíncrono de reportes. Este runbook describe las operaciones habituales y de emergencia sobre dichas colas.

### 1.1 Transportes definidos

| Nombre interno | Propósito | Prioridad | Workers en producción |
|---|---|---|---|
| `scoring_high_priority` | Validación urgente de reportes (corroboración satelital, EXIF, IA) | Crítica | Mínimo 2 |
| `scoring_standard` | Validación estándar + anonimización de imágenes | Normal | Mínimo 2 (autoescala 2-8) |
| `post_publication_watcher` | Monitorización periódica post-publicación | Baja | Mínimo 1 (autoescala 1-4) |

En desarrollo local, los tres transportes usan Doctrine (tablas en PostgreSQL). En producción, los tres transportes usan Amazon SQS FIFO.

---

## 2. Comandos de Symfony Messenger

Todos los comandos se ejecutan desde el contenedor de la API. Para acceder:

```bash
# Desde ECS (producción)
aws ecs execute-command \
  --cluster lume-galicia-cluster \
  --task <TASK_ID> \
  --container lume-galicia-api \
  --command "/bin/bash" \
  --interactive \
  --region eu-west-1

# En desarrollo local
docker compose exec api bash
```

### 2.1 Ver mensajes pendientes en cada transporte

```bash
# Estadísticas completas de todos los transportes
php bin/console messenger:stats

# Output de ejemplo:
# ┌──────────────────────────────┬──────────┬──────────┬──────────────┐
# │ Transporte                   │ Pendientes│ Fallidos │ Procesando   │
# ├──────────────────────────────┼──────────┼──────────┼──────────────┤
# │ scoring_high_priority        │ 3        │ 0        │ 2            │
# │ scoring_standard             │ 17       │ 1        │ 2            │
# │ post_publication_watcher     │ 42       │ 0        │ 1            │
# └──────────────────────────────┴──────────┴──────────┴──────────────┘
```

### 2.2 Consumir mensajes de colas específicas

```bash
# Consumir todas las colas (desarrollo local, no recomendado en prod)
php bin/console messenger:consume scoring_high_priority scoring_standard post_publication_watcher

# Consumir solo cola de alta prioridad
php bin/console messenger:consume scoring_high_priority

# Consumir con límite de mensajes (útil para debug)
php bin/console messenger:consume scoring_standard --limit=5

# Consumir con timeout de memoria (evita memory leaks en workers longevos)
php bin/console messenger:consume scoring_standard --memory-limit=128M

# Consumir con timeout de tiempo (worker se reinicia cada N segundos)
php bin/console messenger:consume scoring_standard --time-limit=3600
```

### 2.3 Gestionar mensajes fallidos

Symfony Messenger almacena mensajes que han fallado repetidamente en un transporte de "fallos" (Dead Letter Queue lógica en BD o SQS DLQ real).

```bash
# Ver mensajes fallidos
php bin/console messenger:failed:show

# Output de ejemplo:
# ┌────┬──────────────────────────────────┬──────────────────────────┬─────────────────────┐
# │ ID │ Clase                            │ Error                     │ Fecha               │
# ├────┼──────────────────────────────────┼──────────────────────────┼─────────────────────┤
# │ 1  │ HighPriorityScoringMessage       │ App\Exception\Rekognition │ 2024-11-25 10:32    │
# │    │                                  │ \TemporaryFailureException│                     │
# │ 2  │ StandardScoringMessage           │ Doctrine\DBAL\Exception\  │ 2024-11-25 10:15    │
# │    │                                  │ ConnectionException       │                     │
# │ 3  │ PostPublicationWatcherMessage    │ App\Exception\Satellite   │ 2024-11-25 09:50    │
# │    │                                  │ \DataUnavailableException │                     │
# └────┴──────────────────────────────────┴──────────────────────────┴─────────────────────┘

# Ver detalle de un mensaje fallido específico
php bin/console messenger:failed:show 1 --stats

# Reintentar un mensaje fallido específico
php bin/console messenger:failed:retry 1

# Reintentar todos los mensajes fallidos (¡con precaución en producción!)
php bin/console messenger:failed:retry --all

# Eliminar un mensaje fallido (si ya no es relevante)
php bin/console messenger:failed:remove 1

# Eliminar todos los mensajes fallidos
php bin/console messenger:failed:remove --all
```

---

## 3. Procedimientos Operativos

### 3.1 Cómo ver la profundidad de colas SQS (producción)

```bash
# Ver número de mensajes disponibles en cada cola
aws sqs get-queue-attributes \
  --queue-url "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-scoring-high.fifo" \
  --attribute-names ApproximateNumberOfMessages ApproximateNumberOfMessagesNotVisible \
  --region eu-west-1

# Para las tres colas
for queue in lume-scoring-high.fifo lume-scoring-standard.fifo lume-watcher.fifo; do
  echo "=== $queue ==="
  aws sqs get-queue-attributes \
    --queue-url "https://sqs.eu-west-1.amazonaws.com/123456789012/$queue" \
    --attribute-names ApproximateNumberOfMessages ApproximateNumberOfMessagesNotVisible \
    --region eu-west-1
done
```

### 3.2 Mover mensajes entre colas (emergencia)

En situación de incendios masivos, puede ser necesario redirigir mensajes de `scoring_standard` a `scoring_high_priority` para acelerar su procesamiento.

```bash
# Reenrutar todos los mensajes pendientes de standard a high_priority
php bin/console messenger:reroute --from=scoring_standard --to=scoring_high_priority

# Reenrutar solo mensajes específicos (por clase de mensaje)
php bin/console messenger:reroute \
  --from=scoring_standard \
  --to=scoring_high_priority \
  --class="App\Message\StandardScoringMessage"

# En producción con SQS, para mover mensajes manualmente:
# 1. Leer mensajes de la cola origen (sin borrarlos aún)
aws sqs receive-message \
  --queue-url "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-scoring-standard.fifo" \
  --max-number-of-messages 10 \
  --visibility-timeout 60 \
  --region eu-west-1

# 2. Enviar cada mensaje a la cola destino
aws sqs send-message \
  --queue-url "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-scoring-high.fifo" \
  --message-body '<mensaje_json>' \
  --message-group-id "emergency-reroute" \
  --region eu-west-1

# 3. Borrar de la cola origen
aws sqs delete-message \
  --queue-url "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-scoring-standard.fifo" \
  --receipt-handle "<RECEIPT_HANDLE>" \
  --region eu-west-1
```

### 3.3 Pausar y reanudar consumidores

```bash
# Detener gracefulmente todos los workers (esperan a terminar el mensaje actual)
php bin/console messenger:stop-workers

# Detener workers de un transporte específico
# En ECS, ajustar el desiredCount del servicio a 0
aws ecs update-service \
  --cluster lume-galicia-cluster \
  --service lume-galicia-workers \
  --desired-count 0 \
  --region eu-west-1

# Reanudar workers (volver al desiredCount original)
aws ecs update-service \
  --cluster lume-galicia-cluster \
  --service lume-galicia-workers \
  --desired-count 2 \
  --region eu-west-1
```

### 3.4 Drenar la cola de baja prioridad durante picos de incendios

Cuando los recursos son escasos y hay un pico de reportes urgentes, se puede pausar temporalmente el procesamiento de la cola de baja prioridad para liberar workers:

```bash
# 1. Detener consumidores de post_publication_watcher
# (En Symfony Messenger no se puede pausar un transporte individual si los workers 
#  consumen de múltiples transportes. La solución es tener workers por transporte.)

# Verificar qué transportes están configurados en los workers actuales
aws ecs describe-task-definition \
  --task-definition lume-galicia-workers \
  --region eu-west-1 | grep MESSENGER_TRANSPORTS

# Si los workers consumen de todas las colas, la opción es:
# a) Escalar workers y confiar en que la prioridad de consumo maneje el orden
# b) Ejecutar comando personalizado que pause el watcher:
php bin/console messenger:stop-workers post_publication_watcher

# 2. Monitorear que la cola de alta prioridad se está drenando
watch -n 5 'php bin/console messenger:stats | grep high_priority'
```

### 3.5 Activar modo emergencia por incendio masivo

```bash
# Comando consolidado: modo emergencia
php bin/console app:emergency-mode --activate

# Esto realiza automáticamente:
# 1. Pausa la cola post_publication_watcher
# 2. Reduce umbrales de moderación automática (score >= 0.70 → publicación automática)
# 3. Rerutea mensajes de scoring_standard a scoring_high_priority
# 4. Aumenta timeout de workers para permitir procesamiento más largo si es necesario
# 5. Notifica en Slack #lume-incidents

# Desactivar modo emergencia cuando el pico pase
php bin/console app:emergency-mode --deactivate
```

---

## 4. Monitorización

### 4.1 Métricas clave en CloudWatch

| Métrica | Fuente | Umbral de alerta |
|---|---|---|
| `SQS/ApproximateNumberOfMessagesVisible` | SQS | >100 en `scoring_high_priority` → SEV3 |
| `SQS/ApproximateAgeOfOldestMessage` | SQS | >300s en `scoring_high_priority` → SEV2 |
| `SQS/NumberOfMessagesSent` | SQS | Monitorizar tendencia (pico inusual → investigar) |
| `Messenger/FailedMessages` | App custom metric | >0 nuevos fallos/min → SEV3 |
| `Worker/CPUUtilization` | ECS | >85% sostenido → SEV3 |
| `Worker/MemoryUtilization` | ECS | >80% → SEV3 |
| `Messenger/MessageProcessingTime` | App custom metric | p95 >60s en high_priority → SEV2 |

### 4.2 Dashboard CloudWatch personalizado

Acceder en CloudWatch → Dashboards → `LumeGalicia-Messenger-Queues`.

### 4.3 Consulta directa de métricas SQS

```bash
# Obtener métricas de los últimos 30 minutos
aws cloudwatch get-metric-statistics \
  --namespace AWS/SQS \
  --metric-name ApproximateNumberOfMessagesVisible \
  --start-time $(date -d '30 minutes ago' -u +%Y-%m-%dT%H:%M:%SZ) \
  --end-time $(date -u +%Y-%m-%dT%H:%M:%SZ) \
  --period 300 \
  --statistics Average Maximum \
  --dimensions Name=QueueName,Value=lume-scoring-high.fifo \
  --region eu-west-1
```

---

## 5. Troubleshooting de problemas comunes

### 5.1 Mensajes se acumulan en la cola y no se procesan

**Causas posibles:**
- Workers detenidos o en crash loop
- Mensaje "envenenado" que causa excepción no capturada y bloquea al worker
- Timeout de visibilidad SQS demasiado corto (<120s) para el tiempo de procesamiento real
- Base de datos lenta causando que mensajes que requieren consultas fallen por timeout

**Diagnóstico:**

```bash
# 1. Verificar que hay workers ejecutándose
aws ecs describe-services \
  --cluster lume-galicia-cluster \
  --services lume-galicia-workers \
  --region eu-west-1 \
  --query 'services[0].[desiredCount,runningCount,pendingCount]'

# 2. Verificar logs de workers
aws logs filter-log-events \
  --log-group-name /aws/ecs/lume-galicia-workers \
  --start-time $(date -d '15 minutes ago' +%s)000 \
  --filter-pattern 'ERROR\|CRITICAL\|OOM\|Killed' \
  --region eu-west-1

# 3. Verificar mensajes en dead letter queue
aws sqs get-queue-attributes \
  --queue-url "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-scoring-standard-dlq.fifo" \
  --attribute-names ApproximateNumberOfMessages \
  --region eu-west-1
```

### 5.2 Mensajes procesados más de una vez (duplicados)

**Causas:**
- Visibility timeout de SQS menor que el tiempo de procesamiento
- Worker muere (OOM, SIGKILL) antes de borrar el mensaje → SQS reenvía el mensaje
- Doctrine transport en desarrollo con transacciones incorrectas

**Solución:**
- Aumentar visibility timeout de SQS a 2x el tiempo máximo de procesamiento
- Implementar idempotencia en los handlers: verificar si el mensaje ya fue procesado (`message_id` único)
- En desarrollo con Doctrine transport: asegurar que los handlers confirman la transacción antes de borrar el mensaje

### 5.3 Worker se queda sin memoria (OOM)

**Síntomas:** Worker muere tras procesar N mensajes. Logs muestran `Allowed memory size exhausted`.

**Solución:**
```bash
# Configurar memory limit en el worker (se reinicia automáticamente al alcanzarlo)
php bin/console messenger:consume scoring_standard --memory-limit=128M

# En ECS task definition, aumentar el hard/soft memory limit:
# "memory": 2048 (hard limit en MB)
# "memoryReservation": 1536 (soft limit en MB)
```

---

## 6. Procedimiento de Purga de Colas (Emergencia Extrema)

**ADVERTENCIA**: Este procedimiento es destructivo. Solo usar si una cola se ha llenado con mensajes erróneos (ej. bug que generó 10,000 mensajes inválidos) y la única opción es purgar.

```bash
# Purga completa de una cola SQS (¡irreversible!)
aws sqs purge-queue \
  --queue-url "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-scoring-standard.fifo" \
  --region eu-west-1

# Nota: La purga tarda hasta 60 segundos. Durante ese tiempo no se pueden enviar nuevos mensajes.
# Los mensajes enviados justo antes de la purga también se eliminan.

# Registrar la purga en el log de compliance
php bin/console audit:custom-event \
  --type="queue.purged" \
  --payload='{"queue":"scoring_standard","reason":"bug:invalid_messages","purged_at":"2024-11-25T11:00:00Z"}'
```

---

## 7. Configuración de Workers en ECS (Producción)

### 7.1 Task Definition de ejemplo

```json
{
  "family": "lume-galicia-workers",
  "cpu": "1024",
  "memory": "2048",
  "containerDefinitions": [{
    "name": "lume-galicia-workers",
    "image": "123456789012.dkr.ecr.eu-west-1.amazonaws.com/lume-galicia-api:latest",
    "command": [
      "php", "bin/console", "messenger:consume",
      "scoring_high_priority", "scoring_standard", "post_publication_watcher",
      "--memory-limit=256M",
      "--time-limit=3600"
    ],
    "essential": true,
    "environment": [
      { "name": "APP_ENV", "value": "prod" },
      { "name": "MESSENGER_TRANSPORT_DSN_HIGH", "value": "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-scoring-high.fifo" },
      { "name": "MESSENGER_TRANSPORT_DSN_STANDARD", "value": "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-scoring-standard.fifo" },
      { "name": "MESSENGER_TRANSPORT_DSN_WATCHER", "value": "https://sqs.eu-west-1.amazonaws.com/123456789012/lume-watcher.fifo" }
    ],
    "logConfiguration": {
      "logDriver": "awslogs",
      "options": {
        "awslogs-group": "/aws/ecs/lume-galicia-workers",
        "awslogs-region": "eu-west-1",
        "awslogs-stream-prefix": "ecs"
      }
    }
  }]
}
```

---

## 8. Referencias

- Symfony Messenger. ["Messenger: Sync & Queued Message Handling"](https://symfony.com/doc/current/messenger.html)
- Symfony Messenger + SQS. ["Amazon SQS Bridge"](https://symfony.com/doc/current/messenger.html#amazon-sqs-transport)
- AWS SQS. ["Best Practices for Amazon SQS"](https://docs.aws.amazon.com/AWSSimpleQueueService/latest/SQSDeveloperGuide/sqs-best-practices.html)
- ADR 0003: [Transportes separados por prioridad con Symfony Messenger](../adr/0003-estrategia-colas-mensajeria.md)
