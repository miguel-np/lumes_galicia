# ADR 0002: PostgreSQL 16 con extensión PostGIS como base de datos principal

**Estado:** Aceptado

**Fecha:** 2024-11-16

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, Tech Leads, Data Engineering Team

---

## Contexto

Lume Galicia es una plataforma de monitorización geoespacial de incendios forestales. El dominio del problema impone requisitos críticos de consultas espaciales:

1. **Corroboración satelital**: Cada reporte ciudadano (`CitizenReport`) debe ser contrastado con datos de satélites (FIRMS de NASA, Sentinel-2) para verificar si realmente existe un foco térmico en las coordenadas reportadas. Esto requiere consultas del tipo `ST_DWithin(geom_reporte, geom_satelite, tolerancia_metros)`.

2. **Validación geométrica de fotos EXIF**: Las imágenes enviadas por ciudadanos contienen metadatos GPS en sus datos EXIF. Necesitamos comparar las coordenadas GPS de la cámara con las coordenadas que el usuario reportó manualmente. Si la distancia supera un umbral (p.ej. 100m), se dispara una alerta de verificación.

3. **Cálculo del Índice de Riesgo Diario de Incendio (IRDI)**: Necesitamos agregar múltiples variables por municipio (Superficie `ST_Area`, densidad de reportes `ST_ClusterWithin`, proximidad a masas forestales) para calcular un índice de riesgo compuesto.

4. **Geocodificación inversa**: Determinar en qué municipio/parroquia gallega se encuentra cada reporte mediante `ST_Contains`, usando los polígonos administrativos del IGN.

5. **Consultas de proximidad en tiempo real**: Los moderadores necesitan ver "todos los reportes en un radio de X km del punto Y" con latencia inferior a 200ms.

Sin capacidades geoespaciales nativas en la base de datos, estas operaciones requerirían cargar geometrías en memoria de aplicación y realizar cálculos en PHP, lo que es ineficiente y no escalable.

## Decisión

**Usaremos PostgreSQL 16 con la extensión PostGIS habilitada desde el primer día de desarrollo.**

La extensión PostGIS se habilitará en la migración inicial de Doctrine (`Version20241116000000`) mediante la sentencia `CREATE EXTENSION IF NOT EXISTS postgis;`. El esquema de base de datos usará tipos geométricos nativos de PostGIS (`geometry(POINT, 4326)`, `geometry(POLYGON, 4326)`) para todas las columnas con datos espaciales.

Específicamente:

- Las coordenadas de `CitizenReport` se almacenarán como `geometry(POINT, 4326)` usando el SRID WGS84 (EPSG:4326)
- Los polígonos de municipios gallegos se almacenarán como `geometry(MULTIPOLYGON, 4326)`
- Los focos térmicos satelitales se almacenarán como `geometry(POINT, 4326)` con metadatos de confianza
- Se crearán índices GiST (`CREATE INDEX ... USING GIST (geom_column)`) en todas las columnas geométricas consultadas frecuentemente
- Las migraciones de Doctrine incluirán DQL personalizado para operaciones espaciales cuando Doctrine ORM no ofrezca soporte nativo (usando `NativeQuery` o la biblioteca `jsor/doctrine-postgis`)

En producción, utilizaremos Amazon RDS for PostgreSQL 16 con PostGIS preinstalado, con almacenamiento gp3 y backups automáticos.

## Consecuencias

### Positivas

- **Rendimiento geoespacial nativo**: PostGIS implementa índices GiST que aceleran consultas espaciales entre 10x y 1000x respecto a hacer los cálculos en capa de aplicación. `ST_DWithin` con índice GiST resuelve en milisegundos lo que en PHP llevaría segundos.
- **Ecosistema maduro**: PostGIS es el estándar de facto para bases de datos geoespaciales. Cuenta con más de 20 años de desarrollo, documentación extensa y soporte comunitario masivo.
- **Integridad transaccional**: A diferencia de soluciones NoSQL geoespaciales, PostgreSQL garantiza ACID, crucial para la consistencia de reportes de incendios (un reporte no debe quedar en estado inconsistente parcialmente geocodificado).
- **Expresividad SQL**: PostGIS ofrece cientos de funciones espaciales (`ST_Buffer`, `ST_Intersection`, `ST_Union`, `ST_ClusterDBSCAN`, etc.) que permiten implementar lógica de negocio compleja directamente en consultas.
- **Sin dependencia adicional**: Al ser una extensión de PostgreSQL, no necesitamos un clúster o servicio separado para capacidades geoespaciales. Misma instancia RDS, mismos backups, mismos permisos IAM.
- **Compatibilidad con Doctrine**: El ecosistema Symfony/Doctrine tiene soporte maduro para PostGIS a través de `jsor/doctrine-postgis`, que añade tipos DQL personalizados.

