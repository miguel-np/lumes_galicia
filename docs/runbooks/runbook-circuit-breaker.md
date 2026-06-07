# Runbook: Activación del Circuit Breaker de APIs de Visión

**Versión:** 1.0  
**Última actualización:** 2024-11-25  
**Propietario:** Equipo de Operaciones + Equipo IA/ML  
**Severidad del evento:** SEV2 (Alta)  
**ADR de referencia:** [ADR 0007 — Circuit breaker con fallback a modelo local de emergencia](../adr/0007-circuit-breaker-modelo-local.md)

---

## 1. Descripción del Evento

El circuit breaker de Lume Galicia protege al sistema contra fallos en tres APIs externas de visión artificial: AWS Rekognition, Google Vision API y Hive Moderation API. Cuando la tasa de errores de cualquiera de estas APIs supera el 30% en una ventana deslizante de 5 minutos, el circuit breaker correspondiente se activa (estado `OPEN`) y el sistema redirige automáticamente las peticiones al modelo local MobileNet de fallback.

Este runbook describe el procedimiento a seguir cuando se recibe una alerta de activación del circuit breaker.

---

## 2. Síntomas y Detección

### 2.1 Alertas automáticas

- **Alerta CloudWatch**: `lume-cb-activated` se dispara cuando cualquier circuit breaker pasa a estado `OPEN`
- **Notificación PagerDuty**: El on-call recibe una alerta con el título `Circuit Breaker ACTIVATED: {api_name}`
- **Notificación Slack**: Mensaje automático en `#lume-incidents` con detalles:
  ```
  ⚠️ Circuit Breaker ACTIVADO
  API: AWS Rekognition
  Error rate: 42% (21/50 requests failed in last 5 min)
  Estado: OPEN → Modelo local MobileNet activado como fallback
  Timestamp: 2024-11-25T10:35:22+00:00
  ```

### 2.2 Síntomas visibles

- Los reportes pueden tener puntuaciones de confianza más bajas de lo normal (score multiplicado por 0.8)
- Las imágenes anonimizadas pueden mostrar blur de menor calidad o áreas no procesadas
- Los moderadores pueden notar un aumento de reportes con flag `NEEDS_MANUAL_REVIEW`
- El dashboard de CloudWatch muestra `cb_state` = 1 (OPEN) para el breaker afectado

### 2.3 Verificación manual desde consola

```bash
# Verificar estado de todos los circuit breakers
php bin/console app:circuit-breaker:status

# Output esperado durante el incidente:
# ┌──────────────────────────┬─────────┬──────────┬─────────────────────┐
# │ API                      │ Estado  │ Error %  │ Tiempo en OPEN      │
# ├──────────────────────────┼─────────┼──────────┼─────────────────────┤
# │ aws_rekognition          │ OPEN    │ 42%      │ 3 min 15 seg        │
# │ google_vision            │ CLOSED  │ 2%       │ -                   │
# │ hive_moderation          │ CLOSED  │ 5%       │ -                   │
# └──────────────────────────┴─────────┴──────────┴─────────────────────┘
```

---

## 3. Diagnóstico

### 3.1 Determinar la causa raíz

Ejecutar los siguientes diagnósticos en paralelo para identificar qué está causando los fallos:

#### A) Verificar conectividad a la API desde nuestra VPC

```bash
# Probar endpoint de AWS Rekognition desde el contenedor API
curl -v -X POST \
  https://rekognition.eu-west-1.amazonaws.com/ \
  -H "Content-Type: application/x-amz-json-1.1" \
  -H "X-Amz-Target: RekognitionService.DetectLabels" \
  -d '{"Image":{"S3Object":{"Bucket":"test","Name":"test.jpg"}},"MaxLabels":1}' \
  --connect-timeout 5 --max-time 10

# Si timeout o conexión rechazada → posible problema de red VPC, NAT Gateway, o interrupción regional AWS
# Si respuesta con error de autenticación → posible problema de credenciales IAM
# Si respuesta con error de rate limit → excedimos cuota de API calls
```

#### B) Verificar credenciales IAM

```bash
# Verificar que las credenciales IAM de ECS Task Role son válidas
aws sts get-caller-identity --region eu-west-1

# Verificar estado del rol IAM (¿ha caducado? ¿fue modificado?)
aws iam get-role --role-name lume-galicia-ecs-task-role --region eu-west-1
```

#### C) Verificar logs de errores en CloudWatch

```bash
# Ver últimos errores relacionados con la API caída
aws logs filter-log-events \
  --log-group-name /aws/ecs/lume-galicia-workers \
  --start-time $(date -d '30 minutes ago' +%s)000 \
  --filter-pattern 'Rekognition' \
  --region eu-west-1

# Buscar patrones de error específicos comunes:
# - "RequestTimeout" → latencia alta de la API
# - "ThrottlingException" → rate limit excedido
# - "AccessDeniedException" → problema de permisos IAM
# - "InternalServerError" → error del lado de AWS
# - "ServiceUnavailableException" → servicio AWS caído
```

#### D) Verificar estado del servicio AWS (si es Rekognition)

