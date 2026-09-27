# AGENTS.md — Fartura

## Propósito

Fartura es una plataforma profesional de recetas. Prioridades: mantenibilidad, seguridad, SEO, accesibilidad, rendimiento y evolución controlada del dominio.

Este archivo define las reglas que deben seguir los agentes de código y cualquier automatización que modifique el repositorio.

## Regla principal

No implementar cambios funcionales importantes sobre una base arquitectónica o de dependencias que todavía esté en migración.

Antes de modificar código:
1. Leer este archivo.
2. Revisar la documentación relevante en `docs/`.
3. Identificar issues/PRs relacionadas.
4. Comprobar las restricciones arquitectónicas y de seguridad aplicables.
5. Mantener el alcance de la tarea; no introducir refactors no relacionados.

## Idioma

- Documentación y textos dirigidos a usuarios: español.
- Gallego preparado mediante Symfony Translation.
- Código, clases, métodos, variables, commits y nombres de infraestructura: inglés.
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

Cada módulo puede contener `Domain/`, `Application/`, `Infrastructure/` y `UI/` cuando su complejidad lo justifique.

### Reglas arquitectónicas

- El dominio no depende de Symfony, Doctrine ni infraestructura.
- Application orquesta casos de uso; no contiene lógica de persistencia específica.
- Infrastructure implementa adaptadores y persistencia.
- UI expone interfaces HTTP/CLI/Messenger cuando corresponda.
- Los límites entre módulos deben ser explícitos.
- No acceder a clases internas de otro módulo saltándose sus contratos.
- Usar Deptrac para verificar las reglas arquitectónicas.
- `Shared/` debe ser pequeño y no convertirse en un almacén genérico de utilidades.
- Las entidades Doctrine no son contratos de API.
- Usar DTOs/Commands/Queries/Responses cuando sea necesario separar dominio, aplicación y transporte.

## Reglas PHP/Symfony

- PHP con `declare(strict_types=1);`.
- Symfony 7.4 LTS como línea base.
- PHP 8.3+.
- Doctrine ORM con atributos PHP.
- Inyección de dependencias por constructor.
- Sin service locator.
- Controllers delgados.
- Validación mediante Symfony Validator.
- Autorización mediante Symfony Security y Voters.
- UUID/ULID para identificadores públicos.
- Transacciones explícitas cuando una operación requiera consistencia entre varias escrituras.
- Sin SQL concatenado con datos externos.
- Evitar N+1 y consultas innecesarias.
- Preferir objetos de dominio y value objects frente a primitivas ambiguas cuando aporten invariantes.
- No añadir paquetes externos si Symfony/Doctrine/PHP ya resuelven correctamente el problema.

## Modelo de recetas

Una receta no debe almacenar ingredientes como texto libre. Debe separar ingrediente, cantidad, unidad, preparación, orden y opcionalidad.

Las recetas publicadas deben poder versionarse y recuperarse.

Los contratos públicos deben ser estables e independientes del modelo de persistencia.

## Testing

Organizar tests por intención:

```text
tests/
├── Unit/
├── Integration/
├── Functional/
└── Support/
```

- PHPUnit es el framework de tests.
- Unit: reglas de dominio y lógica determinista sin I/O real.
- Integration: Doctrine/PostgreSQL, repositorios, Messenger y adaptadores.
- Functional: HTTP, autenticación, autorización y flujos críticos.
- Zenstruck Foundry es la opción preferente para escenarios de fixtures complejos.
- Todo bug corregido debe incorporar un test de regresión cuando sea razonable.
- No escribir tests que simplemente reproduzcan la implementación interna; probar comportamiento e invariantes.
- La cobertura es una señal de calidad, no el único objetivo.

## Calidad y static analysis

El baseline de calidad está definido en `docs/quality.md`.

Como mínimo deben pasar:
- PHP-CS-Fixer.
- PHPStan.
- PHPUnit.
- Deptrac cuando se modifique arquitectura o código sujeto a sus reglas.
- Symfony/Twig/YAML/container lint.
- Doctrine schema validation y migraciones cuando corresponda.
- `composer validate`.
- `composer audit`.

No aumentar deuda estática, arquitectónica o de seguridad sin registrarla explícitamente.

## Dependencias

- Composer es el gestor de dependencias PHP.
- Mantener `composer.lock` sincronizado con `composer.json`.
- Añadir solo dependencias directas justificadas.
- Preferir componentes oficiales de Symfony cuando sean suficientes.
- Revisar licencia, mantenimiento, compatibilidad PHP/Symfony y superficie de seguridad antes de introducir una dependencia nueva.
- No actualizar masivamente dependencias dentro de una feature salvo que sea necesario.
- Usar Dependabot para actualizaciones periódicas.
- Nunca ignorar una vulnerabilidad conocida sin documentar el motivo y el plan de mitigación.
- No introducir paquetes abandonados o sin mantenimiento activo salvo decisión documentada.

