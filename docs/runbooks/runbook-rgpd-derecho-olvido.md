# Runbook: Procedimiento de Ejercicio de Derecho al Olvido (RGPD)

**Versión:** 1.0  
**Última actualización:** 2024-11-25  
**Propietario:** DPO (Delegado de Protección de Datos) + Equipo de Operaciones  
**Severidad:** Procedimiento de compliance — No es un incidente  
**ADR de referencia:** [ADR 0005 — Separación de identidad en el log de auditoría para cumplimiento RGPD](../adr/0005-separacion-identidad-auditoria-rgpd.md)  
**Base legal:** Artículo 17 del Reglamento (UE) 2016/679

---

## 1. Descripción

Este runbook describe el procedimiento paso a paso para ejecutar el derecho de supresión ("derecho al olvido") solicitado por un usuario de Lume Galicia conforme al Artículo 17 del RGPD.

**Principio fundamental**: Los eventos de auditoría (`audit_event`) son inmutables y no se modifican bajo ninguna circunstancia. Lo que se elimina es la vinculación entre esos eventos y la identidad del usuario (tabla `audit_identity`), junto con los datos personales del usuario en el resto del sistema.

**Importante**: Este procedimiento es irreversible. Una vez ejecutado, los datos personales del usuario no pueden recuperarse. Verificar dos veces antes de ejecutar cada paso.

---

## 2. Autorizaciones Requeridas

Antes de ejecutar el procedimiento:

- [ ] Solicitud de supresión recibida y verificada (email desde la dirección asociada a la cuenta, o formulario con verificación de identidad)
- [ ] DPO ha autorizado la supresión por escrito (email/ticket)
- [ ] Verificar que no hay obligación legal que impida la supresión (ej. investigación judicial en curso, conservación requerida por ley)
- [ ] Verificar que no hay reportes activos del usuario que sean la única evidencia de un incendio en curso (conservar hasta resolución)
- [ ] Obtener el UUID del usuario solicitante

---

## 3. Paso a Paso

### 3.1 Localizar al usuario

```sql
-- Conectar a la base de datos de producción
-- ⚠️  USAR SOLO CUENTA DE SOLO LECTURA PARA ESTA CONSULTA

-- Buscar usuario por email (proporcionado en la solicitud)
SELECT 
    u.id, 
    u.email, 
    u.display_name, 
    u.created_at, 
    u.last_login_at,
    (SELECT COUNT(*) FROM citizen_report WHERE reporter_id = u.id) AS total_reports,
    (SELECT COUNT(*) FROM audit_identity WHERE user_id = u.id AND identity_deleted_at IS NULL) AS active_sessions
FROM "user" u
WHERE u.email = 'usuario@ejemplo.com';
```

### 3.2 Verificar datos a eliminar

Antes de eliminar nada, documentar lo que se va a eliminar (para el registro de compliance):

```sql
-- 1. Reportes del usuario con datos personales
SELECT 
    cr.id, 
    cr.created_at, 
    cr.status, 
    cr.phone_hash IS NOT NULL AS has_phone,
    (SELECT COUNT(*) FROM citizen_report_media WHERE report_id = cr.id AND media_type = 'photo') AS photo_count
FROM citizen_report cr
WHERE cr.reporter_id = '<USER_UUID>'
ORDER BY cr.created_at DESC;

-- 2. Sesiones activas en audit_identity
SELECT 
    ai.session_hash,
    ai.session_started_at,
    ai.session_expires_at,
    NOW() - ai.session_started_at AS session_age
FROM audit_identity ai
WHERE ai.user_id = '<USER_UUID>' 
  AND ai.identity_deleted_at IS NULL;

-- 3. Refresh tokens activos
SELECT COUNT(*) AS active_refresh_tokens
FROM refresh_tokens
WHERE username = '<USER_UUID>';

-- 4. Fotos originales en S3 (solo metadatos en BD)
SELECT 
    crm.id, 
    crm.original_filename, 
    crm.s3_key_original,
    crm.s3_key_anonymized,
    crm.created_at
FROM citizen_report_media crm
INNER JOIN citizen_report cr ON crm.report_id = cr.id
WHERE cr.reporter_id = '<USER_UUID>'
  AND crm.media_type = 'photo';
```

### 3.3 Crear snapshot de seguridad

Antes de cualquier eliminación, crear una copia cifrada de los datos que se van a eliminar por si hay reclamación legal posterior o se descubre que la supresión fue errónea:

```sql
-- Crear tabla temporal de backup (expira a los 30 días según política de retención)
CREATE TABLE gdpr_erasure_backup_<USER_UUID_SHORT> AS
SELECT 
    'user_data' AS data_type,
    u.id,
    u.email,
    u.display_name,
    u.created_at,
    NOW() AS erased_at
FROM "user" u
WHERE u.id = '<USER_UUID>';

-- Marcar para eliminación automática en 30 días
-- (Implementado vía pg_cron o tarea programada de Symfony)
```

### 3.4 Eliminar identidad del log de auditoría

