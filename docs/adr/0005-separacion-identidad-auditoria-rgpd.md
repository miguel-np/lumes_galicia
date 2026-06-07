# ADR 0005: Separación de identidad en el log de auditoría para cumplimiento RGPD

**Estado:** Aceptado

**Fecha:** 2024-11-19

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, DPO (Delegado de Protección de Datos), Security Team, Legal

**Severidad:** Crítica – Riesgo R-12

---

## Contexto

El Reglamento General de Protección de Datos (RGPD / GDPR) impone dos requisitos que están en tensión directa en el diseño de sistemas de auditoría:

1. **Integridad e inmutabilidad de los logs de auditoría** (Artículo 5.1.f, Artículo 30): Los sistemas que procesan datos personales deben mantener un registro de actividades de tratamiento que sea completo, preciso y no modificable. Esto es especialmente crítico en Lume Galicia porque los reportes ciudadanos contienen datos personales (fotos con posible contenido biométrico, coordenadas GPS que pueden identificar ubicación habitual de una persona, número de teléfono). Necesitamos poder reconstruir exactamente quién hizo qué y cuándo en caso de incidente de seguridad o auditoría.

2. **Derecho al olvido / derecho de supresión** (Artículo 17): Un usuario puede solicitar la eliminación de sus datos personales. El responsable del tratamiento (la entidad gestora de Lume Galicia) está obligado a suprimir los datos personales "sin dilación indebida". Esto incluye identificadores que vinculen eventos de auditoría a una persona concreta.

Estos dos requisitos chocan directamente: ¿cómo mantenemos un log inmutable que registre que "el usuario X accedió al reporte Y en la fecha Z" y al mismo tiempo permitamos que el usuario X ejerza su derecho al olvido desapareciendo del sistema?

Hacerlo mal tiene consecuencias graves:
- **Si el log es mutable**: En un incidente de seguridad, un atacante con acceso a la base de datos podría modificar o borrar eventos de auditoría para ocultar su actividad. Las autoridades de protección de datos considerarían esto una violación del Artículo 5.1.f (integridad) y del Artículo 33 (notificación de brechas).
- **Si el log es inmutable con user_id**: No podemos cumplir con el derecho de supresión del Artículo 17. Un usuario podría demandar si sus datos personales (incluido el registro de su actividad) persisten tras solicitar eliminación.
- **Si implementamos esto mal desde el principio**: Corregirlo después es deuda técnica extremadamente costosa porque requiere migrar eventos históricos, potencialmente rompiendo la cadena de integridad. Este ADR es crítico.

## Decisión

**Implementaremos una separación arquitectónica entre eventos de auditoría (inmutables) e identidad de usuario (expirable), usando dos tablas independientes vinculadas por un hash de sesión.**

### Modelo de datos

**Tabla `audit_event` (inmutable, sin referencias a usuario)**

```sql
CREATE TABLE audit_event (
    id UUID PRIMARY KEY,
    event_type VARCHAR(50) NOT NULL,       -- 'report.created', 'report.viewed', 'user.login', etc.
    entity_type VARCHAR(50) NOT NULL,       -- 'CitizenReport', 'User', 'ModerationAction'
    entity_id UUID NOT NULL,
    session_hash VARCHAR(64) NOT NULL,      -- SHA-256 del session_id
    ip_address_hash VARCHAR(64) NOT NULL,   -- SHA-256 de la IP, para detección de anomalías sin almacenar IP real
    payload JSONB NOT NULL DEFAULT '{}',    -- Datos adicionales del evento (sin datos personales)
    created_at TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    -- Sin user_id en esta tabla
    -- SIN foreign keys hacia tablas de usuario
    -- La tabla es append-only: solo INSERT, nunca UPDATE ni DELETE por código de aplicación
    CONSTRAINT audit_event_pk PRIMARY KEY (id)
);

CREATE INDEX idx_audit_event_type ON audit_event(event_type, created_at);
CREATE INDEX idx_audit_event_entity ON audit_event(entity_type, entity_id);
CREATE INDEX idx_audit_event_session ON audit_event(session_hash);
```

