# ADR 0004: Sistema de reputación bayesiano para validación de reportes

**Estado:** Aceptado

**Fecha:** 2024-11-18

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, Data Science Lead, Product Owner

---

## Contexto

Lume Galicia se basa en reportes ciudadanos como fuente primaria de detección temprana de incendios forestales. Sin embargo, la plataforma es vulnerable a:

- **Reportes falsos (spam)**: Usuarios malintencionados que reportan incendios inexistentes para saturar el sistema de moderación
- **Reportes erróneos**: Ciudadanos bienintencionados que confunden una quema controlada, polvo en suspensión, o nubes bajas con un incendio forestal
- **Reportes duplicados**: Múltiples personas reportando el mismo incendio desde ángulos distintos
- **Sesgo de usuario novel**: Un usuario nuevo sin historial puede hacer un reporte perfectamente válido; no podemos penalizarlo por falta de historial

Necesitamos un sistema que:

1. Asigne una puntuación de confianza a cada reporte basada en la reputación histórica del usuario
2. Permita que reportes de usuarios nuevos con corroboración satelital fuerte obtengan puntuación alta
3. Degrade gradualmente la reputación de usuarios que generan falsas alarmas
4. Recompense a los usuarios cuyos reportes son consistentemente validados como incendios reales
5. Sea transparente y defendible (no una caja negra que los moderadores no puedan interpretar)

## Decisión

**Implementaremos un sistema de reputación bayesiano ponderado**, modelado en el servicio `App\Service\ReputationService`.

### Modelo matemático

La reputación de un usuario `u` se calcula como una probabilidad bayesiana actualizada con cada reporte:

```
P(confiable | historial) = (α + validaciones_correctas) / (α + β + total_reportes_evaluados)
```

Donde:
- `α` (alpha) = 1 (prior, representa confianza inicial – principio de inocencia)
- `β` (beta) = 1 (prior, representa desconfianza inicial)
- `validaciones_correctas`: número de reportes del usuario que fueron corroborados como incendio real
- `total_reportes_evaluados`: número de reportes del usuario que han pasado por moderación humana o verificación satelital definitiva

### Ponderación por factores adicionales

La puntuación final del reporte no depende solo de la reputación del usuario. Se aplica un score compuesto:

```
score_reporte = w1 * reputacion_usuario + w2 * score_corroboracion_satelital + w3 * score_calidad_imagen + w4 * score_exif
```

Pesos iniciales (calibrables):
- `w1` = 0.30 (reputación del usuario)
- `w2` = 0.35 (corroboración con datos satelitales FIRMS/Sentinel-2)
- `w3` = 0.20 (calidad y cantidad de imágenes enviadas)
- `w4` = 0.15 (consistencia de metadatos EXIF con coordenadas reportadas)

### Factor de antigüedad

Los reportes antiguos pierden peso en la reputación del usuario mediante un decaimiento exponencial:

```
peso_reporte(t) = exp(-λ * t)
```

Donde `λ = ln(2) / T_medio`, con `T_medio = 90 días` (vida media de 3 meses). Un reporte de hace 3 meses vale la mitad que uno de hoy; uno de hace 6 meses vale un cuarto.

La reputación efectiva se recalcula periódicamente (cada 24h, tarea programada) considerando este decaimiento.

### Umbrales de acción

| Puntuación compuesta | Acción del sistema |
|---|---|
| ≥ 0.85 | Publicación automática (bypass de cola de moderación), notificación push a usuarios suscritos en la zona |
| ≥ 0.60 y < 0.85 | Envío a cola de moderación humana con prioridad normal |
| ≥ 0.30 y < 0.60 | Envío a cola de moderación humana con flag de "verificación requerida" |
| < 0.30 | Archivo automático como "no verificable". El usuario recibe feedback. |

### Implementación técnica

- Tabla `user_reputation` con columnas: `user_id`, `alpha_posterior`, `beta_posterior`, `total_reports_submitted`, `total_reports_validated`, `last_calculated_at`
- El servicio `ReputationService` se ejecuta como handler de Symfony Messenger para actualizaciones asíncronas tras cada moderación
- El score compuesto de cada reporte se calcula en `App\Service\ScoringService` y se almacena en `citizen_report.score` al crearse
- Los pesos `w1-w4` y el factor `λ` son configurables vía parámetros de aplicación (`config/services.yaml`) para permitir recalibración sin despliegue de código
- Dashboard de administración muestra distribución de reputaciones y permite ajustar pesos en entorno de staging para validación

