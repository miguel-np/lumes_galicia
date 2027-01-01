# Lectura local de estadística oficial IGE (#177)

La aplicación permite comprobar una selección anual de las tablas públicas de incendios del IGE. Es una lectura explícita de desarrollo (`dev`; en `test` se usa el cliente HTTP ficticio configurado por el proyecto). El comando de lectura no guarda datos ni toca PostgreSQL; hay un comando separado de persistencia exclusivamente local y endpoints de lectura de la base descritos más abajo. Ningún comando usa credenciales del IGE ni tiene proceso periódico. No debe utilizarse contra producción ni equipararse con una importación histórica completa. Los fallos devuelven `{"status":"unavailable"}` y código 1, nunca una estadística de cero.

```bash
# Entorno local aislado y configurado según la guía de desarrollo.
cd apps/api
APP_ENV=dev php bin/console app:official:ige:read-year 3726 2025 --no-interaction
APP_ENV=dev php bin/console app:official:ige:read-year 238 2006 --no-interaction
```

La salida JSON incluye `source_url`, `table`, `year`, `retrieved_at` UTC (fecha de lectura, no de revisión estadística), `sha256` de los bytes originales, `row_count`, `attribution` y `data` con las columnas y valores originales. Se rechazan respuestas incompletas, errores HTTP, cambios de contrato y fechas no compatibles con la tabla; el recuento contractual de filas no demuestra exhaustividad de incendios reales. No almacenar una respuesta fallida como datos vacíos.

## Contrato de origen observado