**Tabla `audit_identity` (expirable, vinculada por sesión)**

```sql
CREATE TABLE audit_identity (
    id UUID PRIMARY KEY,
    user_id UUID NOT NULL,                  -- FK a users.id. Se elimina al ejercer derecho de supresión
    session_hash VARCHAR(64) NOT NULL,      -- mismo hash que en audit_event
    session_started_at TIMESTAMP WITH TIME ZONE NOT NULL,
    session_expires_at TIMESTAMP WITH TIME ZONE NOT NULL,
    identity_deleted_at TIMESTAMP WITH TIME ZONE, -- NULL si no se ha ejercido supresión
    created_at TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    CONSTRAINT fk_audit_identity_user FOREIGN KEY (user_id) REFERENCES "user"(id) ON DELETE CASCADE
);

CREATE INDEX idx_audit_identity_user ON audit_identity(user_id) WHERE identity_deleted_at IS NULL;
CREATE INDEX idx_audit_identity_session ON audit_identity(session_hash);
```

### Funcionamiento

1. **En el login**: El sistema genera un `session_hash = SHA256(session_id + secret_salt)`. Se inserta una fila en `audit_identity` vinculando `user_id ↔ session_hash`.

2. **Durante la sesión**: Cada evento de auditoría se registra en `audit_event` con el `session_hash`, pero sin `user_id`. La tabla `audit_event` solo recibe INSERTs; no hay UPDATE ni DELETE programáticos.

3. **Para consultas de auditoría (equipo de seguridad, DPO)**: Se hace JOIN entre `audit_event` y `audit_identity` por `session_hash`. Si la identidad fue eliminada, el JOIN devuelve NULL en los campos de usuario, pero el evento permanece con todos sus demás datos (qué acción se hizo, sobre qué entidad, cuándo, metadatos de IP hasheada).

4. **Al expirar la sesión**: La fila en `audit_identity` se marca (no se borra aún). Las sesiones expiran automáticamente a las 24h.

5. **Al ejercer el derecho de supresión (RGPD Art. 17)**: Se ejecuta un procedimiento que:
   - Elimina las filas de `audit_identity` cuyo `user_id` coincide con el usuario solicitante
   - Alternativa: marca `identity_deleted_at = NOW()` y elimina el `user_id` (set a NULL) para preservar metadatos de sesión anonimizados
   - Los eventos en `audit_event` permanecen intactos, pero ya no son vinculables a una persona física identificable
   - Elimina datos personales de otras tablas (`phone_hash` en `CitizenReport`, fotos en S3)
   - Inserta un evento especial `audit_event` de tipo `'gdpr.right_to_erasure.executed'` documentando que se ejecutó el procedimiento (con `payload` contiendo identificador anonimizado del DPO que autorizó)

### Por qué SHA-256 (hash criptográfico) en lugar de un UUID aleatorio

Un UUID aleatorio como `session_hash` funcionaría técnicamente, pero usar SHA-256 del session_id real ofrece ventajas:
- El hash es determinístico: una misma sesión siempre produce el mismo hash, lo que permite correlacionar eventos de auditoría recolectados por diferentes microservicios
- Es computacionalmente irreversible: dado un hash, no se puede recuperar el session_id original (protegiendo contra ataques de diccionario si se usa salt)
- Proporciona una capa adicional de seudonimización

### Restricciones de integridad

- `audit_event` NO tiene foreign keys hacia tablas de usuario. Esto es intencional: garantiza que los eventos de auditoría sobreviven a la eliminación de usuarios.
- `audit_identity` tiene FK hacia `users` con `ON DELETE CASCADE`, pero en producción NUNCA se eliminarán usuarios directamente de la tabla `users` (se marcan como `deleted_at`). La eliminación de identidad en auditoría es un proceso controlado con pasos específicos.

## Consecuencias

### Positivas

