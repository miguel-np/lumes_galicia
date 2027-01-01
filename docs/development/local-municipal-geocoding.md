# Geocodificación municipal local (#101)

El proveedor remoto anterior recibía las coordenadas del informe durante cada
lectura pública y consulta de estado. Ahora la aplicación resuelve el concello
y provincia una sola vez al recibir el aviso, con una consulta espacial al
PostGIS local. Guarda el resultado y la versión de su fuente; las lecturas,
filtros y paginación usan estos campos persistidos. No se envían coordenadas
a Nominatim ni se registran coordenadas en logs de geocodificación. No existe
fallback remoto. Un conjunto ausente, una posición fuera de Galicia o varias
geometrías coincidentes dejan el resultado desconocido. La zona de 40 metros
de un límite municipal también se considera incierta; no es una certificación
de la posición del incendio.

## Fuente y licencias

- Origen: Instituto de Estudos do Territorio, Xunta de Galicia, conjunto
  [Límites administrativos de Galicia](https://abertos.xunta.gal/gl/catalogo/territorio-vivienda-transporte/-/dataset/0343/limites-administrativos-galicia).
- [Servicio oficial](https://ideg.xunta.gal/servizos/rest/services/LimitesAdministrativos/LimitesAdministrativos/MapServer),
  grupo «Concellos (Febreiro 2026)», subcapa 12 de polígonos (la de mayor
  resolución publicada), sistema de referencia exportado EPSG:4326.
- Base de límites administrativos del IGN; [información sobre geometría e
  incertidumbre](https://centrodedescargas.cnig.es/CentroDescargas/limites-municipales-provinciales-autonomicos).
- Licencia del conjunto del IET: **CC BY-SA 4.0**, atribución a IET / Xunta de
  Galicia, límites IGN. El conjunto de datos y sus derivados se mantienen
  separados del código propietario. No se redistribuye una copia de la
  geometría en el repositorio. Conservar atribución, licencia y fecha al
  compartir el conjunto o un derivado de él.
- Descarga verificada 01/01/2027: 313 entidades, 10.897.111 bytes, SHA-256
  `d4d0918397600cbd274885d472125e04eabe56d3e31ec466ae875eb76e12bc5e`.
  La fecha de referencia del grupo oficial es febrero de 2026, no la fecha de
  descarga. Se verificaron 93 municipios de A Coruña, 67 de Lugo, 92 de
  Ourense y 61 de Pontevedra. Todos los polígonos válidos en PostGIS.

## Preparación explícita de un entorno aislado

La importación **no es automática** y no se ejecuta en migraciones, CI, ni
producción. El operador obtiene el archivo de la fuente, verifica procedencia,
licencia y huella, y aplica la importación a la base autorizada de pruebas.
Este GET público descarga exclusivamente cartografía, no coordenadas de avisos.

```bash
curl --fail --show-error --get \\
  'https://ideg.xunta.gal/servizos/rest/services/LimitesAdministrativos/LimitesAdministrativos/MapServer/12/query' \\
  --data-urlencode 'where=1=1' \\
  --data-urlencode 'outFields=CODPROV,CODCONC,PROVINCIA,CONCELLO,NATCODE' \\
  --data-urlencode 'outSR=4326' \\
  --data-urlencode 'returnGeometry=true' \\
  --data-urlencode 'f=geojson' -o municipalities.geojson
sha256sum municipalities.geojson
php bin/console app:geo:import municipalities.geojson SHA256_VERIFICADO
```

El servicio puede modificar el conjunto publicado en el futuro: no debe
asumirse que una descarga posterior tiene la huella anterior. Se debe revisar
la versión de origen, los 313 identificadores, las cuatro provincias y la
validez geométrica antes de aprobar el nuevo conjunto. El importador comprueba
el fichero acotado y su hash, valida estructura, códigos, nombres, geometría,
extensión y transacción de sustitución. Si falla, conserva el conjunto previo.
El índice GiST evita examinar los 313 polígonos completos en cada consulta.

Los informes históricos que nunca tuvieron una asignación local siguen como
desconocidos, sin consulta remota ni inferencia por cercanía. No se ha
iniciado un backfill de datos existentes. Una migración de esos informes o un
cambio de precisión pública requiere una operación expresamente autorizada.
El dato persistido refleja la versión en el momento de la ingestión.

El conjunto solo establece límites municipales: **no contiene IRDI, incendios
activos, ni información operativa de emergencias**. Puede ser una base
geoespacial para #17 únicamente si más adelante se integra un dato IRDI
autorizado y vigente por código de municipio.

Pruebas: integración local PostgreSQL/PostGIS de puntos conocidos,
incertidumbre de límite, posición sin coincidencia, persistencia tras retirar
el conjunto de prueba y filtro de municipio/provincia. La descarga oficial
se validó en una base efímera, sin introducir ningún dato de usuarios.
