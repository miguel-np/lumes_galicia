# Ciclo de sesión y credenciales (#98)

## Navegador: reautenticación segura

La alternativa web elegida en esta fase es explícita: la sesión de NextAuth
solo autoriza mientras el JWT firmado por Symfony siga vigente. Se utiliza
el UUID estable en el nuevo claim `sub`, tanto en login como en refresh. Se
conserva el identificador de login configurado por Lexik. El backend verifica
la firma y los permisos de cada petición; leer vencimiento y sujeto en
JavaScript no sustituye esa comprobación.

- No se guarda ningún JWT en localStorage; se limpia la clave antigua si
  existe. Las lecturas públicas no envían un token. Una petición privada
  obtiene el token vigente de la sesión actual, no de otro usuario o de
  un estado obsoleto. El token de acceso sigue siendo accesible a la
  aplicación cliente mientras la sesión es válida; no es una arquitectura
  BFF con token de acceso únicamente en cookie HttpOnly.
- El token de refresco que devuelve el backend se revoca inmediatamente
  desde el servidor NextAuth porque la web no lo utiliza. Nunca se guarda
  ni envía al navegador. Si esa revocación no puede verificarse, no se
  inicia una sesión web.
- La expiración del JWT corta la autorización de las rutas privadas, limpia
  identidad/roles/token en la sesión y presenta acceso de nuevo. No se
  reenvían mutaciones tras 401 o si se desconoce su resultado por fallo
  de red. Un borrador de aviso no se convierte silenciosamente en anónimo
  si la sesión ha caducado.
- El retorno después de autenticarse queda restringido al propio origen.
  Cerrar sesión elimina la sesión NextAuth. Un JWT de acceso ya emitido
  caduca a su TTL (3600 s por defecto, configurable); no se afirma una
  revocación instantánea de un JWT sustraído.

## Clientes directos de la API

Los nuevos refresh tokens se almacenan con SHA-256 (token aleatorio de alta
entropía) mediante la funcionalidad del paquete Gesdinet. Para evitar
invalidar sesiones existentes sin autorización, los tokens históricos
en claro se admiten transitoriamente: al usarse se reescriben y rotan.
Desactivar esa compatibilidad, o revocar credenciales ya emitidas, requiere
revisar las sesiones reales, una decisión de operación y un entorno autorizado.

- `POST /api/auth/refresh`: JSON con `refresh_token`, nunca en la URL o
  cookies alternativas. La rotación es de un solo uso, sin reiniciar el
  TTL total. Un cliente conserva el token nuevo y descarta el previo.
- `POST /api/auth/revoke`: JSON con el mismo token, devuelve 204 tanto
  si se revoca como si ya no existe. No revela cuenta ni estado del token.
- Ambas rutas aplican el limitador y un bloqueo de sesión PostgreSQL por
  hash del token antes de la autenticación. Una segunda solicitud concurrente
  no utiliza el mismo token simultáneamente (409/401). Se libera en la
  respuesta y al finalizar la petición. Esta garantía supone el modelo
  actual de conexión PostgreSQL directa; revisar si cambia a un pool de
  transacciones externo. No se envían credenciales en SQL ni en mensajes
  públicos de error.
- Las respuestas de autenticación utilizan no-store. No iniciar refresh
  automáticamente sobre mutaciones ni repetir solicitudes cuyo resultado
  sea incierto.

La renovación transparente web requeriría diseñar un almacenamiento de
sesión BFF coordinado y protegido por CSRF, especialmente para carreras entre
pestañas y revocación. Esta corrección no afirma haberlo implementado.
Se verifican reautenticación segura, expiración, perfil propio, retorno y rotación
/revocación de clientes API en un entorno local con credenciales exclusivamente
sintéticas, sin datos ni sesiones de producción.
