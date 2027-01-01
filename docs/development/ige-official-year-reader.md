# Lectura local de estadística oficial IGE (#177)

La aplicación permite comprobar una selección anual de las tablas públicas de incendios del IGE. Es una lectura explícita de desarrollo (`dev`; en `test` se usa el cliente HTTP ficticio configurado por el proyecto). No guarda datos, no toca PostgreSQL, no hay endpoint público, no usa credenciales y no tiene proceso periódico. No debe utilizarse contra producción ni equipararse con una importación histórica completa. Los fallos devuelven `{"status":"unavailable"}` y código 1, nunca una estadística de cero.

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

Comprobación real local 01/01/2027: 3726/2007, 3726/2025, 238/2001 y 238/2006, 2442 filas de cuatro selecciones, misma salida `data` y SHA-256 que una lectura HTTPS independiente de los mismos documentos. La tabla 3726/2025 también concordó en una selección mínima JSON/CSV. Los datos no se incluyen en el repositorio ni se consultan en CI. No se ha verificado exhaustividad histórica, revisión definitiva de cada año, ni persistencia, comparativas o presentación pública.

Condiciones del IGE: conservar sus datos, metadatos y enlaces; la futura interfaz que utilice el servicio debe mostrar el aviso exigido `Este produto emprega a API de datos do Instituto Galego de Estatística (IGE), pero non está certificado ou aprobado polo IGE`. Las métricas derivadas deberán diferenciarse de las cifras originales. No consultar IGE por cada visita. La fuente describe estadística anual, **no incidencias actuales** ni información de emergencias.
