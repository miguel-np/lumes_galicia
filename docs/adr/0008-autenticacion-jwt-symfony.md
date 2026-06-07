# ADR 0008: Autenticación JWT con Symfony Security

**Estado:** Aceptado

**Fecha:** 2024-11-22

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, Tech Leads, Security Team, Frontend Team

---

## Contexto

Lume Galicia es una plataforma con dos interfaces principales que requieren autenticación:

1. **API REST (Symfony)**: Backend que sirve datos a la aplicación web (Next.js) y potencialmente a aplicaciones móviles en el futuro. La API es el punto único de entrada para operaciones de lectura y escritura sobre reportes, usuarios, moderación, etc.

2. **Frontend Web (Next.js)**: Aplicación React con renderizado híbrido (SSR + CSR) que consume la API. Necesita mantener sesiones de usuario para funcionalidades como envío de reportes, seguimiento de reportes propios, notificaciones, panel de moderación, y panel de administración.

Requisitos de autenticación:

- **Stateless para la API**: La API no debe mantener estado de sesión en el servidor. Esto permite escalar horizontalmente los contenedores de la API sin necesidad de sticky sessions ni replicación de estado de sesión entre instancias.
- **Tokens de acceso de corta duración**: Para minimizar el riesgo en caso de robo de token, los access tokens deben tener una vida útil corta, con un mecanismo de renovación sin reautenticación completa (refresh tokens).
- **Roles jerárquicos**: Tres niveles de autorización — `ROLE_USER` (ciudadano reportante), `ROLE_MODERATOR` (moderador que revisa reportes), `ROLE_ADMIN` (administración del sistema).
- **Integración con Next.js**: El frontend necesita gestionar sesiones de usuario con una experiencia fluida (renovación silenciosa de tokens, persistencia de sesión entre recargas, protección de rutas).
- **Cumplimiento RGPD**: Los tokens no deben contener datos personales innecesarios. Solo identificadores y roles.
- **Revocación**: Capacidad de invalidar tokens de un usuario específico (por ejemplo, si se detecta actividad sospechosa o si el usuario cambia su contraseña).

## Decisión

**Implementaremos autenticación stateless JWT para la API Symfony, con NextAuth.js en el frontend para gestión de sesiones.**

### Componentes y bibliotecas

| Componente | Tecnología | Función |
|---|---|---|
| Autenticación API | `lexik/jwt-authentication-bundle` | Emisión y validación de JWT access tokens |
| Refresh tokens | `gesdinet/jwt-refresh-token-bundle` | Emisión de refresh tokens para renovación sin re-login |
| Frontend sessions | `next-auth` (Auth.js v5) | Gestión de sesiones en Next.js con proveedor de credenciales |
| Roles Symfony | Symfony Security Voters | Autorización basada en roles y permisos granulares |

### Configuración de tokens JWT

**Access Token**:
- Algoritmo: RS256 (clave asimétrica, clave privada en servidor para firma, clave pública para validación)
- Duración: **15 minutos**
- Payload: `{ sub: user_uuid, roles: ["ROLE_USER"], iat, exp, jti: unique_token_id }`
- El campo `sub` contiene el UUID del usuario (identificador interno sin información personal)
- El campo `jti` (JWT ID) permite revocación individual si es necesario

**Refresh Token**:
- Almacenado en base de datos (tabla `refresh_tokens` con FK a `users.id`)
- Duración: **24 horas**
- Rotación automática: al usar un refresh token, se emite uno nuevo y se invalida el anterior (refresh token rotation)
- Tras 24 horas de inactividad, el usuario debe reautenticarse

### Flujo de autenticación

```
[Usuario] → Credenciales (email + password) → POST /api/auth/login
    ↓
[Symfony API] → Valida credenciales con Symfony Security (UserProvider + PasswordHasher)
    ↓
[LexikJWTAuthBundle] → Emite access_token (15 min) + refresh_token (24h)
    ↓
[Frontend Next.js] → NextAuth.js almacena access_token en session (httpOnly cookie via API route)
    ↓
[Peticiones subsiguientes] → Authorization: Bearer <access_token>
    ↓
[Cada 15 min] → NextAuth.js detecta token expirado, usa refresh_token en POST /api/auth/refresh
    ↓
[Refresh endpoint] → Gesdinet bundle valida refresh_token, rota (revoca anterior, emite nuevo par)
```