- **Cumplimiento RGPD simultáneo de ambos requisitos**: Logs de auditoría inmutables (Art. 5.1.f, Art. 30) y derecho de supresión ejercible (Art. 17) coexisten en el mismo sistema sin tensión.
- **Inmutabilidad real de eventos**: Al no tener foreign keys hacia tablas mutables, los eventos de auditoría no pueden ser eliminados accidentalmente por operaciones en cascada.
- **Trazabilidad con límite temporal**: Durante la ventana de sesión activa (<24h), se puede trazar cada evento a un usuario específico. Después de la expiración de sesión o eliminación de identidad, los eventos son anónimos.
- **Defensa ante brechas de seguridad**: Si un atacante obtiene acceso a la base de datos, no puede modificar `audit_event` (inmutable por diseño) ni vincular eventos antiguos a usuarios específicos (identidades expiradas o eliminadas).
- **Prevención de deuda técnica**: Implementar esta separación desde el día 1 es trivial (~2 tablas, ~50 líneas de SQL). Hacerlo después requeriría migrar millones de eventos de auditoría y resolver inconsistencias de integridad referencial.

### Negativas

- **Complejidad de consultas de auditoría**: Cada consulta que necesite identificar al usuario requiere un JOIN con `audit_identity`, y debe manejar el caso de identidad eliminada (NULL).
- **Dependencia de la integridad del session_hash**: Si el proceso de login falla en insertar `audit_identity`, los eventos de auditoría quedarán huérfanos (sin trazabilidad a usuario). Mitigado con validación y alertas.
- **Mayor volumen de almacenamiento**: Dos tablas en lugar de una. El impacto es insignificante (~10% adicional en espacio, dado que `audit_identity` es mucho más pequeña que `audit_event`).
- **No compatible con herramientas de auditoría estándar**: Herramientas como `pgAudit` esperan un `user_id` en la tabla de eventos. Necesitaremos queries personalizadas para auditoría.

### Mitigaciones

- Proporcionaremos una vista materializada `v_audit_trail` que haga el JOIN y exponga los eventos con identidad (mientras exista), actualizada bajo demanda para el equipo de seguridad
- El procedimiento de supresión RGPD estará documentado en un runbook operativo específico (`docs/runbooks/runbook-rgpd-derecho-olvido.md`)
- Tests de integración verificarán: (a) que los eventos de auditoría se escriben correctamente, (b) que la eliminación de identidad no afecta a los eventos, (c) que el JOIN post-eliminación devuelve eventos sin datos de usuario
- El log de compliance registrará cada ejecución del procedimiento de supresión con timestamp y hash del operador autorizante

---

## Alternativas consideradas

### Tabla única con soft-delete del user_id

Usar una sola tabla `audit_event` con columna `user_id` que se pone a NULL al ejercer derecho de supresión.

**Descartado por**: Viola el requisito de inmutabilidad del log. Un atacante o un bug podría modificar `user_id` en eventos antiguos. Además, si se pone a NULL, la operación es un UPDATE sobre la tabla de auditoría, rompiendo la garantía de append-only.

### Encriptación del user_id con clave que se destruye al ejercer supresión

Cifrar el `user_id` en `audit_event` con una clave maestra. Al recibir solicitud de supresión, destruir la clave maestra. Técnicamente elegante pero:

**Descartado por**: Complejidad de gestión de claves criptográficas. Si la clave se filtra antes de la supresión, todos los datos históricos quedan expuestos. Difícil de explicar al DPO. La destrucción de clave es irreversible para todos los usuarios, no solo para el solicitante.

### No almacenar user_id en logs de auditoría en absoluto

Solo registrar eventos anónimos sin trazabilidad a usuario.

**Descartado por**: No cumple con los requisitos de seguridad. En caso de brecha, necesitamos saber qué usuario accedió a qué datos. Los eventos anónimos hacen imposible la investigación forense.

---

## Referencias

- Reglamento (UE) 2016/679 del Parlamento Europeo y del Consejo. Artículos 5, 17 y 30.
- Agencia Española de Protección de Datos (AEPD). ["Guía práctica de análisis de riesgos en tratamientos de datos personales"](https://www.aepd.es/documento/guia-practica-analisis-riesgos-rgpd.pdf)
- NIST SP 800-53 Rev. 5. "Security and Privacy Controls for Information Systems and Organizations". Control AU-11: Audit Record Retention.
- OWASP. ["Logging Cheat Sheet"](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html)
