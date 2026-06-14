# Task Planning & Execution Methodology — Lume Galicia

## 1. Task Planning (ANTES de escribir código)

### 1.1 Descomposición de tareas

Cada tarea se desglosa en pasos atómicos siguiendo este formato:

```markdown
## [FEAT-XXX] Título descriptivo

### Objetivo
Una frase clara del valor que aporta la tarea.

### Criterios de aceptación (ACs)
- [ ] AC-1: Descripción verificable
- [ ] AC-2: Descripción verificable

### Sub-tareas
1. Investigación / diseño (no tocar código aún)
2. Implementación del núcleo
3. Tests (unitarios + integración si aplica)
4. Documentación inline (PHPDoc / JSDoc)
5. Revisión de calidad (lint, static analysis, typecheck)
6. Commit + push

### Dependencias
- Bloqueado por: [ISSUE-#]
- Bloquea a: [ISSUE-#]
```

### 1.2 Principios de diseño obligatorios

Antes de cada tarea, verificar:

| Principio          | Checklist                                                                 |
|--------------------|---------------------------------------------------------------------------|
| **SOLID**          | ¿Cada clase tiene una sola responsabilidad? ¿Las dependencias se inyectan? |
| **Clean Code**     | Nombres descriptivos, funciones < 30 líneas, sin comentarios redundantes  |
| **Rendimiento**    | ¿Hay consultas N+1? ¿Se usa caché donde aplica? ¿Circuit breaker?         |
| **Escalabilidad**  | ¿La solución funciona con 10x datos actuales? ¿Mensajería async?          |
| **Usabilidad/A11y**| ¿Labels en formularios? ¿Contraste AA? ¿Teclado navegable?                |
| **Privacidad**     | ¿Se anonimizan datos personales? ¿Los logs no contienen PII?              |
| **Seguridad**      | ¿Validación en servidor? ¿Rate limiting? ¿OWASP top 10 revisado?          |
| **Observabilidad** | ¿Logs estructurados? ¿Métricas de negocio? ¿Traza de errores?             |
| **Testabilidad**   | ¿Puedo testear sin infraestructura externa? ¿Mocks para APIs externas?    |

### 1.3 Documentación por capa

| Capa               | Documentación esperada                                                    |
|--------------------|---------------------------------------------------------------------------|
| **Entidades**      | PHPDoc con descripción de propósito y relaciones                          |
| **Servicios**      | PHPDoc con @param/@return, descripción del contrato en la interfaz        |
| **Controladores**  | PHPDoc con códigos de respuesta HTTP, formato de request/response         |
| **DTOs**           | PHPDoc en cada propiedad, constraints de validación documentados          |
| **Frontend**       | JSDoc en hooks y funciones utilitarias, comentarios en componentes complejos |
| **Tests**          | Nombre descriptivo del método, @covers annotation si aplica               |

---

## 2. Ejecución profesional

### 2.1 Flujo de trabajo

```
┌──────────┐    ┌──────────┐    ┌──────────┐    ┌──────────┐    ┌──────────┐
│ 1. Plan  │───▶│ 2. Code  │───▶│ 3. Test  │───▶│ 4. Review│───▶│ 5. Commit│
└──────────┘    └──────────┘    └──────────┘    └──────────┘    └──────────┘
```

### 2.2 Check de calidad por capa

**PHP (Backend):**
```bash
vendor/bin/php-cs-fixer fix --dry-run    # Estilo de código
vendor/bin/phpstan analyse --level=8     # Análisis estático
php bin/phpunit                         # Tests unitarios + funcionales
php bin/console lint:container          # DI container válido
```

**TypeScript (Frontend):**
```bash
npm run lint         # ESLint
npm run typecheck    # TypeScript strict
npm run build        # Build de producción sin errores
npm run test          # Tests (cuando estén implementados)
```

**Infraestructura:**
```bash
cd infra/terraform && terraform validate  # IaC válido
docker compose build --no-cache           # Build limpio
```

### 2.3 Revisión de seguridad pre-commit

Ejecutar siempre antes de commitear:

