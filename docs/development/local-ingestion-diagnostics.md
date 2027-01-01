# Diagnóstico local de ingesta (#148)

Comando de observación puntual y **solo lectura** para el entorno de calidad.
No se registra endpoint HTTP, no se contacta con FIRMS ni con otra fuente,
no se ejecuta ningún worker ni se envían alertas; no se programa su ejecución.
Solo se admite `APP_ENV=dev/test` y una base configurada en loopback. Usar
únicamente la base local aislada, no un túnel o base de datos real. La
comprobación de configuración es una barrera contra accidentes, no autentica
el destino ni certifica que no contiene datos reales.

Con el entorno local de calidad y migraciones ya preparados:

```sh
cd apps/api
php bin/console app:diagnostics:ingestion --env=test
```

La salida JSON `status: measured` y código 0 indican que pudo leer una
instantánea diagnóstica, **no** que el sistema sea saludable o esté listo
para producción. Si no puede medir, devuelve únicamente `status: unavailable`
y código 1. No emite excepciones, credenciales ni contenidos de mensajes.
`measured_at` es UTC.

- `queue_scope: persisted_doctrine_queue_rows_only` restringe el significado a
  filas persistidas en `messenger_messages`, no a todos los transports que
  puedan configurarse ni a actividad real de un worker. Los cuatro nombres
  de cola conocidos muestran `total`, `ready_unclaimed` (disponible y sin
  entrega registrada), `delayed` (disponibilidad futura, incluyendo el
  watcher a 72 horas), `due_previously_delivered` (disponible y con entrega
  registrada; **no** implica proceso activo), y `oldest_ready_age_seconds`
  desde el instante de disponibilidad del más antiguo listo sin entrega,
  `null` si no existe. Se informa solo el número de filas de otras colas,
  nunca su nombre. La cola `failed` identifica el grupo almacenado, no una
  tasa histórica de errores. El informe no consume, reintenta, mueve ni
  borra mensajes. No selecciona `body` ni `headers`.
- `firms.metric: satellite_thermal_detections` es la vista persistida de un
  día de NOAA-20, **no** un recuento de incendios confirmados. `status` conserva
  sus estados `available`, `empty`, `stale`, `unavailable`; `current_count`
  solo tiene valor para una instantánea vigente, incluidas cero detecciones
  reales en su ámbito. `last_success_at` conserva la última obtención
  correcta si existe, incluso tras un fallo; su edad en segundos es `null`
  cuando no se conoce o hay desfase temporal hacia el futuro. No se devuelven
  identificadores, coordenadas ni registros de detección. La disponibilidad
  de IRDI, partes oficiales e históricos **no** se acredita con este dato.

Las filas y la instantánea pueden cambiar entre lecturas: el diagnóstico
es una muestra puntual local sin garantías de consistencia operativa de
un sistema concurrente. No constituye umbral de alerta, capacidad medida
ni prueba de disponibilidad real. La validación funcional usa PostgreSQL /
PostGIS y Redis aislados, datos ficticios y reloj controlado; no contacta a
proveedores. No ejecutar en bucle sin revisar costes ni activar alertas o
servicios externos hasta la fase correspondiente. #148 sigue abierta por
resto de métricas y operación; #176/#177/17 siguen pendientes de verificar
fuentes oficiales reales.
