# Sentry 6 y privacidad del diagnóstico

La actualización de `sentry/sentry-symfony` 6 y `sentry/sentry` 5 no activa
ningún proveedor externo. El DSN es nulo en desarrollo y pruebas; únicamente
se contempla una configuración externa expresa en el entorno de producción,
que no forma parte de esta validación ni está autorizada por esta actualización.

La versión 5 del SDK elimina el antiguo `send_default_pii: false` y amplía
la recogida automática si se aceptan los nuevos valores por defecto. Por ello
se restringen explícitamente usuario, IP, cookies, cabeceras, cuerpos HTTP,
parámetros URL, datos de IA, parámetros SQL, colas, argumentos de pila y
líneas de contexto. Se desactivan trazas, breadcrumbs y telemetría no asociada
a errores; no se incrementa el umbral de captura de errores existente.

El antiguo handler de Monolog se sustituye por los dos handlers de incidencias
que distinguen mensajes sin excepción y registros con una excepción, ambos
con nivel ERROR. `SentryPrivacyFilter` descarta contenido de petición, usuario,
contexto extra, tags, breadcrumbs y mensajes libres antes de la hipotética
serialización externa, preservando la estructura del error y tipo de excepción.
Los registros locales son independientes y mantienen su configuración.

Se validan ambos handlers con un cliente simulado, sin transporte ni DSN,
y las opciones estrictas del SDK mediante el contenedor. Los contenedores
Symfony dev/test/prod se compilan únicamente en local, con DSN vacío. Esta
prueba no certifica el tratamiento de datos de un servicio externo ni concede
permiso para enviar eventos reales. Cualquier activación futura requiere
revisión de destino, contenido, base de legitimación, retención y aprobación.

Referencias oficiales de las migraciones:
- [SDK PHP 5](https://github.com/getsentry/sentry-php/blob/master/UPGRADE-5.0.md)
- [Symfony SDK 6](https://github.com/getsentry/sentry-symfony/blob/master/UPGRADE-6.0.md)