Este es el paso más crítico. Los eventos de auditoría permanecen inmutables, solo eliminamos la vinculación con la identidad.

```sql
BEGIN;

-- Método 1: Eliminación completa de las filas de audit_identity
-- (Usar este si no necesitamos conservar metadatos de sesión anonimizados)
DELETE FROM audit_identity 
WHERE user_id = '<USER_UUID>';

-- Método 2: Anonimización suave (preferido)
-- (Conserva metadatos de sesión pero elimina la vinculación al usuario)
UPDATE audit_identity 
SET 
    user_id = NULL,
    identity_deleted_at = NOW()
WHERE user_id = '<USER_UUID>';

COMMIT;

-- Verificar que los eventos de auditoría siguen existiendo
SELECT COUNT(*) AS events_still_present 
FROM audit_event ae
WHERE ae.session_hash IN (
    SELECT session_hash FROM audit_identity 
    WHERE identity_deleted_at = NOW() - INTERVAL '1 minute'
);

-- Verificar que ya no se puede vincular eventos a usuario
SELECT COUNT(*) AS events_linked_to_user
FROM audit_event ae
INNER JOIN audit_identity ai ON ae.session_hash = ai.session_hash
WHERE ai.user_id = '<USER_UUID>';
-- Debe devolver 0
```

### 3.5 Eliminar datos personales en CitizenReport

Los reportes de incendios tienen valor histórico para estadísticas de incendios. No eliminamos los reportes en sí (que pasan a ser anónimos), pero eliminamos datos personales asociados:

```sql
BEGIN;

-- Anonimizar el hash de teléfono
UPDATE citizen_report 
SET 
    phone_hash = NULL,
    reporter_id = NULL,  -- Desvincula el reporte del usuario, el reporte pasa a ser anónimo
    personal_data_erased_at = NOW()
WHERE reporter_id = '<USER_UUID>'
  AND status IN ('RESOLVED', 'CLOSED', 'ARCHIVED');

-- Para reportes ACTIVOS (aprobados y publicados pero no cerrados), solo anonimizar phone
-- No desvincular reporter_id de reportes activos para mantener integridad de moderación
UPDATE citizen_report
SET 
    phone_hash = NULL,
    personal_data_erased_at = NOW()
WHERE reporter_id = '<USER_UUID>'
  AND status IN ('APPROVED', 'PUBLISHED', 'PENDING_REVIEW');

COMMIT;

-- Verificar
SELECT id, status, phone_hash, reporter_id, personal_data_erased_at 
FROM citizen_report 
WHERE reporter_id = '<USER_UUID>' OR personal_data_erased_at IS NOT NULL;
```

### 3.6 Eliminar fotos de S3

Las fotos originales (sin anonimizar) en el bucket privado S3 pueden contener datos personales y deben eliminarse:

```bash
# ⚠️  EJECUTAR DESDE EL CONTENEDOR API CON PERMISOS IAM PARA S3

# 1. Listar todas las fotos originales del usuario (obtener s3_key_original de la BD)
php bin/console app:gdpr:list-user-photos <USER_UUID>

# 2. Para cada foto, eliminar del bucket privado
aws s3 rm "s3://lume-galicia-private-media/reports/<REPORT_ID>/original/<FILENAME>" \
  --region eu-west-1

# 3. Las fotos anonimizadas en bucket público NO se eliminan 
#    (ya no contienen datos personales tras la anonimización)

# 4. Actualizar metadatos en BD
php bin/console app:gdpr:mark-photos-erased <USER_UUID>
```

### 3.7 Anonimizar perfil de usuario

```sql
BEGIN;

-- Marcar cuenta como eliminada (soft delete) y anonimizar datos
UPDATE "user"
SET 
    email = CONCAT('anon_', gen_random_uuid(), '@deleted.lumegalicia.gal'),
    display_name = CONCAT('Usuario eliminado ', TO_CHAR(NOW(), 'YYYYMMDD')),
    password_hash = NULL,
    phone_number = NULL,
    avatar_s3_key = NULL,
    deleted_at = NOW(),
    gdpr_erasure_requested_at = NOW(),
    gdpr_erasure_completed_at = NOW()
WHERE id = '<USER_UUID>';

-- Invalidar todos los refresh tokens
DELETE FROM refresh_tokens WHERE username = '<USER_UUID>';

-- Invalidar todos los access tokens (jti en tabla de revocación)
INSERT INTO jwt_revocation_list (jti, revoked_at, reason)
SELECT jti, NOW(), 'gdpr_right_to_erasure'
FROM jwt_active_tokens
WHERE user_id = '<USER_UUID>';

COMMIT;
```

### 3.8 Registrar la eliminación en el log de compliance

