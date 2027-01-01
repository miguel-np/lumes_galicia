# Aislamiento y disponibilidad de proveedores (#54)

El contador anterior solo registraba fallos. Por tanto, cualquier fallo
equivalía a una tasa del 100 %, una llamada fallida podía abrir el circuito
de todos los proveedores y el estado desaparecía al cambiar de proceso.

## Protección actual

- Un circuito independiente por proveedor (FIRMS, MeteoGalicia, Google
  Vision, Rekognition y Hive), con espacio de nombres por entorno.
- Redis conserva contadores por segundo de éxitos y fallos, acotados por la
  ventana temporal (60 s por defecto), con reloj Redis y operaciones Lua
  atómicas. El umbral es **superior** al 30 %, con mínimo configurable de
  cinco solicitudes para no abrir por una muestra aislada.
- Circuito abierto durante el periodo de enfriamiento configurable (600 s
  por defecto). Al terminar solo un worker obtiene una prueba semiabierta,
  con plazo acotado. Una respuesta tardía de otro worker no cierra el
  circuito. El éxito de la prueba cierra y limpia; su fallo vuelve a abrir.
  Una prueba abandonada caduca y permite una nueva prueba sin dejar un
  worker bloqueado indefinidamente.
- Si Redis no está disponible, falla cerrado: el proveedor no se invoca.
  Los registros de error no incluyen URLs autenticadas, claves ni imágenes.
  Las métricas sin estado disponible no se presentan como una tasa cero.
- Un fallo de MeteoGalicia, falta de configuración, circuito abierto,
  formato incompleto o valores fuera de rango devuelven dato desconocido.
  No se inventan temperatura, viento, humedad ni precipitación y no se
  actualiza la fecha de un riesgo municipal si no existe un dato válido.
  La fórmula climática interna no es el IRDI oficial.

Configuración no secreta: `CIRCUIT_BREAKER_THRESHOLD`,
`CIRCUIT_BREAKER_WINDOW`, `CIRCUIT_BREAKER_COOLDOWN`,
`CIRCUIT_BREAKER_MIN_REQUESTS`. El tiempo de prueba semiabierta es 60 s,
superior a los timeouts actuales del proveedor. El acceso a Redis utiliza
la configuración existente y no activa servicios externos.

## Alcance

FIRMS utiliza almacén de última captura y distingue ausencia/caducidad en
#106. La API de salud solo evalúa el núcleo (#148). Los proveedores de
imágenes siguen deshabilitados por defecto (#52); anotaciones parciales o
malformadas no generan una decisión automática. La protección de circuitos
no supone que exista consentimiento ni configuración de un proveedor real,
ni autoriza envío de fotografías privadas. El modelo local certificado y
la validación con claves/entorno autorizados permanecen pendientes.

Pruebas: Redis real local con instancias independientes, éxito/error, tasa
exacta, aislamiento, ventana, enfriamiento, prueba abandonada y caída de
Redis; diez procesos PHP simultáneos después del enfriamiento, exactamente
uno autorizado. Clientes externos únicamente simulados. Sin modificar
Redis ni otros servicios de producción.
