# Comparación de imágenes para revisión humana (#100)

El cálculo existente usa un hash perceptual de promedio de luminancia de
256 bits (aHash), codificado en 64 dígitos hexadecimales. No debe
confundirse con un pHash DCT ni con una prueba de autenticidad. La búsqueda
anterior devolvía todos los informes que tuvieran hash (sin distancia,
ventana temporal ni localización). La nueva comparación:

- Comprueba que el formato es válido y usa distancia de Hamming sobre los
  256 bits, no sobre los caracteres hexadecimales.
- Para un informe en revisión analiza exclusivamente los anteriores durante
  las 72 horas previas, con radio espacial de 1.000 metros y sin comparar
  el informe consigo mismo. La ventana se mide en UTC desde la creación del
  aviso, no desde cuándo el moderador lo abre.
- Devuelve candidatos ordenados por distancia, fecha e identificador, con
  límite de resultados. La comparación ocurre en PostgreSQL/PostGIS de modo
  que no se cargan todos los objetos ni se realizan llamadas externas.
- El umbral inicial (8 bits) mantiene el umbral que ya tenía el código. Se
  puede configurar mediante `REPORT_SIMILARITY_MAX_DISTANCE` (0–256) y
  `REPORT_SIMILARITY_RADIUS_METERS` (1–10.000); la configuración inválida
  se rechaza. Los valores no constituyen una calibración científica.
- Hash ausente, inválido o completamente uniforme, o fallo de consulta:
  comparación no disponible; nunca se presenta como certeza de unicidad.
- Una coincidencia se muestra **solo en el detalle privado de una revisión
  asignada o supervisada y autorizada**. No devuelve identificadores, imágenes,
  coordenadas ni hashes de otros avisos. No bloquea el envío, no rechaza
  automáticamente un informe, no modifica su estado, reputación o relación
  `is_duplicate_of_id`. La decisión sigue siendo humana.
- La restricción antigua `ValidPerceptualHash` no tenía consumidores y
  podía reintroducir un rechazo automático por una coincidencia débil. Se
  retira para que la única evaluación viva sea la evidencia no vinculante.

El contrato del detalle autorizado incluye `similarity_assessment` con
estado `not_checked`, `no_match` o `possible_match`, distancia más próxima
cuando existe, ventana, radio y umbral. Una ausencia de coincidencias solo
se refiere al espacio y tiempo analizados. El endpoint público y la lista
de moderación no incluyen este dato, y ningún acceso al contenido de
otro informe se concede por coincidencia de imagen.

La detección de reutilización global, orientación EXIF, migración a
pHash DCT/visual embeddings y calibración con datos etiquetados corresponden
al alcance futuro de #33/#55 (no se cambian hashes históricos ni se
procesan imágenes privadas reales). El hash perceptual tampoco es una
deduplicación fiable de incendios físicos: #109 define ese agregado.

## Rendimiento local

En una base efímera con 100.001 informes completamente sintéticos, de los
cuales unos 10.008 estaban en las últimas 72 h, el plan inicial con índice
temporal midió 139,156 ms de ejecución para una búsqueda puntual. Un índice
GiST de expresión sobre la geografía válida reduce esa misma búsqueda a
8,418 ms en una medición local (13 candidatos espaciales; el límite temporal y
la distancia se mantienen). No es un percentil ni una prueba de capacidad en
producción. La migración explícita `Version20270101000003` conserva el índice
temporal y añade el índice espacial; las coordenadas inválidas se convierten
en NULL antes de construir la geografía. El índice de expresión pertenece a
las migraciones SQL, no a la actualización automática del esquema ORM. En
un entorno con datos reales debe revisarse su creación y ventana de
mantenimiento antes de aplicar la migración.
