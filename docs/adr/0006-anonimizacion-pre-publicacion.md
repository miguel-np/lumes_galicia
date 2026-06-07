# ADR 0006: Estrategia de anonimización pre-publicación

**Estado:** Aceptado

**Fecha:** 2024-11-20

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, DPO, Security Team, Legal

**Severidad:** Alta – Riesgo R-11

---

## Contexto

Lume Galicia recibe fotografías de ciudadanos como evidencia de incendios forestales. Estas imágenes, tomadas típicamente con smartphones desde la vía pública o entornos rurales, pueden contener inadvertidamente:

- **Rostros de personas**: Viandantes, vecinos, niños, bomberos, personal de emergencias. El RGPD clasifica los datos biométricos (incluyendo representaciones faciales) como "categorías especiales de datos personales" (Artículo 9) que requieren un nivel de protección reforzado, incluyendo consentimiento explícito.
- **Matrículas de vehículos**: Coches estacionados o circulando cerca de la zona del incendio. Una matrícula es un dato personal identificable indirecto (permite identificar al propietario del vehículo a través de registros de la DGT).
- **Elementos identificativos de viviendas**: Números de portal, buzones con nombres, carteles de negocios, etc.

La plataforma **publica reportes verificados** en el frontend público para informar a la ciudadanía. Publicar imágenes sin procesar que contengan datos personales de terceros constituye una violación del RGPD con potencial de sanciones administrativas (hasta 20M€ o 4% de facturación anual global) y daño reputacional severo.

El equipo de moderación humana podría revisar manualmente cada imagen en busca de estos elementos, pero:

- No escala: con cientos o miles de reportes diarios en temporada alta de incendios, el coste de revisión manual es prohibitivo
- Es propenso a error humano: los moderadores pueden pasar por alto rostros en zonas periféricas de la imagen o matrículas parcialmente visibles
- Añade latencia innecesaria al pipeline de publicación

Necesitamos una solución automatizada que **garantice** que ninguna imagen con datos personales identificables llegue al frontend público sin procesar.

## Decisión

**Implementaremos un pipeline de anonimización automatizada pre-publicación que difumina (blur) automáticamente rostros y matrículas antes de que cualquier imagen sea servida al público.**

### Arquitectura del pipeline de anonimización

```
[Reporte creado con fotos en S3 (bucket privado)]
    → [Worker: AnonymizationHandler (Symfony Messenger)]
        → [Detección: AWS Rekognition detect_faces + detect_text]
        → [Difuminado: ImageMagick/GD aplica blur en bounding boxes detectados]
        → [Imagen anonimizada → S3 bucket público (CDN)]
        → [Imagen original → S3 bucket privado (solo moderadores/DPO)]
```

### Proveedor de detección

**AWS Rekognition** como proveedor principal de detección de objetos en imágenes.

Razones de la elección:
1. **Consistencia con el pipeline existente**: El pipeline de validación de imágenes ya integra AWS Rekognition para clasificación de contenido (detección de humo, llamas, etc. en la validación de reportes)
2. **Capacidades nativas**: `detect_faces` devuelve bounding boxes precisas de cada rostro detectado con coordenadas normalizadas. `detect_text` puede identificar matrículas y otros textos identificativos
3. **Sin infraestructura adicional**: No requiere desplegar ni mantener un modelo de ML propio para esta función específica, simplificando operaciones
4. **Cumplimiento**: AWS Rekognition está certificado bajo el AWS GDPR Compliance Program y ofrece garantías contractuales de procesamiento de datos (DPA)

### Flujo de procesamiento

1. **Trigger**: Cuando un `CitizenReport` alcanza estado `APPROVED` y va a ser publicado, se despacha un mensaje `AnonymizeImagesMessage` al transporte `scoring_standard`.

2. **Detección**: El handler `AnonymizationHandler`:
   - Descarga la imagen original del bucket S3 privado
   - Llama a `AWS Rekognition::DetectFaces` con la imagen (codificada en base64)
   - Llama a `AWS Rekognition::DetectText` para detectar matrículas y textos
   - Recibe una lista de `BoundingBox` (coordenadas normalizadas 0.0-1.0 para left, top, width, height)

