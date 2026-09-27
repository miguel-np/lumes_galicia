# Calidad, testing y tooling

## Objetivo

Fartura debe mantener una base de código tipada, testeable, modular y verificable automáticamente desde el primer commit funcional.

La calidad no se considera una tarea posterior: forma parte de la Definition of Done y de los quality gates de CI.

## Baseline obligatorio

### Runtime y dependencias
- PHP 8.3+.
- Symfony 7.4 LTS.
- Composer como único gestor de dependencias PHP.
- Dependencias directas mínimas y justificadas.
- `composer validate` en CI.
- `composer audit` en CI.
- Dependabot para actualizaciones de dependencias.
- Nunca introducir secretos en repositorio.
- Las versiones y constraints deben ser reproducibles mediante `composer.lock`.

### Tests
- PHPUnit como framework de testing.
- Tests unitarios para reglas de dominio y lógica determinista.
- Tests de integración para persistencia, repositorios, Messenger y colaboraciones con infraestructura.
- Tests funcionales para HTTP, autenticación, autorización y flujos críticos.
- Symfony WebTestCase/BrowserKit cuando corresponda.
- Fixtures reproducibles para tests.
- Zenstruck Foundry como opción preferente para construir escenarios de test complejos.
- Cobertura como métrica de apoyo, no como objetivo aislado de porcentaje.
- Todo bug corregido debe incorporar un test que reproduzca el fallo cuando sea razonable.

### Análisis estático y formato
- PHPStan como análisis estático principal.
- Nivel alto de PHPStan para código nuevo; aumentar progresivamente hasta el máximo práctico sin introducir deuda nueva.
- PHP-CS-Fixer para formato y convenciones PHP.
- Los cambios deben pasar PHP-CS-Fixer en modo check.
- Rector podrá utilizarse para migraciones/refactors controlados, pero no ejecutarse de forma destructiva o automática sobre cada PR.
- La calidad de código se valida en CI, no solo localmente.

### Arquitectura
Fartura es un monolito modular. La estructura y los límites entre módulos deben verificarse automáticamente cuando sea posible.

- Deptrac para reglas de dependencias entre capas/módulos.
- Ningún módulo debe acceder a infraestructura interna de otro módulo saltándose sus contratos.
- El dominio no debe depender de Symfony, Doctrine o detalles de infraestructura.
- Las entidades de persistencia no son contratos HTTP/API.
- DTOs, Commands, Queries y Responses deben utilizarse cuando separen correctamente casos de uso y contratos.
- `Shared` debe mantenerse pequeño y no convertirse en un vertedero de utilidades.

### Symfony y validaciones de configuración
CI debe ejecutar, cuando corresponda:

```bash
bin/console lint:twig templates/
bin/console lint:yaml config/
bin/console lint:container
bin/console doctrine:schema:validate
```

Las migraciones deben probarse contra una base de datos limpia.

### CI obligatorio

Toda Pull Request que modifique código debe pasar como mínimo:

```text
Composer validate
  ↓
Composer audit
  ↓
PHP-CS-Fixer
  ↓
PHPStan
  ↓
Symfony/Twig lint
  ↓
Doctrine validation + migrations
  ↓
PHPUnit
  ↓
Deptrac
```

Los checks requeridos deben proteger `main`.

Una PR no se considera mergeable por el mero hecho de compilar: todos los quality gates obligatorios deben estar verdes.

## Organización de tests

La suite se organiza por intención:

```text
tests/
├── Unit/
├── Integration/
├── Functional/
└── Support/
```

### Unit

Sin I/O real ni servicios externos. Deben cubrir principalmente:

- Value Objects.
- reglas de dominio;
- invariantes;
- servicios puros;
- transformaciones deterministas.

### Integration

Con infraestructura real o equivalente controlado:

- Doctrine/PostgreSQL.
- Repositories.
- Messenger.
- almacenamiento y adapters.
- integraciones de aplicación.

### Functional

Flujos observables desde fuera:

- endpoints;
- autenticación;
- autorización;
- publicación de recetas;
- SEO;
- uploads;
- errores y respuestas HTTP.

## Herramientas opcionales de segunda fase

No son requisito para arrancar la V1, pero quedan previstas:

- Infection para mutation testing periódico.
- OWASP ZAP para pruebas dinámicas de seguridad en entornos controlados.
- OpenAPI/NelmioApiDocBundle cuando exista un contrato API estable.
- PHP Insights solo si aporta métricas adicionales útiles frente a PHPStan/CS-Fixer/Deptrac.

No añadir herramientas por moda. Cada dependencia de tooling debe justificar el coste operativo y aportar una señal de calidad distinta.

## Definition of Done

Una tarea de desarrollo no está terminada hasta cumplir, según corresponda:

- [ ] Implementación funcional.
- [ ] Tests unitarios.
- [ ] Tests de integración/funcionales para los flujos afectados.
- [ ] PHPStan verde.
- [ ] PHP-CS-Fixer verde.
- [ ] Deptrac verde cuando afecte a arquitectura.
- [ ] Lint de Symfony/Twig/configuración.
- [ ] Migraciones validadas.
- [ ] Revisión de seguridad.
- [ ] Logs/observabilidad adecuados.
- [ ] Documentación actualizada cuando cambie comportamiento, arquitectura u operación.
- [ ] CI verde.
- [ ] Sin vulnerabilidades conocidas nuevas introducidas por la PR.

## Principios

1. **Automatizar antes que recordar.**
2. **Fallos detectables en CI deben convertirse en checks de CI.**
3. **No aumentar deuda técnica silenciosamente.**
4. **Los tests deben demostrar comportamiento, no implementar los detalles internos.**
5. **Las dependencias deben ser pocas, explícitas y mantenibles.**
6. **La arquitectura es una restricción verificable, no solo documentación.**
