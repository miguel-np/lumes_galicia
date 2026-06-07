# Guía de Contribución — Lume Galicia

**Versión:** 1.0  
**Fecha:** 2024-11-25  
**Público:** Colaboradores del proyecto (internos y externos)

---

## 1. Código de Conducta

Lume Galicia es un proyecto de interés público orientado a la protección civil y medioambiental. Se espera de todos los colaboradores:

- **Respeto**: Comunicación profesional y constructiva en todos los canales
- **Colaboración**: Compartir conocimiento, ayudar a otros colaboradores
- **Calidad**: Código testeado, documentado y siguiendo los estándares del proyecto
- **Responsabilidad**: No introducir datos reales de usuarios en entornos de prueba. Respetar estrictamente la privacidad de datos

Las violaciones graves del código de conducta pueden resultar en la revocación del acceso de contribución.

---

## 2. Flujo de Trabajo Git

### 2.1 Estrategia de ramas

```
main                        # Producción. Solo se mergea desde develop vía PR.
  └── develop               # Integración. Rama principal de desarrollo.
        ├── feature/XXXX    # Nuevas funcionalidades
        ├── fix/XXXX         # Corrección de bugs
        ├── refactor/XXXX    # Refactorizaciones sin cambio funcional
        ├── docs/XXXX        # Cambios en documentación
        ├── chore/XXXX       # Tareas de mantenimiento (deps, config)
        └── ci/XXXX          # Cambios en CI/CD
```

- `main`: Código en producción. Protegida. Solo merge de `develop` con PR y CI verde.
- `develop`: Integración continua. Rama por defecto para PRs.
- Ramas de feature/fix: Nomenclatura `tipo/descripcion-breve` en kebab-case. Ej: `feature/satellite-corroboration-handler`, `fix/exif-geolocation-parsing`.

### 2.2 Ciclo de vida de una tarea

```
1. Issue en GitHub → Asignación
2. Crear rama desde develop → git checkout -b feature/XXXX develop
3. Desarrollo local + tests
4. Commits con conventional commits
5. Push → git push origin feature/XXXX
6. Crear Pull Request → develop
7. CI: lint, tests, static analysis
8. Code review (mínimo 1 aprobador)
9. Merge squash → develop
10. Eliminar rama feature/XXXX
```

### 2.3 Convenciones de commits

