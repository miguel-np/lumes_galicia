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