### Negativas

- **Acoplamiento a PostgreSQL**: Migrar a otro motor de base de datos en el futuro sería significativamente más costoso debido a las dependencias en funciones y tipos específicos de PostGIS
- **Curva de aprendizaje**: Los desarrolladores necesitarán familiarizarse con conceptos geoespaciales (SRID, proyecciones, índices GiST) y con la API de funciones de PostGIS
- **Sobrecarga en pruebas**: Los tests de integración requieren una base de datos PostgreSQL con PostGIS habilitado; no se pueden ejecutar contra SQLite en memoria para respuestas rápidas
- **Costo RDS ligeramente superior**: Las instancias RDS PostgreSQL con PostGIS consumen más memoria para índices GiST que una instancia equivalente sin datos espaciales. Estimamos un ~10% adicional en recursos

### Mitigaciones

- El equipo recibirá una sesión de formación sobre fundamentos de PostGIS durante la primera semana de desarrollo
- Las pruebas unitarias que no involucren lógica espacial podrán usar SQLite; solo las pruebas de integración con consultas espaciales requerirán PostgreSQL+PostGIS
- Documentaremos las funciones PostGIS más utilizadas en la guía de desarrollo
- La elección de PostgreSQL como motor estándar del ecosistema Symfony minimiza el riesgo de vendor lock-in indeseado

---

## Alternativas consideradas

### MySQL 8.0 Spatial

MySQL ofrece funciones espaciales desde la versión 5.7 y las mejoró en 8.0, pero su implementación es significativamente menos madura que PostGIS. Carece de funciones avanzadas como `ST_ClusterDBSCAN` y tiene peor rendimiento en índices espaciales. Además, el soporte de Doctrine para tipos espaciales de MySQL es limitado.

**Descartado por**: Madurez insuficiente, ecosistema de funciones espaciales limitado, peor integración con Doctrine/Symfony.

### MongoDB con índices GeoJSON 2dsphere

MongoDB ofrece índices 2dsphere para consultas geoespaciales en documentos GeoJSON. Es adecuado para consultas simples de proximidad, pero:

- Carece de integridad transaccional multi-documento (aunque MongoDB 4.0+ tiene transacciones, su rendimiento y usabilidad no igualan a PostgreSQL para cargas transaccionales)
- No ofrece la riqueza de funciones de análisis espacial de PostGIS
- Obligaría a mantener dos motores de base de datos (MongoDB para geoespacial + PostgreSQL para datos relacionales), duplicando la complejidad operativa
- El modelo de datos del dominio (reportes, usuarios, municipios, auditoría) es inherentemente relacional

**Descartado por**: Complejidad operativa de dos motores de BD, ausencia de modelo relacional robusto, funciones espaciales limitadas comparadas con PostGIS.

### Cálculo en aplicación con bibliotecas PHP (geoPHP, PHPGeo)

Realizar todas las operaciones espaciales en PHP cargando geometrías en memoria desde una base de datos tradicional:

- **Descartado por**: Rendimiento inaceptable para conjuntos de datos grandes (>1000 geometrías simultáneas). Ausencia de índices espaciales obligaría a escaneo secuencial de todas las geometrías. La biblioteca geoPHP no es nativamente compatible con streams WKB de Doctrine.

---

## Referencias

- PostGIS Documentation. ["PostGIS 3.4 Manual"](https://postgis.net/docs/manual-3.4/)
- Obe, R. & Hsu, L. (2021). "PostGIS in Action, Third Edition". Manning Publications.
- Amazon RDS. ["PostgreSQL on Amazon RDS"](https://aws.amazon.com/rds/postgresql/)
- jsor/doctrine-postgis. ["Doctrine PostGIS extensions"](https://github.com/jsor/doctrine-postgis)