### Roles y permisos

| Rol | Descripción | Permisos |
|---|---|---|
| `ROLE_USER` | Ciudadano registrado | Crear reportes, ver sus reportes, editar perfil, recibir notificaciones |
| `ROLE_MODERATOR` | Moderador de reportes | Ver cola de moderación, aprobar/rechazar reportes, ver imágenes originales, añadir notas de moderación |
| `ROLE_ADMIN` | Administrador del sistema | Todo lo de MODERATOR + gestionar usuarios, ver logs de auditoría, configurar parámetros del sistema, acceder a dashboard de métricas |

Los permisos se implementan con Symfony Voters, que permiten lógica de autorización granular más allá de los roles (por ejemplo, "un usuario puede editar su propio reporte pero no el de otro").

### Seguridad de tokens

- **Almacenamiento en frontend**: NextAuth.js almacena el access token en una cookie `__Secure-next-auth.session-token` con flags `HttpOnly`, `Secure`, `SameSite=Lax`. El cliente React nunca accede directamente al token.
- **Renovación silenciosa**: NextAuth.js configura un `jwt` callback que comprueba la expiración del access token y, si está a punto de expirar (margen de 60 segundos), renueva automáticamente usando el refresh token.
- **Revocación**: Almacenamos una tabla `jwt_revocation_list` con `jti` de tokens revocados. El listener de JWT de Symfony comprueba cada petición si el token ha sido revocado. También podemos invalidar todos los tokens de un usuario incrementando un `token_version` en la tabla `users`.
- **Rate limiting en login**: El endpoint `/api/auth/login` está protegido con rate limiting (Symfony RateLimiter): máximo 5 intentos fallidos por IP en 15 minutos, 10 intentos por usuario en 15 minutos.
- **Cierre de sesión**: `POST /api/auth/logout` invalida el refresh token actual en base de datos y añade el `jti` a la lista de revocación.

### Configuración en Symfony

```yaml
# config/packages/lexik_jwt_authentication.yaml
lexik_jwt_authentication:
    secret_key: '%env(resolve:JWT_SECRET_KEY)%'
    public_key: '%env(resolve:JWT_PUBLIC_KEY)%'
    pass_phrase: '%env(JWT_PASSPHRASE)%'
    token_ttl: 900  # 15 minutos en segundos
    user_identity_field: email  # Identificación por email

# config/packages/gesdinet_jwt_refresh_token.yaml
gesdinet_jwt_refresh_token:
    ttl: 86400  # 24 horas
    ttl_update: true  # Extiende la expiración en cada uso
    single_use: true  # Rotación: un refresh token solo se puede usar una vez
```

## Consecuencias

### Positivas

- **Escalabilidad horizontal**: La API es completamente stateless. Cualquier instancia puede procesar cualquier petición sin coordinarse con otras instancias sobre el estado de sesión. Esto simplifica el autoescalado en ECS y elimina la necesidad de Redis para sesiones.
- **Seguridad mejorada**: Tokens de acceso de corta duración (15 min) limitan la ventana de exposición en caso de robo. La rotación de refresh tokens detecta reutilización (si un refresh token robado se usa después de que el legítimo lo haya rotado, indica compromiso).
- **Separación de responsabilidades**: El backend (Symfony) gestiona autenticación y emisión de tokens; el frontend (Next.js) gestiona sesiones de usuario y renovación. Cada capa usa la herramienta óptima para su contexto (JWT para API, sesiones con cookies para frontend).
- **Flexibilidad multi-cliente**: La API JWT puede ser consumida por la aplicación web, aplicaciones móviles nativas (iOS/Android), o herramientas de línea de comandos para administración. Todos los clientes usan el mismo mecanismo de autenticación.
- **Bibliotecas maduras y mantenidas**: `lexik/jwt-authentication-bundle` es el estándar de facto para JWT en Symfony, con más de 5 años de desarrollo activo, 2,000+ estrellas en GitHub y soporte comunitario extenso.
- **Integración fluida con Symfony Security**: JWT se integra con el sistema de seguridad de Symfony (firewalls, access control, voters), permitiendo usar anotaciones como `#[IsGranted('ROLE_MODERATOR')]` en controladores.

### Negativas

