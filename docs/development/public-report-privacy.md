# Representación pública de los avisos (#96)

Decisión de producto aprobada por el propietario el 01/01/2027: ubicación aproximada (cuadrícula de alrededor de un kilómetro) y descripción revisada por moderación; las coordenadas exactas, el texto original y las evidencias privadas se conservan para moderadores autorizados. No es una fuente oficial ni un sistema de navegación o respuesta a emergencias.

## Diseño y límites

- La proyección pública aplica redondeo en servidor a dos decimales (cuadrícula de 0,01 grados: alrededor de 1 km en Galicia). Incluye metadatos de aproximación; la interfaz identifica la limitación en mapa, marcador y detalle. No muestra coordenadas exactas ni supone que el centro del área sea el foco de incendio.
- Campo nullable separado `public_description` (máximo 1000 caracteres), sin migración automática desde el original. Solo se escribe en la aprobación de moderación autorizada y transaccional, cuando se facilita texto expresa e independientemente revisado. Una aprobación sin texto publica únicamente los demás datos públicos. Rechazar nunca publica el texto. Las notas internas no se copian.
- La revisión muestra el original privado y un campo público inicialmente vacío con instrucciones para excluir identidades, domicilios, teléfonos, detalles identificables y otros datos personales. Si se redacta descripción pública, requiere confirmación explícita de revisión; no se presupone que una comprobación humana garantice anonimización absoluta.
- Los registros previamente publicados sin descripción revisada no exponen el original; se muestra la ausencia de descripción pública, no un texto inventado. No se toca ningún registro real ni se ejecuta backfill.
- Se mantienen privacidad de imágenes originales, estado directo solo para validados, autorización de moderación, reglas de concurrencia y protección de sesión. No introduce proveedores, envío a emergencias ni despliegue.

## Regresión

Validar lista anónima (incluidas las versiones del contrato), detalle, redondeo, registros históricos sin revisión, edición separada, aprobaciones sin texto, intentos de texto sin confirmación y por usuarios ajenos, rechazo y replay, y que las coordenadas y descripción originales permanecen intactas para moderación autorizada. Pruebas reales locales PostGIS/Redis y navegador en 320/375/1440, sin datos reales.
