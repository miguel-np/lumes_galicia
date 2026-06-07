# ADR 0007: Circuit breaker con fallback a modelo local de emergencia

**Estado:** Aceptado

**Fecha:** 2024-11-21

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, Tech Leads, DevOps Team

---

## Contexto

Lume Galicia depende de tres APIs externas de visión artificial para sus operaciones críticas:

1. **AWS Rekognition**: Clasificación de imágenes (detección de humo/llamas), detección de rostros y matrículas para anonimización (ADR-0006)
2. **Google Vision API**: Análisis secundario de imágenes para corroboración de contenido (detección de elementos no-incendio en la escena)
3. **Hive Moderation API**: Análisis de contenido sensible (detección de imágenes perturbadoras, violencia explícita, o contenido que requiera advertencia antes de publicación)

Estas APIs son SLAs externos y pueden fallar por múltiples razones:

- **Interrupciones regionales de AWS/Google Cloud**: Aunque son poco frecuentes, ocurren (ej. interrupción de us-east-1 en 2021 afectó a Rekognition durante 4 horas)
- **Rate limiting**: Exceder los límites de API calls por segundo o por minuto
- **Degradación de servicio**: Aumento de latencia o errores intermitentes
- **Cambios en la API**: Deprecación de endpoints, cambios en formato de respuesta
- **Problemas de autenticación**: Rotación accidental de claves IAM, expiración de tokens
- **Incremento de costes**: En un pico de reportes, el coste de llamadas API podría dispararse

Si cualquiera de estas APIs falla durante un incidente real de incendio forestal (donde cada minuto cuenta para la respuesta de emergencia), el sistema no puede simplemente detenerse a esperar. Necesitamos una **degradación graceful** que mantenga la funcionalidad esencial incluso cuando los servicios externos no están disponibles.

La degradación no es solo una cuestión técnica; es una cuestión de seguridad pública: un retraso en la validación y publicación de un reporte de incendio puede tener consecuencias catastróficas en vidas humanas, bienes y medio ambiente.

## Decisión

**Implementaremos un patrón Circuit Breaker que monitorea la tasa de errores de las APIs externas y, cuando se activa, redirige automáticamente a un modelo local de visión artificial (MobileNet cuantizado en ONNX Runtime) ejecutándose en un contenedor separado.**

### Mecanismo del Circuit Breaker

El circuit breaker monitorea tres APIs externas de forma independiente (un breaker por API). Estados del breaker:

- **CLOSED** (operación normal): Las peticiones fluyen a la API externa. Se registran éxitos y fallos en una ventana deslizante de 5 minutos.
- **OPEN** (circuito abierto): Activado cuando la tasa de errores supera el 30% en la ventana de 5 minutos. Todas las nuevas peticiones se redirigen automáticamente al modelo local de fallback, sin intentar contactar la API externa. Este estado dura 2 minutos (configurable).
- **HALF_OPEN** (semi-abierto): Tras 2 minutos en OPEN, se permite que 1 de cada 5 peticiones vaya a la API externa como sonda. Si la sonda tiene éxito, el breaker vuelve a CLOSED. Si falla, vuelve a OPEN.

### Métricas monitorizadas

Las métricas se registran en CloudWatch como métricas personalizadas:

| Métrica | Descripción |
|---|---|
| `cb_state` | Estado actual del breaker: 0=CLOSED, 1=OPEN, 2=HALF_OPEN |
| `cb_error_rate` | Porcentaje de errores en la ventana actual (0.0 a 1.0) |
| `cb_total_requests` | Total de peticiones en la ventana actual |
| `cb_failed_requests` | Total de fallos en la ventana actual |
| `cb_fallback_activated` | Contador de peticiones atendidas por el modelo local |
| `cb_last_failure` | Timestamp del último fallo registrado |

### Modelo local de fallback

**MobileNet v2 cuantizado (INT8) ejecutándose en ONNX Runtime**, desplegado como contenedor ECS Fargate separado (no en el mismo worker para evitar consumo de recursos que afecte al procesamiento de colas).

El modelo local no replica todas las capacidades de las APIs externas. Ofrece funcionalidad degradada:

