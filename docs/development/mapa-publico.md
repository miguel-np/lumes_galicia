# Mapa público y fuentes

La portada combina partes disponibles, observaciones térmicas y avisos ciudadanos recientes. Si faltan los tres, abre el último año del archivo estático y lo identifica como histórico. La ruta `/map` permite consultar las fuentes actuales, filtrar avisos publicados (también antiguos) y enviar uno. Los teléfonos 085 y 112 permanecen accesibles.

## Consulta local

- El buscador local de los 313 concellos sitúa un punto de referencia interior del término municipal. «A miña zona» pide permiso al navegador tras una pulsación y redondea la posición a 0,01° antes de usarla. La web no la guarda en la cuenta. No se usa para rellenar el formulario de avisos.
- El círculo de 15 km es un filtro de consulta sobre los puntos cargados, calculado con la fórmula de Haversine y un radio terrestre de 6.371 km. No representa riesgo ni distancia al frente. Puede haber avisos fuera de la página consultada. El archivo municipal selecciona por concello del punto de referencia. Para lugares sin correspondencia municipal se compara la distancia entre puntos.
- La capa regional se sirve desde `/galicia.webp`. El detalle urbano, satélite y relieve dependen respectivamente de OpenStreetMap, Esri y OpenTopoMap. El navegador consulta las teselas de la zona visible. Google Maps y Street View se abren mediante enlaces que incluyen las coordenadas y dependen de la cobertura de Google.
- [Créditos cartográficos, licencias y método de selección](../../apps/web/public/cartografia.txt). Los 474 perímetros simplificados de EFFIS de 2016–2025 son una selección de áreas de al menos 20 ha. Las etiquetas corresponden al municipio de un punto interior de cada geometría. No indican la ignición. Superficie y fecha proceden de la recopilación enlazada. No se derivan cifras municipales sumando polígonos.

## Conexiones

Configurar `NEXT_PUBLIC_API_URL` con el origen público de Symfony antes de compilar. El navegador lee avisos cada 30 segundos y estadísticas de 24 h y detecciones cada minuto. El refresco de pantalla no descarga datos nuevos de la NASA. Se necesitan las [instantáneas FIRMS](firms-ingestion.md) y los [documentos del IGE](ige-official-year-reader.md) previamente cargados. La pestaña Zona consulta la serie territorial 2001–2025 y distingue vacíos y conflictos. Las observaciones de VIIRS NOAA-20 incluyen el rectángulo de cobertura, con áreas limítrofes. Una observación no identifica un incendio confirmado.