- **Complejidad de gestión de claves**: RS256 requiere generar y rotar periódicamente pares de claves pública/privada. La rotación debe ser coordinada para no invalidar tokens existentes (período de solapamiento con ambas claves).
- **Sin invalidación instantánea "real"**: Por diseño JWT, un access token emitido es válido hasta que expira (15 min). Si un administrador revoca acceso a un usuario, sus tokens existentes siguen siendo válidos hasta su expiración natural, a menos que se implemente una lista de revocación (que añade estado al sistema que JWT intenta evitar). Hemos mitigado esto con la tabla `jwt_revocation_list`, pero introduce un punto de consulta por petición.
- **NextAuth.js es principalmente para OAuth**: Aunque soporta Credentials Provider, su modelo principal está pensado para OAuth con proveedores sociales. La configuración con JWT backend propio requiere más código personalizado que con OAuth estándar.
- **Dependencia de dos bundles**: `lexik/jwt-authentication-bundle` + `gesdinet/jwt-refresh-token-bundle` = dos dependencias que deben mantenerse compatibles entre sí y con las versiones de Symfony.

### Mitigaciones

- Documentación interna detallada sobre el flujo de autenticación y cómo debuguear problemas de tokens
- Tests de integración que cubren el flujo completo: login → uso de access token → refresh → uso nuevo token → logout → token revocado rechazado
- Monitorización de tasa de refrescos (métrica inusual puede indicar ataque de fuerza bruta sobre refresh tokens)
- Procedimiento de rotación de claves JWT documentado en el runbook de operaciones

---

## Alternativas consideradas

### Sesiones tradicionales (cookie-based) con Redis

Usar sesiones de Symfony almacenadas en Redis compartido entre todas las instancias de la API.

**Descartado por**: Introduce estado en el servidor, requiere Redis adicional para sesiones (coste + complejidad), y dificulta el consumo de la API por clientes que no sean navegadores (aplicaciones móviles, CLI tools). Las sesiones cookie-based son más vulnerables a CSRF si no se configura correctamente.

### OAuth 2.0 / OpenID Connect con proveedor externo (Auth0, Keycloak, Cognito)

Delegar la autenticación a un proveedor de identidad externo.

**Descartado para MVP por**: Añade un servicio externo más al stack (coste, complejidad operativa). Para un MVP con <5,000 usuarios, la complejidad de gestionar un IdP externo no se justifica. Si la plataforma escala a integración con identidades de la Xunta de Galicia u otras administraciones, se reconsiderará esta opción (OpenID Connect facilitaría SSO interinstitucional).

### Solo access tokens (sin refresh tokens)

Tokens JWT de larga duración (24h) sin mecanismo de refresh.

**Descartado por**: Si un token de 24h es robado, el atacante tiene acceso durante hasta 24 horas, sin forma de detectarlo (no hay rotación de refresh tokens que revele el robo). La rotación de refresh tokens con single_use es un mecanismo probado de detección de compromiso.

### API Keys estáticas

Cada usuario recibe una API key estática que incluye en cabeceras. Simple pero sin expiración ni roles.

**Descartado por**: Inseguro. Las API keys no expiran, no tienen contexto de sesión, y si se filtran (logs, URL, cliente inseguro) el acceso es permanente hasta revocación manual. No apto para un sistema que maneja datos personales bajo RGPD.

---

## Referencias

- LexikJWTAuthenticationBundle. ["Getting Started with LexikJWTAuthenticationBundle"](https://github.com/lexik/LexikJWTAuthenticationBundle/blob/2.x/Resources/doc/index.md)
- GesdinetJWTRefreshTokenBundle. ["Refresh Token Bundle Documentation"](https://github.com/markitosgv/JWTRefreshTokenBundle)
- NextAuth.js. ["Credentials Provider"](https://next-auth.js.org/providers/credentials)
- Symfony Security. ["Custom Voters"](https://symfony.com/doc/current/security/voters.html)
- IETF RFC 7519. ["JSON Web Token (JWT)"](https://datatracker.ietf.org/doc/html/rfc7519)
- IETF RFC 8725. ["JSON Web Token Best Current Practices"](https://datatracker.ietf.org/doc/html/rfc8725)
- OWASP. ["JSON Web Token Cheat Sheet for Java"](https://cheatsheetseries.owasp.org/cheatsheets/JSON_Web_Token_for_Java_Cheat_Sheet.html) (principios aplicables independientemente del lenguaje)