| Función | API primaria | Fallback local (MobileNet) | Degradación |
|---|---|---|---|
| Detección de humo/llamas | AWS Rekognition (custom labels) | MobileNet + clasificador ligero fine-tuned | Menor precisión (~85% vs ~95%), solo clasificación binaria humo/no-humo |
| Detección de rostros | AWS Rekognition (DetectFaces) | MobileNet SSD face detector | Menor precisión en ángulos extremos y oclusiones, no detecta emociones ni edad |
| OCR / detección matrículas | AWS Rekognition (DetectText) | Tesseract OCR local (contenedor adicional) | Sin detección de matrículas, solo OCR general; falsos positivos más altos |
| Moderación de contenido | Hive Moderation API | No disponible en modelo local | El contenido se marca como `NEEDS_MANUAL_REVIEW` |

Cuando el circuit breaker está OPEN, el sistema:

1. **Para clasificación de incendio**: Usa MobileNet para clasificación binaria humo/no-humo. La puntuación del reporte se ajusta a la baja (multiplicada por 0.8) para reflejar la menor confianza.
2. **Para anonimización**: Usa MobileNet para detección facial + Tesseract OCR para detección de texto. Si no se puede garantizar anonimización completa, la imagen se retiene y se envía a revisión manual.
3. **Para moderación de contenido**: Se aplica una política conservadora: el contenido se marca como sensible y requiere aprobación manual antes de publicación.

### Implementación técnica

El circuit breaker se implementa como un servicio Symfony (`App\Service\CircuitBreakerService`) que utiliza Redis para almacenar el estado y los contadores de la ventana deslizante (necesario en entorno distribuido con múltiples workers).

```php
// Pseudocódigo conceptual
class CircuitBreakerService
{
    public function call(string $api, callable $primaryCall, callable $fallbackCall): mixed
    {
        $state = $this->getState($api);
        
        switch ($state) {
            case State::CLOSED:
                try {
                    $result = $primaryCall();
                    $this->recordSuccess($api);
                    return $result;
                } catch (\Throwable $e) {
                    $this->recordFailure($api);
                    if ($this->getErrorRate($api) > 0.30) {
                        $this->transitionTo($api, State::OPEN);
                        $this->notifyOpsTeam($api);
                    }
                    throw $e;
                }
                
            case State::OPEN:
                if ($this->timeInState($api) > 120) { // 2 minutos
                    $this->transitionTo($api, State::HALF_OPEN);
                    goto half_open;
                }
                return $fallbackCall();
                
            case State::HALF_OPEN:
                half_open:
                if (mt_rand(1, 5) === 1) { // 20% de tráfico como sonda
                    try {
                        $result = $primaryCall();
                        $this->transitionTo($api, State::CLOSED);
                        return $result;
                    } catch (\Throwable $e) {
                        $this->transitionTo($api, State::OPEN);
                        return $fallbackCall();
                    }
                }
                return $fallbackCall();
        }
    }
}
```

### Despliegue del modelo local

El modelo MobileNet se empaqueta en una imagen Docker específica (`lume-galicia/ml-fallback`) basada en `python:3.11-slim` con ONNX Runtime. Expone un endpoint HTTP simple (FastAPI) que acepta imágenes en base64 y devuelve resultados de inferencia en JSON. El contenedor se despliega en ECS Fargate con 0.25 vCPU y 512 MB RAM, con escalado a 0 cuando no está en uso (para ahorro de costes) y escalado a 1-2 instancias cuando el circuit breaker está activo.

## Consecuencias

### Positivas

- **Degradación graceful**: Los reportes de incendios siguen procesándose incluso durante interrupciones de APIs externas. La plataforma nunca se detiene por depender de un tercero.
- **Aislamiento de fallos**: Un fallo en Google Vision no afecta a la funcionalidad de AWS Rekognition ni viceversa. Cada breaker es independiente.
- **Observabilidad**: Métricas detalladas en CloudWatch permiten detectar degradaciones de APIs externas antes de que alcancen el umbral de activación. Dashboards muestran estado de cada breaker.
- **Resolución automática**: El mecanismo HALF_OPEN permite que el sistema recupere automáticamente la funcionalidad completa cuando las APIs externas se restablecen, sin intervención manual.
- **Transparencia operativa**: Las alertas de activación del breaker notifican al equipo de operaciones, que puede investigar la causa raíz (¿interrupción de AWS? ¿Rate limit excedido? ¿Error de configuración IAM?).
- **Independencia de proveedor**: La existencia del modelo local significa que Lume Galicia no está irremediablemente vinculado a AWS o Google para su funcionalidad crítica.