3. **Difuminado**: Usando la biblioteca de manipulación de imágenes de PHP (GD o ImageMagick via `intervention/image`):
   - Para cada `BoundingBox`, aplica un filtro de desenfoque gaussiano (Gaussian blur, radio 25px) en la región delimitada
   - Si dos bounding boxes se solapan significativamente (IoU > 0.3), las fusiona en una sola región de blur para evitar artefactos visuales
   - Aplica un margen de seguridad del 15% alrededor de cada bounding box (para cubrir casos donde Rekognition subestima ligeramente el área)

4. **Almacenamiento**:
   - Imagen anonimizada → bucket S3 público (`lume-galicia-public-media`) con ruta `reports/{report_id}/anonymized/{filename}`
   - Imagen original → bucket S3 privado (`lume-galicia-private-media`) con ruta `reports/{report_id}/original/{filename}`, accesible solo por moderadores y DPO vía presigned URLs temporales (5 minutos de expiración)
   - Metadatos de anonimización → columna JSONB `anonymization_metadata` en `citizen_report_media` registrando: `{provider: "aws_rekognition", faces_detected: 2, plates_detected: 1, processed_at: "...", rekognition_job_id: "..."}`

5. **Fallback**: Si Rekognition falla o devuelve error, la imagen **no se publica**. Se envía a la cola de moderación humana con un flag `ANONYMIZATION_FAILED` para revisión manual.

### Costes estimados

- AWS Rekognition: ~$0.001 por imagen (primer millón de imágenes/mes en tier estándar)
- Para 1,000 reportes/mes con una media de 2.5 imágenes por reporte: ~2,500 imágenes/mes = ~$2.50/mes
- Latencia añadida por imagen: ~200-500ms (detección Rekognition) + ~100ms (procesamiento de blur con GD/ImageMagick)

### Consideraciones éticas y legales

- **Minimización de datos**: Solo procesamos las imágenes para anonimización; no almacenamos los vectores faciales ni ningún dato biométrico derivado de Rekognition
- **Transparencia**: El frontend mostrará un indicador sutil "Imagen procesada para protección de privacidad" en imágenes que hayan sido anonimizadas
- **Consentimiento**: Los términos de uso informarán a los usuarios de que sus imágenes serán procesadas automáticamente para anonimización pre-publicación
- **Auditabilidad**: Cada operación de anonimización genera un evento en `audit_event` registrando que se procesó la imagen, cuántos rostros/matrículas se detectaron, y si hubo fallos

## Consecuencias

### Positivas

- **Cumplimiento RGPD automatizado**: La protección de datos de terceros en imágenes es sistemática y no depende de la diligencia individual de moderadores humanos
- **Escalabilidad**: El pipeline automatizado puede procesar miles de imágenes sin intervención humana
- **Trazabilidad**: Cada imagen anonimizada tiene registro de qué se detectó, cuándo y por qué proveedor
- **Protección ante errores humanos**: Elimina el riesgo de que un moderador apruebe una imagen con un rostro visible en una esquina
- **Conservación de evidencias**: Las imágenes originales (sin anonimizar) se preservan en bucket privado cifrado para fines de investigación forense de incendios, accesibles solo por personal autorizado

### Negativas

- **Coste adicional**: ~2.50€/mes para 1,000 reportes. Aunque bajo, es un coste operativo incremental que escala linealmente con el volumen
- **Latencia añadida**: ~300-600ms por imagen de procesamiento adicional en el pipeline de publicación. Para un reporte con 3 imágenes, añade ~1-2 segundos de latencia total, asumible para el flujo de publicación
- **Falsos negativos**: Rekognition puede no detectar un rostro en condiciones adversas (mala iluminación, ángulo extremo, oclusión parcial). Riesgo residual de que una imagen con datos personales llegue a publicación
- **Falsos positivos**: Rekognition puede confundir patrones naturales (textura de corteza de árbol, formaciones rocosas) con rostros o texto. El blur innecesario en partes de la imagen puede degradar la utilidad de la evidencia visual del incendio
- **Dependencia de un proveedor externo**: Si AWS Rekognition sufre una interrupción regional, el pipeline de anonimización se detiene y las imágenes no pueden publicarse