```sql
-- Insertar evento de auditoría especial documentando la supresión
INSERT INTO audit_event (
    id, 
    event_type, 
    entity_type, 
    entity_id, 
    session_hash, 
    ip_address_hash, 
    payload
) VALUES (
    gen_random_uuid(),
    'gdpr.right_to_erasure.executed',
    'User',
    '<USER_UUID>',
    'COMPLIANCE_OPERATION',  -- Hash especial para operaciones de compliance
    'COMPLIANCE_OPERATION',
    jsonb_build_object(
        'erased_at', NOW(),
        'erased_by_dpo', '<DPO_USER_UUID>',
        'erasure_ticket', '<TICKET_ID>',
        'components_erased', jsonb_build_array(
            'audit_identity',
            'citizen_report.personal_data',
            'user.profile',
            's3.original_photos',
            'refresh_tokens',
            'jwt_tokens'
        ),
        'gdpr_article', 'Article 17 - Right to erasure',
        'legal_basis', 'User request verified and authorized by DPO'
    )
);
```

---

## 4. Verificación Post-Eliminación

Ejecutar todas las verificaciones para confirmar que la supresión fue completa:

```bash
# Desde el contenedor API, ejecutar el comando de verificación
php bin/console app:gdpr:verify-erasure <USER_UUID>
```

Este comando ejecuta las siguientes comprobaciones:

```sql
-- 1. audit_identity no contiene referencias al usuario
SELECT COUNT(*) = 0 AS identity_removed
FROM audit_identity 
WHERE user_id = '<USER_UUID>';

-- 2. audit_event permanece inmutable (deben existir eventos previos)
SELECT COUNT(*) > 0 AS events_preserved
FROM audit_event
WHERE entity_type = 'User' 
  AND entity_id = '<USER_UUID>';

-- 3. Usuario anonimizado correctamente
SELECT 
    email LIKE '%@deleted.lumegalicia.gal' AS email_anonymized,
    password_hash IS NULL AS password_removed,
    deleted_at IS NOT NULL AS account_deleted,
    gdpr_erasure_completed_at IS NOT NULL AS erasure_logged
FROM "user"
WHERE id = '<USER_UUID>';

-- 4. Reportes anonimizados
SELECT 
    COUNT(*) AS total_reports,
    SUM(CASE WHEN phone_hash IS NULL THEN 1 ELSE 0 END) AS phone_removed,
    SUM(CASE WHEN reporter_id IS NULL THEN 1 ELSE 0 END) AS fully_anonymized
FROM citizen_report
WHERE id IN (
    SELECT id FROM citizen_report WHERE reporter_id = '<USER_UUID>'
    UNION
    SELECT id FROM citizen_report 
    WHERE id IN (SELECT id FROM citizen_report WHERE personal_data_erased_at IS NOT NULL)
);

-- 5. Refresh tokens eliminados
SELECT COUNT(*) = 0 AS tokens_removed
FROM refresh_tokens
WHERE username = '<USER_UUID>';
```

---

## 5. Cronograma de Plazos Legales

| Hito | Plazo legal | Responsable |
|---|---|---|
| Acuse de recibo de la solicitud | <24 horas | DPO |
| Verificación de identidad del solicitante | <5 días hábiles | DPO |
| Ejecución de la supresión | <30 días naturales desde solicitud | Equipo de Operaciones |
| Notificación al solicitante de que se ha completado | <30 días naturales | DPO |
| Notificación a terceros que recibieron los datos (si aplica) | <30 días naturales | DPO |
| Eliminación del backup temporal | 30 días tras supresión | Automático (tarea programada) |

---

## 6. Plantilla de Notificación al Solicitante

Una vez completada la supresión, el DPO envía al usuario:

```
Asunto: Confirmación de ejercicio de derecho de supresión — Lume Galicia

Estimado/a [nombre],

En respuesta a su solicitud de ejercicio del derecho de supresión 
(Artículo 17 del RGPD) recibida el [FECHA], le informamos que:

1. Sus datos personales han sido eliminados de nuestros sistemas 
   en fecha [FECHA_COMPLETADA].
2. Sus reportes de incendios permanecen en la plataforma de forma 
   anónima para fines estadísticos y de seguridad pública.
3. Las imágenes asociadas a sus reportes que pudieran contener datos 
   personales han sido eliminadas.

Si tiene cualquier pregunta, puede contactar con nuestro Delegado 
de Protección de Datos en dpo@lumegalicia.gal.

Atentamente,
Equipo de Protección de Datos — Lume Galicia
```

---

## 7. Procedimiento de Emergencia: Fuga de Datos + Supresión Masiva

En caso de brecha de seguridad que requiera supresión masiva (múltiples usuarios), se debe coordinar con el equipo de respuesta a incidentes de seguridad (CSIRT). Contactar inmediatamente al DPO y al CTO.

---

## 8. Referencias

- Reglamento (UE) 2016/679. ["Artículo 17 — Derecho de supresión (derecho al olvido)"](https://eur-lex.europa.eu/eli/reg/2016/679/oj)
- Agencia Española de Protección de Datos. ["Guía para el cumplimiento del deber de informar"](https://www.aepd.es/documento/guia-deber-informar.pdf)
- ADR 0005: [Separación de identidad en el log de auditoría para cumplimiento RGPD](../adr/0005-separacion-identidad-auditoria-rgpd.md)
- ADR 0006: [Estrategia de anonimización pre-publicación](../adr/0006-anonimizacion-pre-publicacion.md)