[API oficial IGE](https://www.ige.gal/web/mostrar_paxina.jsp?paxina=008004). Selecciones GET de un solo año, sin redirecciones, tamaño máximo 2 MiB, tiempo máximo 20 s, TLS verificado. La respuesta real es `text/plain;charset=ISO-8859-1` con JSON; la conversión a UTF-8 no altera los valores, incluidos los espacios finales de algunas etiquetas. `DatoN` puede ser texto decimal con cero inicial omitido (por ejemplo `.42`), `DatoT` conserva su representación original, valores ausentes `*`, `..`, `-` no equivalen a cero. No se convierte a números de coma flotante. Las etiquetas de distrito se normalizan únicamente para comparar identidad, no para modificar los datos de origen.

- [Tabla 3726](https://www.ige.gal/igebdt/taboa.jsp?COD=3726&idioma=es): desde 2007, Galicia, provincias y distritos (96 filas por selección anual observada: 24 ámbitos × 4 métricas). Sin identificador geográfico de distrito en este JSON; no se geocodifica ni se mezclan niveles.
- [Tabla 238](https://www.ige.gal/igebdt/taboa.jsp?COD=238&idioma=es): 2001–2006, Galicia, provincias, comarcas y municipios (1125 filas: 375 ámbitos × 3 métricas; no son 375 concellos), con `CodEspazo` y etiqueta. No sumar niveles solapados. No deducir jurisdicciones actuales a partir de códigos históricos.

Comprobación real local 01/01/2027: 3726/2007, 3726/2025, 238/2001 y 238/2006, 2442 filas de cuatro selecciones, misma salida `data` y SHA-256 que una lectura HTTPS independiente de los mismos documentos. La tabla 3726/2025 también concordó en una selección mínima JSON/CSV. Los datos no se incluyen en el repositorio ni se consultan en CI. No se ha verificado exhaustividad histórica, revisión definitiva de cada año, ni presentación pública; la persistencia y comparativas se verifican en secciones posteriores.

Condiciones del IGE: conservar sus datos, metadatos y enlaces; la futura interfaz que utilice el servicio debe mostrar el aviso exigido `Este produto emprega a API de datos do Instituto Galego de Estatística (IGE), pero non está certificado ou aprobado polo IGE`. Las métricas derivadas deberán diferenciarse de las cifras originales. No consultar IGE por cada visita. La fuente describe estadística anual, **no incidencias actuales** ni información de emergencias.

## Conservación local de documentos (sandbox)

El comando de ingestión explícita `app:official:ige:ingest-year <tabla> <año>` solo permite entorno dev/test, conexión loopback y nombre de base de datos dedicado terminado en `_ige_sandbox` o `_test`, comprobado contra `current_database()`. No usar una conexión reenviada por túnel, ni bases con datos de usuarios. Debe ejecutarse después de preparar las migraciones de una base local desechable y configurar sus propias credenciales de prueba. En `test` la red se sustituye por fixtures sintéticos. No hay calendario ni ruta de ingestión pública.

Cada lectura validada almacena los bytes originales en `BYTEA`, su SHA-256 (comprobado también en la restricción PostgreSQL), URL oficial exacta, fecha de recuperación, recuento contractual y payload JSONB derivado de esos mismos bytes. Un documento idéntico es idempotente (`already_present`); uno diferente se conserva como otra versión (`stored`) sin sobrescribir las anteriores. Es una garantía de inserción sin sobrescritura a través del servicio, no un registro inviolable ante un administrador de base de datos. No se inventa una fecha de publicación ni se decide qué versión es definitiva por la hora de recuperación. Un error no registra dato vacío ni borra versiones válidas. Las salidas CLI muestran solo metadatos de la operación, no copias de todo el documento. Una base con varias versiones tendrá que exponer su procedencia y resolver revisiones antes de mostrar resultados oficiales al público.

Validación real local 01/01/2027: una instancia PostgreSQL 17 recién creada y desechable (`lumes_ige_sandbox`) recibió 3726/2025 (96 filas) y 238/2006 (1125 filas). Ambos hashes SHA-256 coincidieron con las descargas HTTPS independientes y con el hash recalculado sobre `raw_document` en PostgreSQL. Repetir 3726/2025 devolvió `already_present`: al final había exactamente dos documentos/1221 filas originales. La instancia se detuvo y eliminó al terminar; no se mantiene una base real poblada, no se cargaron fixtures con datos oficiales y no se tocó infraestructura externa.

Validación puntual del intervalo completo el 01/01/2027: el lector real local aceptó las 25 selecciones anuales 2001–2025 (6 antiguas × 1125 y 19 por distrito × 96 = 8574 filas). El año 2026 devolvió estado no disponible/rechazado; no se interpreta como cero ni se certifica su publicación. Se trata de la cobertura de las selecciones accesibles y validadas, no de una garantía de exhaustividad del registro oficial. La primera prueba de persistencia desechable almacenó solo dos documentos; después se probó la ingestión de las 25 selecciones completas. No se programó la recopilación ni se subieron conjuntos de datos a GitHub.

## Consulta de histórico desde los documentos almacenados

`GET /api/official/history/ige?year=2025` es lectura pública de la base configurada, nunca consulta directamente al IGE. El año determina la tabla y los valores son decodificados directamente de los bytes originales cuya huella se vuelve a verificar; `data` conserva sus columnas y filas posicionales. Una observación de recuperación se registra también al volver a obtener el mismo hash, de modo que el contenido original sigue siendo único y no se confunde su primera inserción con la última lectura válida. Varias versiones distintas con la misma recuperación (precisión de segundo) producen `revision_conflict` / 409 hasta observar una selección posterior inequívoca. `not_imported` y los errores de integridad/acceso producen 503 con `data` y `row_count` nulos; no confundir con una estadística de cero. No se afirma que la fecha de última recuperación sea una fecha de publicación o que la revisión sea definitiva. La consulta tiene el limitador global y respuesta `no-store`; no altera la base. El frontend debe mantener la atribución, unidad territorial, periodo de cada cifra y distinguir estadísticas históricas de incidencias actuales.

Validación municipal y distrital HTTP real en una base PostgreSQL 17/Redis local desechable el 01/01/2027: tras recopilar 238/2006 y 3726/2025 desde el IGE, el endpoint anónimo local devolvió HTTP 200 para ambos; los 1125 y 96 registros y sus SHA-256 coincidieron exactamente con las lecturas originales independientes. La consulta 2024, no importada en ese sandbox (aunque disponible en IGE), devolvió HTTP 503 `not_imported` con `data`/`row_count` nulos. Prueba realizada en un servidor de bucle local, eliminado junto con la base al finalizar. No se acredita un servicio productivo ni todos los conjuntos persistidos.

## Comparaciones territoriales con filas publicadas

`GET /api/official/history/ige/series?from=2001&to=2025&region=12` devuelve hasta 30 años completos en una sola consulta de la base, sin peticiones al proveedor. Selecciona únicamente las filas publicadas de Galicia (12) o de una provincia (15/27/32/36). Los códigos de la tabla 238 se corresponden con las etiquetas regionales/provinciales explícitamente observadas en la tabla 3726. No suma Galicia, provincias, distritos, comarcas o concellos, ni convierte un distrito en un concello. La fuente cambia en 2007: no inventa la métrica de superficie total de 2001–2006, ni una equivalencia de distritos con concellos posteriores. Ejemplo documental: Cerdedo-Cotobade abarca los distritos XVI y XIX ([PLADIGA 2026](https://mediorural.xunta.gal/sites/default/files/temas/forestal/pladiga/2026/03_Mapas_Pladiga_2026.pdf#page=8)). Las filas, etiquetas, unidades y DatoN/DatoT se preservan; cualquier derivación se deberá identificar por separado. El recuento `row_count` identifica la selección original, `selected_row_count` el subconjunto de filas devuelto, ninguno cuenta incendios.

Cada año conserva status, tabla, URL, checksum y última recuperación correcta; `not_imported` no equivale a no publicado por el IGE. `revision_conflict` nunca elige un original arbitrario y `unavailable` no equivale a cero. La serie indica `available`, `partial` o `unavailable`; un fallo de lectura de la base devuelve 503 con years nulo, no una lista inventada. No se presupone que los años importados sean exhaustivos ni que las series locales sean continuas a través de cambios administrativos.

Prueba HTTP real aislada 01/01/2027: dos documentos originales 238/2006 y 3726/2007 en PostgreSQL 17/Redis desechable. Para Galicia y A Coruña, el endpoint devolvió HTTP 200 parcial y seleccionó exactamente 3 filas de 2006 y 4 de 2007 en cada ámbito, con columnas originales y SHA-256 coincidentes con las lecturas independientes. El año 2005 no importado en la base de prueba fue `not_imported`, no cero. No se mantiene una base poblada; no se efectuó despliegue ni se programó la recogida.


## Verificación completa de comparaciones (01/01/2027)

Una prueba puntual local de ingestión real registró 25 documentos y 8574 filas
en PostgreSQL 17/Redis desechables; los 25 hashes de los originales coincidieron
con lecturas independientes anteriores. Cinco consultas de la serie 2001–2025
respondieron HTTP 200. No se conserva una base real poblada.

En una segunda prueba **offline**, se reconstruyeron fixtures a partir del
contenido ya leído y normalizado, sin repetir peticiones de red a IGE.
Se compararon exactamente los valores, columnas, procedencia y atribución
de 125 pares de año y territorio (Galicia y cuatro provincias, 25 años,
470 filas de métricas). Los SHA de los fixtures no son los SHA de los
documentos originales y no se usan como prueba de autenticidad de la fuente.
La serie 2025–2026 devolvió HTTP 200 parcial y un dato 2026 no importado,
con valores y recuento seleccionado nulos. La interfaz histórica y la
recopilación periódica no están implementadas; no se ha desplegado nada.
