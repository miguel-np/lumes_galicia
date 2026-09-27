# AGENTS.md — Fartura

## Propósito

Fartura es una plataforma profesional de recetas. Prioridades: mantenibilidad, seguridad, SEO, accesibilidad, rendimiento y evolución del dominio.

## Idioma

- Documentación y textos dirigidos a usuarios: español.
- Gallego preparado mediante Symfony Translation.
- Código, clases, métodos, variables e infraestructura: inglés.
- No mezclar nombres de dominio en gallego y español dentro del código.

## Arquitectura

Monolito modular:

```text
src/
├── Recipe/
├── Ingredient/
├── Taxonomy/
├── User/
├── Editorial/
├── Media/
├── Search/
├── Review/
├── Collection/
├── ShoppingList/
├── Seo/
├── Audit/
└── Shared/
```

Cada módulo puede contener Domain, Application, Infrastructure y UI cuando su complejidad lo justifique.

## Reglas PHP/Symfony

- PHP con declare(strict_types=1).
- Symfony 7.4 LTS como línea base.
- Doctrine ORM con atributos PHP.
- Inyección de dependencias por constructor.
- Sin service locator.
- Controllers delgados.
- Validación mediante Symfony Validator.
- Autorización mediante Security y Voters.
- UUID/ULID para identificadores públicos.
- Transacciones explícitas para operaciones que cambian varias agregaciones.
- Sin SQL concatenado con datos externos.
- Consultas optimizadas para evitar N+1.
- No exponer entidades Doctrine directamente como contrato público.

## Modelo de recetas

Una receta no debe almacenar ingredientes como texto libre. Debe separar ingrediente, cantidad, unidad, preparación, orden y opcionalidad.

Las recetas publicadas deben poder versionarse y recuperarse.

## Seguridad

- Nunca commitear secretos.
- Validar tamaño y tipo real de archivos.
- Almacenar originales privados y servir derivados públicos.
- Rate limiting en endpoints sensibles.
- CSRF cuando exista estado basado en cookies.
- Cookies Secure, HttpOnly y SameSite cuando correspondan.
- CSP y cabeceras de seguridad en producción.
- Evitar enumeración de cuentas.
- Auditar acciones administrativas sin registrar secretos.
- Dependencias actualizadas y auditadas.

## Calidad

Una PR no está terminada hasta que PHPUnit, PHPStan, PHP-CS-Fixer y los linters aplicables pasan. Los cambios de arquitectura deben actualizar su ADR o documentación correspondiente.

## Git

Usar Conventional Commits: feat, fix, refactor, test, docs, ci, chore y security.

Ramas: feat/*, fix/*, refactor/*, docs/* y security/*.

No hacer commits funcionales directamente sobre main.

## Definition of Done

1. Implementación.
2. Validación.
3. Autorización.
4. Tests.
5. Observabilidad adecuada.
6. Documentación.
7. Migración si aplica.
8. Revisión SEO/accesibilidad si afecta a la web.
9. CI verde.