La pestaña Tempo consulta directamente Open-Meteo con latitud y longitud redondeadas, en el navegador, sin clave ni credenciales de la aplicación. El proveedor recibe también la IP de la conexión. Ver [atribución, condiciones y límites de uso](https://open-meteo.com/en/terms) antes de desplegar. Se muestran estimaciones actuales y las doce horas siguientes en horario peninsular. El rumbo de procedencia del viento se convierte al de destino sumando 180° módulo 360°. La flecha no representa desplazamiento del fuego. Hay un límite de espera de nueve segundos y un corte temporal si falla más del 30 % de solicitudes del último minuto. El refresco es cada diez minutos mientras la pestaña permanece abierta.

## Partes y previsiones de avance

La integración está desactivada de fábrica. Un operador autorizado revisa el documento oficial, comprueba los tiempos y la localización, y asigna un ID estable a cada incendio. El mismo ID se usa para vincular las actualizaciones posteriores de ese incendio. Los lectores de archivo de la Xunta pueden ayudar a revisar el documento original desde el entorno local. El flujo de publicación requiere una decisión editorial explícita.

Con Node 26, guardar el JSON de revisión fuera de los directorios públicos y publicar desde la raíz del proyecto:

```bash
OFFICIAL_BULLETIN_DB=/ruta/privada/partes.sqlite node apps/web/bin/publish-bulletins.mts /ruta/privada/revision.json
```

La ruta de la base debe pertenecer al operador. Configurar el mismo `OFFICIAL_BULLETIN_DB` en la web (montaje de solo lectura) y compilar con `NEXT_PUBLIC_OFFICIAL_BULLETINS=true`. No incluir la base en la imagen, el repositorio ni el servidor de archivos estáticos. Sin la ruta configurada, se conserva la opción anterior de servir `/partes.json` del mismo origen.

Cada publicación es transaccional y representa el conjunto revisado a la hora `asOf`. Los incidentes que se omiten salen del mapa y sus partes quedan en el registro. Publicar una corrección añadiendo un nuevo parte con su fecha y fuente. Las publicaciones antiguas o incompatibles dejan intacta la última versión. Tras 30 minutos, la API deja de servir el conjunto. Una conexión fallida con una base configurada da 503. La operación usa una base SQLite local, que debe ser montada desde almacenamiento persistente en la máquina del editor. No lee ni escribe las bases de datos del sandbox de revisión.

El registro comprueba el origen de los enlaces y el formato de cada revisión. La automatización de la obtención de partes y su equivalencia editorial dependen de la fuente y el operador. Los fotogramas de un modelo oficial se asocian al último parte activo, con fecha de emisión, vigencia e incertidumbre. No se calcula la propagación a partir de los datos del RSS o del viento.

El [contrato ejecutable](../../apps/web/src/lib/bulletins.ts) requiere fechas ISO 8601 con zona, posiciones WGS84 y estos campos.

| Objeto | Contenido |
| --- | --- |
| Documento | `asOf` (última comprobación real del conjunto), `incidents` (lista de hasta 500 partes). Se consulta cada 30 s y se descarta tras 30 minutos. |
| Incidente | `id` estable y único, `name`, `region` como código provincial de dos cifras, `latitude`, `longitude`, `precision` textual y `updates`. Omitir los casos sin una localización documentada. |
| Actualización | `time`, `summary`, `state` (activo, estabilizado, controlado o extinguido), `source` HTTPS de mediorural.xunta.gal, www.xunta.gal o www.miteco.gob.es. Orden cronológico estricto. |
| `forecast` opcional | Solo para un parte activo. Incluir `model`, `source`, `uncertainty`, `issuedAt`, `validUntil` y `frames`. La emisión debe ser igual o posterior al último parte y la vigencia máxima es de 24 horas. |
| Paso de previsión | `time`, `latitude`, `longitude`, `bearing` (rumbo de avance en grados desde el norte, sentido horario) y `speedKmh`. Los valores deben proceder del modelo publicado. |

La animación requiere dos o más pasos futuros vigentes. La cadencia del reproductor facilita la lectura y no representa tiempo real. La interfaz mantiene el parte cuando falta la previsión. Nunca estima propagación a partir del viento, dos puntos de FIRMS o la proximidad de avisos. El mapa no sustituye las indicaciones oficiales de emergencias.

## Actualización automática y observaciones de zona

Los servicios opcionales de Compose `firms-refresh` y `xunta-refresh` tienen
perfiles independientes. Tras el arranque de Symfony y sus migraciones,
consultan NASA FIRMS cada diez minutos y el RSS de Medio Rural cada quince,
respectivamente. Al fallar una consulta, esperan el mismo intervalo. FIRMS
necesita `NASA_FIRMS_API_KEY` en la configuración privada del servicio.
El proceso de la Xunta usa `XUNTA_RURAL_SYNC_ENABLED=1` y guarda la última
lectura correcta en el Redis compartido, con bloqueo entre procesos y
validez de 45 minutos. El lector diagnóstico anterior sigue limitado a dev/test.

```bash
docker compose --env-file .env.local -f infra/docker/docker-compose.yml up -d xunta-refresh
docker compose --env-file .env.local -f infra/docker/docker-compose.yml up -d firms-refresh
```

La ruta `GET /api/official/xunta/notices` sirve únicamente enlaces y fechas
de las notas que coinciden con el filtro conservador del RSS. La ficha de un
incendio requiere un parte revisado. La selección de noticias carece de
coordenadas y no determina si hay incendios activos. Sin una lectura vigente
la ruta responde 503. El mapa enlaza también a la página de comunicados.

En la pestaña Zona, `GET /api/firms/history?lat=42.80&lon=-8.50` consulta
PostGIS y muestra hasta 100 detecciones archivadas en las últimas 72 horas
y a 15 km del punto redondeado. La fecha corresponde al paso del satélite.
Se pueden consultar los puntos y su potencia radiativa en el mapa.
La cobertura depende de las instantáneas capturadas y los pasos del satélite.
Las detecciones cercanas pueden tener causas diferentes. Su distancia en km
se mide desde el punto de consulta hasta la observación.

Si un modelo oficial publica un perímetro, el paso de previsión puede incluir
`perimeter` como anillo exterior cerrado de coordenadas GeoJSON
`[longitud, latitud]`, con hasta 2.000 posiciones. Se anima la geometría
publicada de cada paso. Si falta, se muestra la posición publicada. El visor
retira la previsión al vencer `validUntil`, incluso si permanece abierta la ficha.

### Previsión vinculada a un parte vigente

Para publicar la salida revisada de un modelo sin volver a publicar los
partes, preparar un JSON con `incidentId`, `partTime`, `partSource` y
`forecast` con los campos de la tabla anterior. Los tres primeros campos
identifican el incendio, la fecha y el enlace del último parte activo.

```bash
OFFICIAL_BULLETIN_DB=/ruta/privada/partes.sqlite node apps/web/bin/publish-bulletins.mts --forecast /ruta/privada/prevision.json
```

El comando rechaza modelos caducados, entregas antiguas o asociadas a un parte
que ha cambiado, y resultados sin al menos dos pasos vigentes. No cambia la
hora de revisión `asOf`. Si caduca el conjunto de partes, caduca su exposición
pública aunque el modelo todavía tenga pasos previstos. La siguiente revisión
del conjunto puede volver a incluir la previsión si sigue asociada al parte
vigente. El comando admite resultados publicados tras el último parte. La
generación y validación científica siguen a cargo del proveedor del modelo.