Usamos [Conventional Commits](https://www.conventionalcommits.org/) v1.0.0:

```
<tipo>[ámbito opcional]: <descripción>

[cuerpo opcional]

[pie opcional]
```

**Tipos permitidos**:

| Tipo | Uso |
|---|---|
| `feat` | Nueva funcionalidad (MINOR version bump) |
| `fix` | Corrección de bug (PATCH version bump) |
| `docs` | Cambios en documentación |
| `style` | Cambios de formato (espacios, punto y coma, etc. — no cambios de lógica) |
| `refactor` | Refactorización de código (sin cambios funcionales ni de bugs) |
| `perf` | Mejora de rendimiento |
| `test` | Añadir o corregir tests |
| `build` | Cambios en sistema de build o dependencias externas |
| `ci` | Cambios en CI/CD (GitHub Actions, Docker, Terraform) |
| `chore` | Tareas de mantenimiento, actualización de dependencias |
| `revert` | Revertir un commit anterior |

**Ámbito**: Opcional. Para indicar el componente afectado: `api`, `web`, `infra`, `ml`, `docs`.

**Ejemplos**:

```
feat(api): implementar handler de corroboración satelital con NASA FIRMS

Añade SatelliteCorroborationHandler que consulta la API FIRMS usando
las coordenadas del reporte. Aplica ST_DWithin con tolerancia de 500m.
Incluye tests de integración con fixtures de focos térmicos simulados.

Closes #42
```

```
fix(web): corregir cálculo de bounding box en anonimización

El difuminado de rostros en el frontend usaba coordenadas normalizadas
sin convertir a píxeles, causando blur en ubicación incorrecta.
```

```
chore(deps): actualizar symfony/framework-bundle a 7.1

Actualización de seguridad. No requiere cambios de código.
```

---

## 3. Proceso de Pull Request

### 3.1 Template de PR

Cada PR debe incluir la siguiente información en su descripción:

```markdown
## Descripción
<!-- Explicación clara y concisa del cambio -->

## Tipo de cambio
- [ ] feat: Nueva funcionalidad
- [ ] fix: Corrección de bug
- [ ] refactor: Refactorización
- [ ] docs: Documentación
- [ ] test: Tests
- [ ] chore: Mantenimiento

## Checklist
- [ ] He ejecutado los tests localmente y pasan
- [ ] He añadido tests que cubren el nuevo código
- [ ] He ejecutado PHP CS Fixer / ESLint y no hay errores de estilo
- [ ] He ejecutado PHPStan (nivel 8) sin errores
- [ ] La documentación se ha actualizado si es necesario
- [ ] No he introducido secretos, tokens ni credenciales en el código
- [ ] He verificado que los fixtures de desarrollo siguen funcionando
- [ ] Si añado una nueva decisión arquitectónica, he creado el ADR correspondiente

## Issues relacionadas
Closes #XXX

## Capturas de pantalla (si aplica)
<!-- Para cambios de UI, incluir antes/después -->

## Notas para el revisor
<!-- Contexto adicional que ayude al revisor a entender el cambio -->
```

### 3.2 Requisitos para merge

- **CI verde obligatorio**: Todos los checks de CI deben pasar:
  - Lint: PHP CS Fixer, ESLint, Prettier
  - Static Analysis: PHPStan nivel 8, TypeScript strict mode
  - Tests unitarios: PHPUnit, Vitest
  - Tests de integración: PHPUnit (con BD)
  - Tests E2E: Playwright (solo en cambios de frontend significativos)
- **Mínimo 1 aprobador**: Code review aprobado por un miembro del equipo core
- **Commits en conventional format**: Los mensajes de commit deben seguir la convención
- **Sin conflictos con develop**: El PR debe estar actualizado con develop

### 3.3 Tipos de merge

- **Squash merge**: Por defecto. Todo el PR se compacta en un solo commit limpio en develop.
- **Rebase merge**: Para PRs pequeños y atómicos donde preservar commits individuales tiene valor.

---

## 4. Estándares de Código

### 4.1 PHP (API Symfony)

- **PHP CS Fixer**: Configuración en `apps/api/.php-cs-fixer.dist.php`. Reglas: Symfony preset + `declare(strict_types=1)`, `ordered_imports`, `no_superfluous_phpdoc_tags`.
- **PHPStan**: Nivel 8 (máximo). Configuración en `apps/api/phpstan.neon`.
- **Tipado estricto**: `declare(strict_types=1)` al inicio de cada archivo PHP.
- **Tipado completo**: Todas las propiedades, parámetros y retornos deben tener tipos declarados.
- **Inyección de dependencias**: Siempre via constructor. NO usar `Container::get()` ni service location.
- **Entidades Doctrine**: Usar atributos PHP 8 (`#[ORM\Entity]`) no anotaciones de docblock.
- **DTOs**: Usar objetos inmutables con `readonly` properties para entrada de API, no arrays.
- **Valoración**: Usar Value Objects para conceptos de dominio (ej. `Coordinates`, `Email`, `Score`).
- **Excepciones**: Excepciones de dominio en `App\Exception\`. No lanzar `\Exception` genérica.

### 4.2 TypeScript / React (Frontend Next.js)

- **ESLint**: Configuración en `apps/web/.eslintrc.js`. Extiende `next/core-web-vitals`, `@typescript-eslint/recommended`, `prettier`.
- **Prettier**: Configuración en `apps/web/.prettierrc`. Single quotes, trailing commas, 2 spaces.
- **TypeScript strict**: `strict: true` en `tsconfig.json`.
- **Componentes**: Functional components con hooks. Props tipadas con interfaces (no types inline).
- **RSC vs Client**: Usar React Server Components por defecto. Solo `'use client'` cuando sea necesario (hooks, interactividad).
- **Estilos**: Tailwind CSS con clases utilitarias. Componentes base de `shadcn/ui`.
- **Estado global**: Zustand para estado de aplicación compartido. Evitar prop drilling profundo.

### 4.3 SQL / Migraciones

- **Migraciones Doctrine**: Siempre generadas automáticamente con `make:migration` y revisadas manualmente.
- **Nombres**: Las migraciones deben describir el cambio (ej. `Version20241125100000AddUserReputationTable`).
- **SQL en consultas espaciales**: Usar `NativeQuery` de Doctrine para consultas con funciones PostGIS.
- **Índices**: Crear índices en columnas usadas en `WHERE`, `JOIN` y funciones espaciales (`USING GIST`).
- **Nunca usar SQL crudo con concatenación de strings**: Siempre parámetros preparados o QueryBuilder.

---

## 5. Cómo Escribir Tests

### 5.1 Tests de API (PHPUnit)

**Estructura**:

```
apps/api/tests/
├── Unit/                    # Tests unitarios (sin BD, sin Symfony kernel)
│   ├── Service/
│   │   ├── ReputationServiceTest.php
│   │   └── ScoringServiceTest.php
│   └── ValueObject/
│       └── CoordinatesTest.php
└── Integration/             # Tests de integración (con BD, con Kernel)
    ├── Controller/
    │   └── ReportControllerTest.php
    ├── Handler/
    │   └── ExifValidationHandlerTest.php
    └── Repository/
        └── CitizenReportRepositoryTest.php
```

**Convenciones**:

```php
class ReputationServiceTest extends TestCase
{
    // Usar atributos PHP para DataProviders
    #[DataProvider('provideScoresForBayesianCalculation')]
    public function testCalculateReputation(
        int $validatedReports,
        int $totalReports,
        float $expectedReputation
    ): void {
        $service = new ReputationService(alpha: 1.0, beta: 1.0);
        $reputation = $service->calculate($validatedReports, $totalReports);
        
        $this->assertEqualsWithDelta($expectedReputation, $reputation, 0.01);
    }
    
    public static function provideScoresForBayesianCalculation(): array
    {
        return [
            'new user no reports' => [0, 0, 0.5],
            'perfect reputation' => [10, 10, 0.916],
            'one correct one wrong' => [1, 2, 0.5],
            'mostly correct' => [8, 10, 0.75],
        ];
    }
}
```

### 5.2 Tests de Frontend (Vitest + React Testing Library)

```typescript
// apps/web/src/components/__tests__/ReportCard.test.tsx
import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { ReportCard } from '../ReportCard';

describe('ReportCard', () => {
  it('displays report score with correct color', () => {
    render(<ReportCard report={mockReport} />);
    
    const score = screen.getByText('0.85');
    expect(score).toBeInTheDocument();
    expect(score).toHaveClass('text-green-600'); // Umbral alto
  });

  it('calls onConfirm when confirm button is clicked', async () => {
    const onConfirm = vi.fn();
    render(<ReportCard report={mockReport} onConfirm={onConfirm} />);
    
    fireEvent.click(screen.getByRole('button', { name: /confirmar/i }));
    expect(onConfirm).toHaveBeenCalledWith(mockReport.id);
  });
});
```

### 5.3 Tests E2E (Playwright)

```typescript
// apps/web/e2e/report-flow.spec.ts
import { test, expect } from '@playwright/test';

test('complete report creation flow', async ({ page }) => {
  await page.goto('/login');
  await page.fill('[name="email"]', 'user@test.com');
  await page.fill('[name="password"]', 'password');
  await page.click('button[type="submit"]');
  
  await expect(page).toHaveURL('/dashboard');
  await page.click('text=Reportar incendio');
  
  // Seleccionar ubicación en el mapa y subir foto...
  // Verificar que el reporte aparece en la lista
});
```

---

## 6. Cómo Reportar Issues

### 6.1 Template de issue

```markdown
### Descripción del problema
<!-- Descripción clara y concisa del bug o solicitud -->

### Pasos para reproducir (si es bug)
1. Ir a '...'
2. Hacer clic en '...'
3. Observar error '...'

### Comportamiento esperado
<!-- Descripción de lo que debería ocurrir -->

### Comportamiento actual
<!-- Descripción de lo que ocurre actualmente -->

### Capturas de pantalla / Logs
<!-- Si aplica, añadir capturas o extractos de logs -->

### Entorno
- Dispositivo: [ej. Desktop, iPhone 15]
- Navegador: [ej. Chrome 120, Safari 17]
- Entorno: [dev, staging, prod]

### Contexto adicional
<!-- Cualquier otra información relevante -->
```

### 6.2 Etiquetas de issues

| Etiqueta | Descripción |
|---|---|
| `bug` | Comportamiento incorrecto |
| `feature` | Solicitud de nueva funcionalidad |
| `enhancement` | Mejora de funcionalidad existente |
| `security` | Vulnerabilidad o riesgo de seguridad |
| `performance` | Problema de rendimiento |
| `docs` | Documentación |
| `good first issue` | Issues adecuados para nuevos colaboradores |
| `help wanted` | Se busca ayuda de la comunidad |
| `blocked` | Bloqueado por otra tarea o dependencia |

---

## 7. Cómo Proponer ADRs

Cuando una decisión técnica cumple alguno de estos criterios, debe documentarse como ADR:

- Afecta a la arquitectura del sistema (elección de tecnología, patrón de diseño, estructura de componentes)
- Implica un trade-off significativo (rendimiento vs mantenibilidad, coste vs velocidad)
- Es difícil de revertir en el futuro
- Afecta al cumplimiento normativo (RGPD, seguridad)
- Generó debate en el equipo y la decisión final debe quedar registrada

### Proceso de propuesta de ADR

1. Tomar la plantilla de ADR de `docs/adr/0001-record-architecture-decisions.md`
2. Crear un nuevo archivo en `docs/adr/` con el número secuencial correspondiente y título en kebab-case
3. Redactar el ADR con todos los campos: Contexto, Decisión, Consecuencias, Alternativas consideradas
4. Crear un PR con el ADR como propuesta (estado: `Propuesto`)
5. Discusión y revisión por el equipo (mínimo 2 aprobadores del equipo core)
6. Una vez aprobado, cambiar estado a `Aceptado` y mergear

### Secciones obligatorias de un ADR

- **Estado**: `Propuesto`, `Aceptado`, `Obsoleto`, `Reemplazado por ADR-NNNN`
- **Fecha**: Fecha de la decisión
- **Contexto**: ¿Qué problema intentamos resolver? ¿Qué fuerzas están en juego?
- **Decisión**: ¿Qué hemos decidido y por qué?
- **Consecuencias**: ¿Qué impacto tendrá? Positivo y negativo.
- **Alternativas consideradas**: ¿Qué otras opciones evaluamos? ¿Por qué las descartamos?

---

## 8. Gestión de Dependencias

### 8.1 Actualización de dependencias PHP

```bash
# Ver dependencias desactualizadas
composer outdated

# Actualizar dependencias menores/parches
composer update

# Actualizar una dependencia específica
composer update symfony/framework-bundle

# Tras actualizar: ejecutar tests completos
php bin/phpunit
php vendor/bin/phpstan analyse
```

### 8.2 Actualización de dependencias Node.js

```bash
# Ver dependencias desactualizadas
npm outdated

# Actualizar dependencias menores/parches
npm update

# Revisar cambios de seguridad
npm audit

# Corregir vulnerabilidades automáticamente (con precaución)
npm audit fix
```

---

## 9. Seguridad en Contribuciones

### 9.1 Lo que NUNCA debes hacer

- **NO** incluyas secretos, tokens, claves API o contraseñas en el código fuente
- **NO** subas archivos `.env` con valores reales (usa `.env.example` con placeholders)
- **NO** incluyas datos reales de usuarios en fixtures o tests
- **NO** desactives comprobaciones de seguridad para "que funcione rápido"
- **NO** merguees a `main` sin PR y code review

### 9.2 Si encuentras una vulnerabilidad de seguridad

- **NO** abras un issue público. Las vulnerabilidades de seguridad deben reportarse de forma privada
- Envía un email a `security@lumegalicia.gal` con los detalles
- Incluye: descripción de la vulnerabilidad, pasos para reproducir, impacto potencial
- El equipo de seguridad responderá en menos de 48 horas
- Se aplicará la política de divulgación responsable (coordinar publicación tras parche)

---

## 10. Canales de Comunicación

| Canal | Propósito |
|---|---|
| GitHub Issues | Reporte de bugs y solicitudes de funcionalidades |
| GitHub Pull Requests | Discusión técnica sobre cambios de código |
| GitHub Discussions | Preguntas generales, ideas, comunidad |
| Slack `#lume-dev` | Comunicación diaria del equipo de desarrollo |
| Slack `#lume-tech-leads` | Decisiones técnicas y arquitectura |
| Email `dpo@lumegalicia.gal` | Cuestiones de protección de datos |
| Email `security@lumegalicia.gal` | Reporte de vulnerabilidades de seguridad |

---

## 11. Reconocimiento

Todos los colaboradores son reconocidos en el archivo `CONTRIBUTORS.md` (a generar en el futuro). Las contribuciones significativas (features grandes, ADRs, documentación extensa) serán destacadas en las release notes.

---

## 12. Licencia

El código de Lume Galicia se distribuye bajo la licencia [GNU Affero General Public License v3.0 (AGPL-3.0)](https://www.gnu.org/licenses/agpl-3.0.html). Al contribuir, aceptas que tus contribuciones se distribuyan bajo esta misma licencia.

---

## Referencias

- [Conventional Commits v1.0.0](https://www.conventionalcommits.org/)
- [Symfony Coding Standards](https://symfony.com/doc/current/contributing/code/standards.html)
- [Next.js Contributing Guide](https://github.com/vercel/next.js/blob/canary/contributing.md)
- [PHPUnit Documentation](https://docs.phpunit.de/en/11.0/)
- [Vitest Documentation](https://vitest.dev/guide/)
- [Playwright Documentation](https://playwright.dev/docs/intro)