## Consecuencias

### Positivas

- **Incentiva reportes de calidad**: Los usuarios con historial de reportes precisos ven sus futuros reportes con mayor prioridad. Esto crea un ciclo virtuoso donde los "centinelas" más fiables tienen más impacto.
- **Mitiga spam y abuso**: Usuarios con patrón de reportes falsos acumulan baja reputación rápidamente; sus reportes van directo a revisión humana o son archivados.
- **Transparencia**: El modelo bayesiano es interpretable. Para cualquier usuario podemos mostrar: "Tu reputación es 0.78 basada en 12 reportes validados de 15 totales en los últimos 90 días."
- **Arranque en frío resuelto**: El prior α=1, β=1 da una reputación inicial de 0.5 (neutra), que no penaliza a usuarios nuevos. El peso `w2` (corroboración satelital) compensa la falta de historial.
- **Calibrable sin código**: Pesos y factor de decaimiento son configurables, permitiendo al equipo de producto ajustar el sistema basado en datos reales de operación.

### Negativas

- **Requiere calibración inicial**: Los pesos y umbrales son estimaciones iniciales. Necesitaremos datos reales de moderación humana para calibrarlos. Durante las primeras semanas de operación, la componente de reputación será débil por falta de historial.
- **Posible "gamificación"**: Si los pesos no están bien equilibrados, usuarios malintencionados podrían aprender a manipular el sistema (por ejemplo, enviando imágenes de alta calidad de nubes para maximizar `w3`). Requiere monitorización continua.
- **Coste computacional**: El recálculo periódico del decaimiento exponencial para todos los usuarios requiere una tarea programada. Con <10,000 usuarios esto es negligible; a escala masiva podría requerir optimización.
- **Falsos negativos iniciales**: Un usuario con un solo reporte falso (error genuino) verá su reputación caer significativamente, y necesitará varios reportes correctos para recuperarse. El decaimiento temporal ayuda a mitigar esto.

### Mitigaciones

- Dashboard de moderación mostrará el desglose del score compuesto para que los moderadores humanos entiendan por qué un reporte tiene cierta puntuación
- Tests A/B en staging con datos históricos simulados para calibrar pesos antes de producción
- Monitorización de la distribución de scores para detectar deriva (model drift) y recalibrar pesos trimestralmente
- Los moderadores pueden sobrescribir manualmente la puntuación de un reporte en casos excepcionales

---

## Alternativas consideradas

### Sistema de reputación simple (ratio)

`reputacion = reportes_correctos / total_reportes`. Simple pero penaliza injustamente a usuarios nuevos (1/1 = 1.0, pero 0/1 = 0.0, un castigo desproporcionado por un error).

**Descartado por**: No maneja el arranque en frío. Un solo error hunde la reputación. No incorpora decaimiento temporal.

### Machine learning supervisado

Entrenar un clasificador (Random Forest, XGBoost) sobre features del reporte y del usuario para predecir probabilidad de que sea un incendio real.

**Descartado para MVP por**: Requiere volumen significativo de datos etiquetados (moderaciones humanas) para entrenar. Añade complejidad de ML pipeline (entrenamiento, validación, despliegue de modelo). El modelo bayesiano es más simple, interpretable y no requiere fase de entrenamiento. Podría reconsiderarse en el futuro si el volumen de datos lo justifica.

### Solo corroboración satelital, sin reputación de usuario

Confiar exclusivamente en datos objetivos de satélite, ignorando el historial del usuario.

**Descartado por**: Los datos satelitales tienen limitaciones (resolución temporal: FIRMS pasa 4 veces al día, Sentinel-2 cada 5 días). Un incendio puede empezar entre pasadas de satélite. La reputación del usuario proporciona señal complementaria valiosa, especialmente para detección temprana.

---

## Referencias

- Bishop, C. M. (2006). "Pattern Recognition and Machine Learning". Chapter 2: Probability Distributions (Beta distribution, Bayesian updating).
- Josang, A. & Ismail, R. (2002). "The Beta Reputation System". Proceedings of the 15th Bled Electronic Commerce Conference.
- Weng, L. et al. (2010). "TwitterRank: Finding Topic-sensitive Influential Twitterers". (Decaimiento temporal en reputación).