## Seguridad

- Nunca commitear secretos, tokens, credenciales o datos personales reales.
- Validar tamaño y tipo real de archivos.
- Almacenar originales privados y servir derivados públicos.
- Rate limiting en endpoints sensibles.
- CSRF cuando exista estado basado en cookies.
- Cookies Secure, HttpOnly y SameSite cuando correspondan.
- CSP y cabeceras de seguridad en producción.
- Evitar enumeración de cuentas.
- Autorizar siempre en servidor; nunca confiar en controles de UI.
- Auditar acciones administrativas sin registrar secretos.
- Dependencias actualizadas y auditadas.
- No desactivar controles de seguridad para hacer pasar tests.

## Imágenes y media

- No almacenar imágenes directamente como parte del dominio de recetas.
- Usar el pipeline definido en la issue de Media: validación → original → procesamiento asíncrono → variantes → estado READY.
- No servir originales arbitrariamente.
- Generar variantes responsive y formatos modernos.
- El storage debe estar abstraído para permitir migrar de disco local a object storage/CDN.
- No introducir procesamiento pesado en la petición HTTP.

## Symfony/Doctrine

Antes de cambiar el modelo de datos:
1. Revisar el agregado afectado.
2. Definir invariantes.
3. Crear/actualizar migración.
4. Probar migración desde base limpia.
5. Validar schema.
6. Añadir tests de persistencia y regresión cuando corresponda.

No editar producción manualmente como mecanismo normal de evolución del schema.

## Documentación

Actualizar documentación cuando cambien:
- arquitectura;
- contratos;
- comportamiento público;
- seguridad;
- operación/despliegue;
- decisiones estructurales;
- dependencias o tooling relevantes.

Las decisiones arquitectónicas duraderas deben registrarse como ADR en `docs/adr/`.

No duplicar documentación contradictoria: modificar la fuente canónica y actualizar los enlaces/punteros.

## CI y Git

Usar Conventional Commits:

`feat`, `fix`, `refactor`, `test`, `docs`, `ci`, `chore`, `security`.

Ramas:
- `feat/*`
- `fix/*`
- `refactor/*`
- `docs/*`
- `security/*`
- `ci/*`

No hacer commits funcionales directamente sobre `main`.

Una PR debe mantener CI verde y no saltarse quality gates.

Antes de solicitar merge, comprobar el estado real de CI; no asumir que un cambio es válido porque el código parezca correcto.

## Uso de agentes

Los agentes deben:

1. Inspeccionar antes de modificar.
2. Hacer cambios pequeños, trazables y reversibles.
3. Reutilizar abstracciones existentes antes de crear nuevas.
4. No duplicar servicios, repositorios, DTOs o utilidades existentes.
5. No cambiar contratos públicos sin documentar el impacto.
6. No realizar migraciones destructivas sin una estrategia explícita de datos.
7. No ocultar errores para conseguir que CI pase.
8. No eliminar tests que fallen para evitar corregir el problema.
9. No degradar tipos, análisis estático, seguridad o cobertura relevante para acelerar una tarea.
10. Ejecutar las validaciones afectadas antes de terminar.
11. Documentar cualquier decisión no obvia.
12. Si una tarea revela un problema fuera de alcance, registrarlo como issue en lugar de mezclarlo silenciosamente en la implementación.

### Cuando una herramienta o dependencia no está disponible

No inventar APIs, paquetes, configuraciones o resultados de ejecución.

Comprobar primero:
- código existente;
- configuración;
- documentación del proyecto;
- lockfile;
- herramientas disponibles.

Si no puede verificarse algo, dejarlo explícito y evitar afirmaciones de que se ha probado.

### Definition of Done para agentes

Antes de considerar terminada una tarea, comprobar según corresponda:

- [ ] Implementación correcta.
- [ ] Tests añadidos/actualizados.
- [ ] PHPStan.
- [ ] PHP-CS-Fixer.
- [ ] Deptrac si aplica.
- [ ] Symfony/Twig/YAML/container lint.
- [ ] Doctrine/migraciones si aplica.
- [ ] Seguridad revisada.
- [ ] Documentación actualizada.
- [ ] Observabilidad/logging adecuado.
- [ ] CI ejecutado y verde.
- [ ] Sin deuda nueva no documentada.

## Modelo de recetas

Las recetas deben permanecer estructuradas:

- ingrediente;
- cantidad;
- unidad;
- preparación;
- posición;
- opcionalidad.

Las recetas publicadas deben estar versionadas.

## Regla final

El objetivo de un agente no es producir el mayor número de cambios posible. Es producir el cambio mínimo necesario que deje el repositorio en un estado más correcto, verificable y mantenible que antes.