### Negativas

- **Coste de infraestructura del modelo local**: El contenedor ECS Fargate con 0.25 vCPU y 512 MB cuesta aproximadamente 8€/mes en estado idle (escalado a 1). Cuando está escalado a 0, ~0€/mes pero con latencia de arranque en frío (~30 segundos al activarse).
- **Menor precisión del modelo local**: MobileNet no iguala la precisión de Rekognition o Google Vision. Durante fallbacks, los reportes tendrán puntuaciones de confianza más bajas, resultando en más revisiones manuales y potencialmente más falsos negativos/positivos.
- **Complejidad adicional del código**: El patrón circuit breaker añade ~300-500 líneas de código al servicio de llamadas API, más tests asociados, más configuración. Aumenta la superficie de posibles bugs.
- **Dos caminos de código a mantener**: Cada funcionalidad que depende de APIs externas ahora tiene dos implementaciones (primaria y fallback), que deben mantenerse sincronizadas en cuanto a interfaces y formatos de respuesta.
- **Latencia del modelo local**: En CPU (Fargate sin GPU), MobileNet procesa una imagen en ~500ms-1s, frente a los ~200ms de Rekognition. La degradación de latencia es aceptable para la funcionalidad degradada.

### Mitigaciones

- El modelo MobileNet se versiona junto con el código en el monorepo, con tests de integración que validan su output contra un conjunto de imágenes de referencia
- Las métricas del circuit breaker alimentan un dashboard de CloudWatch con alarmas que notifican al equipo on-call cuando un breaker se activa (y cuando se desactiva)
- El runbook `runbook-circuit-breaker.md` documenta el procedimiento de diagnóstico y acción ante activación del breaker
- Trimestralmente se evalúa la precisión del modelo local contra el modelo cloud para decidir si requiere fine-tuning o actualización

---

## Alternativas consideradas

### Sin fallback: simplemente reintentar con backoff exponencial

Si una API falla, reintentar con delays crecientes (1s, 2s, 4s, 8s, 16s) y eventualmente fallar definitivamente el reporte.

**Descartado por**: Durante una interrupción regional de AWS de 4 horas, todos los reportes fallarían. Esto es inaceptable para un sistema de alerta temprana de incendios. Los reintentos solo ayudan contra fallos transitorios (network blips), no contra interrupciones sostenidas.

### Múltiples proveedores cloud como fallback

En lugar de un modelo local, usar Google Vision como fallback para AWS Rekognition y viceversa.

**Descartado por**: (a) Coste duplicado de APIs (pagar a dos proveedores simultáneamente); (b) No protege contra fallos que afectan a múltiples proveedores (ej. problemas de conectividad de red desde nuestra VPC); (c) Complejidad de integración con dos SDKs y dos sistemas de autenticación diferentes; (d) Sigue siendo dependencia de terceros; el fallback local proporciona independencia total.

### Circuit breaker simplificado (sin modelo local)

Implementar el mecanismo de circuit breaker pero sin fallback: simplemente rechazar peticiones con un error 503 "Service Degraded" cuando el breaker está abierto, y confiar en que los clientes (frontend) manejen el error mostrando un mensaje.

**Descartado por**: Rechazar un reporte de incendio con un error 503 es inaceptable para la misión del sistema. El ciudadano que reporta un incendio real no puede recibir un "inténtelo más tarde".

---

## Referencias

- Nygard, M. (2007). "Release It! Design and Deploy Production-Ready Software". Chapter 5: Stability Patterns (Circuit Breaker).
- Microsoft Azure Architecture Center. ["Circuit Breaker pattern"](https://docs.microsoft.com/en-us/azure/architecture/patterns/circuit-breaker)
- Martin Fowler. ["Circuit Breaker"](https://martinfowler.com/bliki/CircuitBreaker.html)
- ONNX Runtime. ["MobileNet v2 in ONNX"](https://onnxruntime.ai/docs/tutorials/mobilenet-v2.html)
- Howard, A. et al. (2017). "MobileNets: Efficient Convolutional Neural Networks for Mobile Vision Applications". arXiv:1704.04861.