```bash
# Consultar AWS Health Dashboard
aws health describe-events \
  --filter '{"services":["REKOGNITION"],"regions":["eu-west-1"],"eventStatusCodes":["open","upcoming"]}' \
  --region eu-west-1

# También consultar manualmente: https://health.aws.amazon.com/health/status
```

#### E) Verificar Google Vision API (si es Google Vision)

```bash
# Probar endpoint de Google Vision
curl -X POST \
  "https://vision.googleapis.com/v1/images:annotate?key=${GOOGLE_API_KEY}" \
  -H "Content-Type: application/json" \
  -d '{"requests":[{"image":{"source":{"imageUri":"gs://test/test.jpg"}},"features":[{"type":"LABEL_DETECTION","maxResults":1}]}]}' \
  --connect-timeout 5 --max-time 10

# Verificar cuota de API en Google Cloud Console → APIs & Services → Quotas
```

#### F) Verificar Hive Moderation API

```bash
curl -X GET \
  "https://api.thehive.ai/api/v2/task/${TASK_ID}" \
  -H "Authorization: Token ${HIVE_API_KEY}" \
  --connect-timeout 5 --max-time 10
```

### 3.2 Categorizar el fallo

Basado en los diagnósticos anteriores, categorizar:

| Categoría | Síntomas | Acción |
|---|---|---|
| **Interrupción regional del proveedor** | AWS Health muestra evento activo. Respuesta `ServiceUnavailable` o timeout en TCP | Esperar a que el proveedor resuelva (el modelo local mantiene el servicio). Notificar a stakeholders. |
| **Rate limit excedido** | `ThrottlingException` o HTTP 429. El breaker se activó por pico de tráfico | Aumentar cuota de API si es posible. Contactar al equipo de IA para investigar por qué se excedió. |
| **Error de autenticación IAM** | `AccessDeniedException` o `InvalidSignatureException`. Coincide con rotación de claves reciente | Restaurar credenciales IAM correctas. Actualizar secrets en AWS Secrets Manager. |
| **Problema de red VPC** | Timeout TCP en todas las APIs externas | Verificar NAT Gateway, Internet Gateway, rutas de la VPC. Posible problema de conectividad a internet desde subredes privadas. |
| **Error de código (nuestro)** | Errores 4xx en nuestra lógica, no en la API externa | Revisar últimos deploys. Posible bug introducido en el código que construye las peticiones. Evaluar rollback. |

---

## 4. Acciones Durante el Incidente

### 4.1 Verificar que el modelo local está funcionando

```bash
# Verificar que el contenedor ML fallback está en ejecución
aws ecs describe-services \
  --cluster lume-galicia-cluster \
  --services lume-galicia-ml-fallback \
  --region eu-west-1 \
  --query 'services[0].[desiredCount,runningCount]'

# Si runningCount = 0, forzar arranque
aws ecs update-service \
  --cluster lume-galicia-cluster \
  --service lume-galicia-ml-fallback \
  --desired-count 1 \
  --region eu-west-1

# Probar el modelo local directamente
curl -X POST http://lume-galicia-ml-fallback.lume-galicia.local:8080/infer \
  -H "Content-Type: application/json" \
  -d '{"image": "<base64_image_data>", "task": "smoke_detection"}'
```

### 4.2 Notificar al equipo de IA/ML

```bash
# Enviar mensaje en Slack
# /msg #lume-ml-team
# ⚠️ Circuit Breaker activado: aws_rekognition
# Modelo local MobileNet asumiendo carga de clasificación y anonimización.
# Error rate: 42%. Causa probable: [categoría diagnosticada].
# Necesitamos evaluar precisión del modelo local y plan de acción si la interrupción se prolonga.
```

### 4.3 Comunicar estado a stakeholders

Enviar actualización en `#lume-status`:

```
📢 Incidencia SEV2 — Circuit Breaker de {API} activado
Inicio: 2024-11-25T10:35 UTC
Estado: Modelo local de fallback operativo. Servicio funcionando con degradación.
Impacto: Puntuaciones de confianza reducidas (~15-20% menos precisión). Aumento de reportes en cola de revisión manual.
Acción: Equipo investigando causa raíz. Próxima actualización en 30 min.
```

### 4.4 Acciones según categoría

#### Interrupción regional del proveedor

- Monitorizar AWS Health Dashboard para actualizaciones
- No realizar cambios en nuestra infraestructura
- Preparar comunicación para usuarios si la interrupción dura >2 horas
- El sistema se recupera automáticamente cuando la API externa vuelve

#### Rate limit excedido

```bash
# Verificar límites actuales de Rekognition
aws service-quotas get-service-quota \
  --service-code rekognition \
  --quota-code L-5E4A8B4E \
  --region eu-west-1

# Si es necesario, solicitar aumento de cuota
aws service-quotas request-service-quota-increase \
  --service-code rekognition \
  --quota-code L-5E4A8B4E \
  --desired-value 100.0 \
  --region eu-west-1
```

#### Error de autenticación IAM