### Mitigaciones

- **Modelo local de fallback**: El circuit breaker documentado en ADR-0007 incluye un modelo MobileNet cuantizado local para detección facial básica. Si Rekognition no está disponible, el sistema degrada a detección local con menor precisión pero manteniendo la funcionalidad.
- **Muestreo de calidad**: Un 5% aleatorio de imágenes anonimizadas serán revisadas por moderadores para calibrar la tasa de falsos negativos/positivos de Rekognition. Los resultados alimentarán un dashboard de calidad de anonimización.
- **Umbral de confianza configurable**: Solo se aplica blur a detecciones con `Confidence > 80%`. Las detecciones de baja confianza se registran pero no se difuminan, y el reporte recibe un flag para revisión humana.
- **Auditoría trimestral**: El DPO revisará trimestralmente una muestra de imágenes publicadas para verificar la efectividad del sistema de anonimización.

---

## Alternativas consideradas

### Google Cloud Vision API

Google Vision ofrece capacidades similares de detección facial (`FaceDetection`) y OCR (`TextDetection`) con precisión comparable a AWS Rekognition.

**Descartado por**: El pipeline de IA ya está integrado con AWS (Rekognition para clasificación de incendios). Introducir Google Cloud Vision añadiría un segundo proveedor cloud con su propia gestión de credenciales, IAM, billing y SDK. La consistencia con el ecosistema AWS actual es prioritaria para reducir complejidad operativa.

### Modelo local con OpenCV + Haar Cascades o MTCNN

Desplegar un modelo de detección facial local usando OpenCV (Haar Cascade) o MTCNN (TensorFlow/PyTorch), ejecutándolo en el worker de PHP mediante llamadas a sistema o un microservicio Python.

**Descartado para detección primaria por**: (a) Los modelos Haar Cascade son significativamente menos precisos que Rekognition en condiciones no controladas (iluminación variable, ángulos, oclusiones parciales); (b) MTCNN requiere GPU para rendimiento aceptable, añadiendo coste de infraestructura; (c) La detección de matrículas requeriría un modelo adicional (ANPR/ALPR), aumentando la complejidad; (d) Mantenimiento de modelos: reentrenamiento, actualizaciones de seguridad, deriva de precisión.

**Se mantiene como fallback de emergencia** en el circuit breaker (ADR-0007), no como solución primaria.

### Revisión 100% humana

No implementar anonimización automática; confiar en que los moderadores revisen cada imagen antes de publicación.

**Descartado por**: No escala económicamente (coste laboral de revisar 2,500 imágenes/mes). Tasa de error humano estimada en 5-15% para detección de rostros en zonas periféricas de la imagen. Latencia de revisión humana (minutos a horas) es inaceptable para un sistema de alerta temprana que necesita publicar en tiempo real.

### No publicar imágenes en absoluto

Publicar solo texto del reporte, sin imágenes.

**Descartado por**: Las imágenes son la evidencia más valiosa para que otros ciudadanos y autoridades evalúen la veracidad y gravedad de un reporte. Eliminar las imágenes del frontend público reduciría drásticamente la utilidad de la plataforma y la confianza de los usuarios.

---

## Referencias

- AWS Rekognition. ["Detecting Faces in Images"](https://docs.aws.amazon.com/rekognition/latest/dg/faces-detect-images.html)
- AWS Rekognition. ["Detecting Text in Images"](https://docs.aws.amazon.com/rekognition/latest/dg/text-detecting-text-procedure.html)
- Intervention Image. ["Image Manipulation for PHP"](https://image.intervention.io/v2)
- Agencia Española de Protección de Datos (AEPD). ["Guía sobre el uso de videocámaras para seguridad y otras finalidades"](https://www.aepd.es/documento/guia-videovigilancia.pdf) – Relevante para tratamiento de imágenes con datos personales.