```bash
# Buscar secretos, claves, tokens
rg -n "(sk-|api_key|password=|secret=|token=|AKIA|BEGIN.*KEY|ghp_|gho_|ghu_|ghs_)" \
  --include='*.php' --include='*.tsx' --include='*.ts' --include='*.yaml' \
  --include='*.json' --include='*.env' --exclude-dir='vendor' \
  --exclude-dir='node_modules' --exclude-dir='var'

# Buscar credenciales hardcodeadas en PHP
rg -n "('|\")([A-Za-z0-9+/=]{40,})('|\")" apps/api/src/

# Verificar que .env no está en staging
git diff --cached --name-only | grep "\.env$" && echo "ALERTA: .env staged" || true
```

### 2.4 Ejemplo concreto: feature/anonymization

```bash
# 1. Branch
git checkout -b feature/anonymization

# 2. Implementar (iterar)
$EDITOR apps/api/src/Service/Anonymization/AnonymizationService.php
php bin/phpunit tests/Unit/Service/Anonymization/AnonymizationServiceTest.php

# 3. Check de calidad
vendor/bin/php-cs-fixer fix src/Service/Anonymization/ --dry-run
vendor/bin/phpstan analyse --level=8 src/Service/Anonymization/

# 4. Revisar diff sin secretos
git diff | rg "(sk-|api_key|password=|secret=)"
# ^ debe devolver vacío

# 5. Commit con formato Conventional Commits
git add -A
git commit -m "feat: image anonymization pipeline with AWS Rekognition + GD fallback

- Add AnonymizationService with face blurring, EXIF stripping, WebP encoding
- Add S3StorageService with private/public flysystem buckets
- Add unit tests for anonymization, S3 storage, DTOs, and FIRMS service
- Refactor CitizenReportController to use S3 + anonymization pipeline
- Add /register and /perfil pages with Zod validation
- No secrets: all credentials via env vars (%env())

Closes #XX"
```

---

## 3. Formato de commits

### 3.1 Conventional Commits estricto

```
<tipo>[ámbito opcional]: <descripción concisa < 72 chars>

[Cuerpo opcional explicando el qué y por qué, no el cómo]

[Referencia a issues: Closes #XX, Fixes #XX]
```

**Tipos válidos:** `feat`, `fix`, `docs`, `refactor`, `test`, `chore`, `ci`, `perf`, `style`, `build`

### 3.2 Anti-patrones a evitar

- `git add .` sin revisar antes `git diff --staged`
- Commits gigantes (> 20 archivos sin justificación)
- Mensajes vagos: "fix", "update", "changes", "wip"
- Commits con archivos `.env`, `*.pem`, `private.key`
- `git commit --no-verify` para saltarse hooks

### 3.3 Buenas prácticas

- Cada commit debe dejar el proyecto en estado "verde" (tests pasan, build OK)
- Commits atómicos: un cambio lógico = un commit
- Si un commit rompe tests, debe ser seguido por el commit que los arregla
- Siempre revisar `git diff --staged` antes de commitear
- Usar `git add -p` para staging selectivo si el diff es grande

---

## 4. Seguridad pre-push

### 4.1 Checklist antes de push

- [ ] `git diff --cached | rg "secret|password|token|key"` devuelve vacío
- [ ] No hay archivos `.env` en el diff
- [ ] Los tests pasan localmente
- [ ] El build de producción funciona (`npm run build`, sin errores)
- [ ] No hay dependencias con CVEs críticos (`composer audit`, `npm audit`)
- [ ] El mensaje de commit sigue Conventional Commits

### 4.2 Detección automática de secretos

Proyecto usa `.gitignore` para excluir:
- `.env` (todos los entornos excepto `.env.example` y `.env.test`)
- `*.pem`, `*.key`, `*.crt`
- Directorios `vendor/`, `node_modules/`, `var/`

---

## 5. Resumen de comandos rápidos

```bash
# Planificar tarea
echo "## [FEAT-XXX] Título" > docs/tasks/FEAT-XXX.md

# Ejecutar con calidad
make lint && make test

# Revisar seguridad antes de commit
git diff --cached | rg -i "secret|password|token|api.key"

# Commit profesional
git add -p && git commit -m "feat(scope): concise description" && git push

# Subir cambios
git push origin main
```