```bash
# Actualizar secreto en Secrets Manager (si se rotaron claves accidentalmente)
aws secretsmanager update-secret \
  --secret-id lume-galicia/rekognition/credentials \
  --secret-string '{"access_key":"...","secret_key":"..."}' \
  --region eu-west-1

# Forzar redeploy de workers para que carguen nuevas credenciales
aws ecs update-service \
  --cluster lume-galicia-cluster \
  --service lume-galicia-workers \
  --force-new-deployment \
  --region eu-west-1
```

---

## 5. Resolución Automática (Rollback del Circuit Breaker)

El circuit breaker está diseñado para recuperarse automáticamente:

1. Tras 2 minutos en estado `OPEN`, pasa a `HALF_OPEN`
2. En `HALF_OPEN`, 1 de cada 5 peticiones se envía como sonda a la API externa
3. Si la sonda tiene éxito, el breaker vuelve a `CLOSED` y se restablece el servicio completo
4. Si la sonda falla, vuelve a `OPEN` otros 2 minutos

Cuando el breaker vuelve a `CLOSED`, se genera automáticamente una notificación en Slack:

```
✅ Circuit Breaker RESTABLECIDO
API: AWS Rekognition
Estado: CLOSED → Servicio normal restaurado
Duración del incidente: 12 min 34 seg
Modelo local procesó 47 imágenes durante la degradación
```

El equipo de IA/ML debe verificar la calidad de las imágenes procesadas durante el fallback.

---

## 6. Post-Incidente

### 6.1 Verificar que todo ha vuelto a la normalidad

```bash
# Estado de breakers
php bin/console app:circuit-breaker:status

# Estado de salud completo
curl -s https://api.lumegalicia.gal/api/health/detailed | jq .

# Profundidad de colas (no deberían haberse acumulado en exceso)
php bin/console messenger:stats
```

### 6.2 Revisar reportes procesados durante la degradación

```bash
# Listar reportes que fueron procesados con modelo local de fallback
php bin/console app:reports:fallback-processed --since="2024-11-25T10:35:00"

# Para cada reporte problemático, reenviar a pipeline de validación con API real:
php bin/console app:reports:revalidate <REPORT_ID>
```

### 6.3 Documentar en post-mortem

Registrar en el documento de post-mortem (Notion/Confluence):

- **Causa raíz**: ¿Qué causó los fallos de la API externa?
- **Duración**: ¿Cuánto tiempo estuvo activo el circuit breaker?
- **Impacto**: ¿Cuántos reportes fueron procesados por el modelo local?
- **Precisión del fallback**: ¿El modelo local clasificó correctamente? ¿Hubo falsos positivos/negativos?
- **Tiempo de detección**: ¿Cuánto tardó la alerta desde el inicio del fallo?
- **Tiempo de resolución**: ¿Cuánto tardó el sistema en recuperarse?
- **Lecciones aprendidas**: ¿Qué mejorar en detección, diagnóstico o respuesta?
- **Acciones de mejora**: Tareas accionables con responsables y fechas

---

## 7. Comandos de Referencia Rápida

```bash
# ─── ESTADO DEL CIRCUIT BREAKER ───
php bin/console app:circuit-breaker:status

# ─── LOGS DE ERRORES DE API EXTERNA ───
aws logs filter-log-events \
  --log-group-name /aws/ecs/lume-galicia-workers \
  --start-time $(date -d '1 hour ago' +%s)000 \
  --filter-pattern 'ERROR' \
  --region eu-west-1 | grep -E 'Rekognition|GoogleVision|HiveModeration'

# ─── VERIFICAR MODELO LOCAL ───
curl -s http://lume-galicia-ml-fallback.lume-galicia.local:8080/health

# ─── FORZAR FIN DEL CIRCUIT BREAKER (SOLO SI LA API EXTERNA ESTÁ OK) ───
php bin/console app:circuit-breaker:reset aws_rekognition

# ─── REENVIAR REPORTES A VALIDACIÓN CON API REAL ───  
php bin/console app:reports:revalidate-batch --since="2024-11-25T10:35:00" --before="2024-11-25T11:00:00"

# ─── HEALTH CHECK COMPLETO ───
curl -s https://api.lumegalicia.gal/api/health/detailed | jq '.checks.circuit_breakers'
```

---

## 8. Escalamiento

Si el incidente no se resuelve en los tiempos definidos:

| Tiempo transcurrido | Acción |
|---|---|
| 15 min | On-call secundario se une |
| 30 min | Notificar a Tech Lead |
| 1 hora | Involucrar a CTO + Equipo IA/ML |
| 2 horas | Considerar activar protocolo de contingencia manual (moderación 100% humana temporal) |
| 4 horas | Activar DR plan: considerar failover a región secundaria `eu-south-2` |

---

## Referencias

- ADR 0007: [Circuit breaker con fallback a modelo local de emergencia](../adr/0007-circuit-breaker-modelo-local.md)
- AWS Rekognition. ["Error Handling"](https://docs.aws.amazon.com/rekognition/latest/dg/error-handling.html)
- Google Cloud Vision. ["Error Codes"](https://cloud.google.com/vision/docs/error-code)
