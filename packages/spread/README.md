# Ensayo retrospectivo de propagación

Herramienta local para evaluar Pyretechnics con un campo meteorológico constante en
el tiempo y variable en el espacio. No se conecta a producción ni genera partes.
La prueba sintética comprueba el software. Se desconoce la precisión para Galicia.

## Ejecución con Python 3.12 en Linux x86-64

Desde packages/spread, con archivos locales de confianza y un entorno aislado.

```bash
python3.12 -m venv /tmp/lume-spread-env
source /tmp/lume-spread-env/bin/activate
python -m pip install --only-binary=:all: -r requirements.txt
python -m pip check
python -m unittest -v
python replay.py inicio.tif observado.tif
```

[Pyretechnics](https://github.com/pyregence/pyretechnics) tiene licencia
EPL-2.0 con Commons Clause. El proveedor exige licencia separada para uso
comercial. Revisar las condiciones antes de integrarlo en un servicio.
El motor se instala aparte y queda fuera de las imágenes de la aplicación.

## Preparación de cada caso

Usar dos GeoTIFF alineados EPSG 25829 (ETRS89 / UTM 29N), norte arriba, sin
rotación, de 16 a 2048 celdas por lado, píxel cuadrado de 5 a 100 m, sin huecos.
Reservar margen alrededor del incendio. Se rechazan huellas que toquen el borde.
Asignar a ambos etiquetas de dataset `incident` (mismo ID), `source` (referencia
al manifiesto de fuentes y versiones) y `at` (instante ISO 8601 con zona horaria).
En el inicial, `available_by` es la última disponibilidad entre todas las entradas.
Debe ser anterior o igual a `at`. Verificar documentalmente las fechas y la
identidad del incendio. El programa solo comprueba los metadatos declarados.

En inicio.tif usar las siguientes descripciones de banda, en este orden.
Los límites de importación se consultan en LIMITS de replay.py.

1. slope (desnivel/distancia horizontal), aspect (orientación descendente en grados).
2. fuel_model (código Pyretechnics con equivalencia local documentada).
3. canopy_cover (fracción), canopy_height y canopy_base_height (m), canopy_bulk_density (kg/m³).
4. wind_speed_10m (km/h), upwind_direction (desde donde sopla en grados).
   Referir ambos ángulos al norte de la cuadrícula, en sentido horario.
5. fuel_moisture_dead_1hr, fuel_moisture_dead_10hr, fuel_moisture_dead_100hr,
   fuel_moisture_live_herbaceous, fuel_moisture_live_woody y foliar_moisture
   (kg de agua por kg seco). La humedad relativa del aire mide otra magnitud.
6. burned (0 o 1, superficie ya quemada, todo el contorno se considera activo).

En observado.tif usar solo burned, huella acumulada observada independientemente
entre 1 y 60 minutos después. Rasterizar ambos polígonos por centro de píxel.
Revisar manualmente las discrepancias si la segunda huella excluye celdas iniciales.
No reconstruir la evolución a partir de un perímetro final o de focos FIRMS.

## Interpretación y decisión

Comparar el modelo con mantener fija la huella inicial (persistence). IoU es el
área común dividida por la unión. Revisar también las hectáreas omitidas y
excedentes. Las velocidades en km/h miden el desplazamiento medio de los
extremos norte, este, sur y oeste de la huella durante el intervalo. Dependen
de la resolución y pueden corresponder a frentes distintos. No estiman la
llegada a una vivienda. No se simulan extinción, saltos por pavesas ni cambios
de viento durante el intervalo.

Antes de considerar uso operativo, separar incendios completos y campañas
para calibración y evaluación independiente. Registrar también los casos
descartados y sus motivos. Comparar por horizonte, combustible, relieve y viento,
estudiar los peores errores de omisión y revisar con especialistas. Evaluar
una corrección con IA solo si reduce errores en esos mismos casos reservados.
El mapa debe seguir limitado a previsiones revisadas con fuente y vigencia.

## Preparar un caso a partir de perímetros observados

`prepare_case.py` convierte dos colecciones GeoJSON WGS84 (RFC 7946) de
polígonos de superficie quemada y un GeoTIFF de entradas en los archivos del
ensayo. El GeoTIFF debe traer las 15 bandas de entradas (puntos 1 a 5), con los
nombres y el orden indicados arriba, sin la banda `burned`. El conversor usa
la cuadrícula del GeoTIFF, reproyecta los polígonos y rasteriza por centro de
píxel. Verifica los límites espaciales, el intervalo, el orden temporal y la
inclusión de la huella inicial en la observada. Revisa antes la validez
topológica de las geometrías y que los productos describan el mismo incendio.

El manifiesto es local. Las rutas relativas se resuelven desde su directorio.
Las referencias de fuente deben identificar productos concretos y sus versiones.
Este ejemplo contiene referencias ficticias para ilustrar el formato.

```json
{
  "incident": "ID-DEL-INCENDIO",
  "inputs": {
    "file": "capas.tif",
    "source": "Referencias y versiones de relieve, combustible, humedad y meteorología",
    "available_by": "2025-08-01T09:55:00Z"
  },
  "start": {
    "file": "inicio.geojson",
    "source": "ID y versión de la observación inicial",
    "at": "2025-08-01T10:00:00Z",
    "available_by": "2025-08-01T10:00:00Z"
  },
  "end": {
    "file": "observado.geojson",
    "source": "ID y versión de la observación posterior",
    "at": "2025-08-01T10:30:00Z"
  }
}
```

```bash
python prepare_case.py /datos/incendio/caso.json /datos/incendio/preparado
python replay.py /datos/incendio/preparado/inicio.tif /datos/incendio/preparado/observado.tif
```

El directorio padre debe existir y el directorio de salida debe ser nuevo.
`at` es la hora de observación de la huella. En el caso inicial,
`available_by` es la hora en que la geometría podía usarse. El diseño actual
arranca en `start.at`. Si el producto inicial se publicó después de la
observación, registra el desfase y descarta el caso para este protocolo.
La fecha de publicación de la huella posterior puede ser posterior a su
observación. Registra ambas fechas en la ficha de cada producto.

## Localizar casos en Galicia

| Fuente | Qué revisar |
| --- | --- |
| [Copernicus EMS Rapid Mapping](https://mapping.emergency.copernicus.eu/) | Productos de delimitación y seguimiento por área de interés. Anotar la hora de adquisición de la imagen, la hora de disponibilidad de cada perímetro y el identificador de producto. |
| [EFFIS](https://effis.jrc.ec.europa.eu/) y [NASA FIRMS](https://firms.modaps.eosdis.nasa.gov/) | Localizar incendios candidatos. Revisar la resolución y la naturaleza de cada producto. Los focos térmicos carecen de un contorno de superficie quemada. |
| [MeteoGalicia](https://www.meteogalicia.gal/) | Guardar la hora de emisión y vigencia del viento y la meteorología. Documentar aparte el método y la procedencia de la humedad de combustible. |
| [IGN y CNIG](https://centrodedescargas.cnig.es/) y [MITECO](https://www.miteco.gob.es/) | Relieve y cartografía forestal. Conservar versión y fecha de la cobertura y documentar la equivalencia entre las clases locales y los modelos de combustible. |

Priorizar pares independientes del mismo incendio y registrar los descartes
por desfase, intervalo, cobertura o falta de trazabilidad. Si solo se consiguen
pares separados por más de una hora, usar el inventario para evaluar otro
horizonte con meteorología adecuada y un protocolo propio.

## Presentación en el mapa tras la validación

- Abrir la evolución desde el detalle del incendio. Mostrar junto al mapa
  la hora de observación, la hora de emisión y la vigencia de la previsión.
- Ofrecer selección manual de instante y reproducción iniciada por la persona.
  Diferenciar el perímetro observado, el previsto y la incertidumbre mediante
  texto y patrones de línea además del color. Mantener el control de pausa y
  navegación por teclado también en móvil.
- Mostrar dirección, avance medio en km/h y zonas potencialmente afectadas
  para el instante seleccionado según las métricas que hayan sido validadas.
  Expresar la incertidumbre con el horizonte y el conjunto de casos evaluado.
- Usar un estado explícito de previsión no disponible o caducada. Mantener
  visible la última observación con su fecha y su fuente.
