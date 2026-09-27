# Seguridad

## Objetivo

Fartura aplica defensa en profundidad y mínimo privilegio.

## Autenticación

- Password hasher de Symfony.
- Recuperación con tokens de un solo uso y expiración.
- Verificación de email cuando corresponda.
- 2FA para cuentas administrativas en producción.
- Expiración y revocación de sesiones o tokens.

## Autorización

No confiar en el frontend. Cada operación sensible comprueba permisos en servidor mediante roles y Voters.

## Entrada

Toda entrada externa se considera no confiable: formularios, JSON, query parameters, cabeceras, uploads y contenido importado. Validar tipo, tamaño, formato y rango.

## Subidas

Limitar tamaño, validar MIME real, rechazar extensiones peligrosas, generar nombres aleatorios, almacenar fuera del document root, procesar de forma asíncrona y eliminar metadatos cuando corresponda.

## Web

HTTPS, HSTS, CSP, X-Content-Type-Options, Referrer-Policy, Permissions-Policy y cookies seguras cuando correspondan. Rate limiting en login, recuperación, comentarios y endpoints costosos.

## Datos personales

Aplicar minimización. Nunca registrar contraseñas, tokens, cookies de sesión, secretos ni datos personales innecesarios.

## Dependencias

Cada cambio de dependencias ejecuta auditoría. Vulnerabilidades críticas o explotables bloquean el release.

## Secretos

Nunca almacenar .env reales, claves privadas, tokens, credenciales cloud ni dumps de producción. Usar secret stores del entorno de despliegue.
