# Guía de Setup Local — Lume Galicia

**Versión:** 1.0  
**Fecha:** 2024-11-25  
**Público:** Desarrolladores que se incorporan al proyecto

---

> **Guía histórica, no certificada para el stack actual.** Los ejemplos de Compose,
> runtimes y fixtures que siguen no son el procedimiento recomendado y pueden
> ser incompatibles. No ejecutes comandos de creación/reset/carga de fixtures
> sobre bases existentes. Consulta la [guía local de calidad actual](development/local-quality.md).
> Los procedimientos de despliegue y servicios externos están aplazados.

## 1. Requisitos Previos

### 1.1 Software obligatorio

| Herramienta | Versión mínima | Verificación |
|---|---|---|
| Docker | 24.x o superior | `docker --version` |
| Docker Compose | v2.x o superior | `docker compose version` |
| Node.js | 26.15.1 | `node --version` |
| npm | 10.x | `npm --version` |
| PHP | 8.4 (CI usa 8.5) | `php --version` |
| Composer | 2.7 o superior | `composer --version` |
| Git | 2.40 o superior | `git --version` |

### 1.2 Software opcional pero recomendado

| Herramienta | Propósito |
|---|---|
| AWS CLI v2 | Interactuar con S3, SQS, ECR en staging/producción |
| jq | Procesar respuestas JSON en scripts |
| Symfony CLI | `symfony serve`, `symfony console` (atajos útiles) |
| Insomnia / Postman | Testear endpoints de la API manualmente |

### 1.3 Recursos del sistema

- Mínimo **8 GB RAM** disponibles para Docker
- Mínimo **20 GB** de espacio libre en disco
- Sistema operativo: Linux (recomendado), macOS (soportado), Windows con WSL2 (soportado)

---

## 2. Clonar el Repositorio

```bash
git clone git@github.com:lume-galicia/lume-galicia.git
cd lume-galicia
```

Estructura del monorepo:

```
lume-galicia/
├── apps/
│   ├── api/         # Symfony 7 API (PHP 8.4+)
│   └── web/         # Next.js 15 Frontend (TypeScript)
├── infra/
│   ├── docker/      # Dockerfiles y docker-compose.yml
│   ├── k8s/         # Manifiestos Kubernetes (para futura migración desde ECS)
│   └── terraform/   # Infraestructura como código (AWS)
├── packages/
│   ├── ml-models/   # Modelos ML (MobileNet, Tesseract)
│   └── shared-types/ # Tipos TypeScript compartidos API ↔ Frontend
├── docs/            # Documentación (ADRs, runbooks, arquitectura)
├── docker-compose.yml       # Stack de desarrollo completo
├── docker-compose.prod.yml  # Stack de producción (referencia)
├── Makefile                 # Tareas comunes automatizadas
└── README.md
```

---

## 3. Configuración del Entorno

### 3.1 Variables de entorno

```bash
# API
cp apps/api/.env.example apps/api/.env
```

Editar `apps/api/.env` con los valores para desarrollo local.

Para el Docker de desarrollo, prepara una variable local privada y nunca la
incluyas en Git. En una instalación **nueva**, desde la raíz del proyecto:

```bash
umask 077
# No sobrescribir una configuración privada existente.
if [ ! -e .env.local ]; then
  (set -o noclobber; printf 'LUMES_DEV_DB_PASSWORD=%s\n' "$(openssl rand -hex 24)" > .env.local)
fi
# Comprueba que el fichero contiene la variable antes de iniciar Docker.
```

Usa `docker compose --env-file .env.local -f infra/docker/docker-compose.yml`
para la configuración y arranque local. Si ya existe un volumen PostgreSQL,
**no generes otra contraseña ni elimines el volumen**: configura su contraseña
local vigente en el fichero privado. Cambiar solo el entorno no cambia la
contraseña de una base de datos existente. Una rotación de un entorno real
requiere autorización y un procedimiento separado. No reutilices secretos
locales en otros entornos.

Sustituye `<LOCAL_DB_PASSWORD>` por ese valor privado en la URL de conexión
local (si contiene caracteres reservados, codifícalos para URL). No copies
este marcador como contraseña literal.

Las claves JWT de PHPUnit deben ser desechables o suministrarse por el operador
local. `phpunit.xml.dist` ya no proporciona una frase de paso fija. CI suministra
su propia frase y genera claves sintéticas. Para una ejecución local aislada,
crea un directorio temporal, exporta `JWT_SECRET_KEY`, `JWT_PUBLIC_KEY` y una
frase aleatoria, genera el par de prueba en ese directorio y elimínalo al terminar.
No reemplaces las claves JWT ya existentes de desarrollo o de un servidor real.

Ejemplo de configuración local (sin secretos reales):

```env
# apps/api/.env
APP_ENV=dev
APP_SECRET=change_me_to_a_random_secret_key_32chars

# Base de datos (valores del docker-compose)
DATABASE_URL="postgresql://lume:<LOCAL_DB_PASSWORD>_password@127.0.0.1:5432/lume_galicia?serverVersion=16&charset=utf8"

# Redis (valores del docker-compose)
REDIS_URL="redis://127.0.0.1:6379"

# JWT (generar claves locales, no usar en producción)
JWT_SECRET_KEY=%kernel.project_dir%/config/jwt/private.pem
JWT_PUBLIC_KEY=%kernel.project_dir%/config/jwt/public.pem
JWT_PASSPHRASE=dev_jwt_passphrase

# Messenger (Doctrine transport para desarrollo local)
MESSENGER_TRANSPORT_DSN=doctrine://default

# API keys externas (opcional en desarrollo local; dejar vacío para usar mocks)
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
GOOGLE_VISION_API_KEY=
HIVE_API_KEY=
NASA_FIRMS_API_KEY=

# S3 (opcional; en desarrollo se usa almacenamiento local)
S3_PUBLIC_BUCKET=lume-galicia-public-media-dev
S3_PRIVATE_BUCKET=lume-galicia-private-media-dev
```

```bash
# Frontend
cp apps/web/.env.example apps/web/.env.local
```

Editar `apps/web/.env.local`:

```env
# apps/web/.env.local
NEXT_PUBLIC_API_URL=http://localhost:8000
NEXTAUTH_URL=http://localhost:3000
NEXTAUTH_SECRET=change_me_to_a_random_secret_key_32chars
NEXT_PUBLIC_MAPBOX_TOKEN=  # Opcional: token de Mapbox para mapas (sin token usa OpenStreetMap tiles)
```

### 3.2 Generar claves JWT locales

```bash
# Crear directorio para claves JWT
mkdir -p apps/api/config/jwt

# Generar clave privada
openssl genpkey -algorithm RSA -out apps/api/config/jwt/private.pem -pkeyopt rsa_keygen_bits:4096

# Extraer clave pública
openssl rsa -pubout -in apps/api/config/jwt/private.pem -out apps/api/config/jwt/public.pem

# Establecer permisos
chmod 600 apps/api/config/jwt/private.pem
chmod 644 apps/api/config/jwt/public.pem
```

---

## 4. Iniciar el Entorno de Desarrollo

### 4.1 Docker Compose

Desde la raíz, guarda tres variables en el fichero privado `.env.local`.
Conserva el valor de `LUMES_DEV_DB_PASSWORD` si tienes un volumen existente.
Para las dos variables nuevas, genera valores distintos con `openssl rand -hex 32`.

- `LUMES_DEV_DB_PASSWORD`
- `LUMES_DEV_APP_SECRET`
- `LUMES_DEV_JWT_PASSPHRASE`

```bash
docker compose --env-file .env.local -f infra/docker/docker-compose.yml up -d --build
docker compose --env-file .env.local -f infra/docker/docker-compose.yml ps
curl --fail http://localhost:8000/api/health
```

La web se abre en http://localhost:3000. Compose instala las dependencias desde
los archivos de bloqueo, genera las claves locales de JWT y aplica las
migraciones. En desarrollo las fotos se guardan en `var/local-media`, dentro
del volumen de la API. Activa `--profile worker` para consumir las tres colas.
Activa `--profile ml` para probar el servicio de inferencia por separado.
Sin un modelo disponible, su comprobación de salud devuelve 503.

### 4.2 Desarrollo con PHP y Node.js locales

```bash
composer --working-dir=apps/api install
npm ci
```

Ejecuta los comandos de npm desde la raíz para resolver los paquetes del
monorepo. Usa migraciones revisadas para modificar PostgreSQL. Evita aplicar el
SQL de `doctrine:schema:update` sin revisar sus diferencias con las migraciones
y los objetos que mantiene cada componente.

---

## 5. Configurar la Base de Datos

```bash
# Acceder al contenedor de la API
docker compose exec api bash

# Dentro del contenedor:

# Crear la base de datos
php bin/console doctrine:database:create --if-not-exists

# Ejecutar migraciones
php bin/console doctrine:migrations:migrate --no-interaction

# Habilitar extensión PostGIS (si no se ejecutó en la migración inicial)
php bin/console doctrine:query:sql "CREATE EXTENSION IF NOT EXISTS postgis;"

# Verificar que PostGIS está habilitado
php bin/console doctrine:query:sql "SELECT PostGIS_Version();"
```

---

## 6. Cargar Datos de Ejemplo (Fixtures)

```bash
# Dentro del contenedor API
php bin/console doctrine:fixtures:load --no-interaction

# Esto carga:
# - 5 usuarios de prueba (user@test.com / password, moderator@test.com / password, admin@test.com / password)
# - 20 municipios gallegos con polígonos GeoJSON
# - 30 reportes de ejemplo (aprobados, pendientes, rechazados)
# - 10 focos térmicos satelitales simulados
# - Datos de reputación iniciales
```

### Credenciales de prueba

| Rol | Email | Contraseña |
|---|---|---|
| Usuario | `user@test.com` | `password` |
| Moderador | `moderator@test.com` | `password` |
| Administrador | `admin@test.com` | `password` |

---

## 7. Iniciar los Servidores de Desarrollo

### 7.1 API Symfony

```bash
# Opción A: Usando Symfony CLI (recomendado, con HTTPS local)
cd apps/api
symfony serve --port=8000

# Opción B: Usando el servidor de desarrollo de PHP
cd apps/api
php -S 0.0.0.0:8000 -t public/
```

La API estará disponible en `http://localhost:8000/api`.

Endpoints de prueba:

```bash
# Health check
curl http://localhost:8000/api/health

# Documentación de la API (si está configurado NelmioApiDocBundle o similar)
curl http://localhost:8000/api/doc
```

### 7.2 Workers de Symfony Messenger (desarrollo)

En una terminal separada:

```bash
cd apps/api
php bin/console messenger:consume scoring_high_priority scoring_standard post_publication_watcher -vv
```

En desarrollo, los mensajes se transportan mediante Doctrine (tablas en PostgreSQL), por lo que no necesitas SQS ni RabbitMQ.

### 7.3 Frontend Next.js

```bash
cd apps/web
npm run dev
```

El frontend estará disponible en `http://localhost:3000`.

---

## 8. Verificar el Setup

### 8.1 Tests de salud del sistema

```bash
# 1. Health check de la API
curl -s http://localhost:8000/api/health | jq .

# 2. Probar autenticación
curl -s -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@test.com","password":"password"}' | jq .

# 3. Verificar frontend
curl -s http://localhost:3000 | head -20
```

### 8.2 Flujo completo de prueba

1. Abrir `http://localhost:3000` en el navegador
2. Iniciar sesión como `user@test.com` / `password`
3. Crear un reporte: hacer clic en "Reportar incendio", seleccionar ubicación en el mapa, subir una foto
4. El reporte debería aparecer en "Mis reportes" con estado "Pendiente"
5. Cerrar sesión e iniciar como `moderator@test.com` / `password`
6. En el panel de moderación, debería aparecer el nuevo reporte
7. Aprobar o rechazar el reporte

---

## 9. Ejecutar Tests

### 9.1 Tests de la API (PHPUnit)

```bash
cd apps/api

# Todos los tests
php bin/phpunit

# Solo tests unitarios
php bin/phpunit --testsuite=unit

# Solo tests de integración
php bin/phpunit --testsuite=integration

# Con coverage (requiere Xdebug)
php bin/phpunit --coverage-html=var/coverage
```

### 9.2 Tests del Frontend (Vitest + Playwright)

```bash
cd apps/web

# Tests unitarios y de componentes
npm test

# Tests en modo watch (desarrollo)
npm run test:watch

# Tests E2E con Playwright
npx playwright install  # Primera ejecución: instalar navegadores
npm run test:e2e
```

### 9.3 Análisis estático

```bash
# PHP CS Fixer (estilo de código)
cd apps/api
php vendor/bin/php-cs-fixer fix --dry-run --diff

# PHPStan (análisis estático nivel 8)
php vendor/bin/phpstan analyse

# ESLint (frontend)
cd apps/web
npm run lint

# Prettier (formateo frontend)
npm run format:check
```

---

## 10. Comandos Útiles de Desarrollo

```bash
# ─── SYMFONY ───

# Listar todas las rutas de la API
php bin/console debug:router

# Ver configuración de Doctrine
php bin/console debug:config doctrine

# Ver todos los servicios del contenedor
php bin/console debug:container

# Ver handlers de Messenger registrados
php bin/console debug:messenger

# Limpiar caché
php bin/console cache:clear

# Ver consultas SQL ejecutadas en la última petición (modo dev)
# (automático con Symfony Profiler en http://localhost:8000/_profiler)

# ─── BASE DE DATOS ───

# Conectar a PostgreSQL
docker compose exec database psql -U lume -d lume_galicia

# Dentro de psql:
\l                      # Listar bases de datos
\dt                     # Listar tablas
\d citizen_report       # Describir tabla
SELECT PostGIS_Version();

# ─── DOCKER ───

# Ver logs de un servicio
docker compose logs -f api

# Reiniciar un servicio
docker compose restart api

# Reconstruir imágenes después de cambios en Dockerfile
docker compose build --no-cache api

# Detener todo
docker compose down

# Eliminar todo (incluyendo volúmenes — ¡pérdida de datos de BD!)
docker compose down -v

# ─── VARIOS ───

# Crear una nueva migración tras cambios en entidades
php bin/console make:migration

# Aplicar migración
php bin/console doctrine:migrations:migrate

# Revertir última migración
php bin/console doctrine:migrations:migrate prev

# Validar esquema de BD contra entidades
php bin/console doctrine:schema:validate
```

---

## 11. Configuración Opcional: AWS Local

Para funcionalidades que dependen de AWS (S3, Rekognition, SQS) en desarrollo, tienes dos opciones:

### 11.1 Opción A: LocalStack (simula AWS localmente)

```bash
# Añadir LocalStack al docker-compose (ya incluido en docker-compose.yml)
docker compose --profile aws up -d

# Configurar en .env:
AWS_ENDPOINT_URL=http://localhost:4566
AWS_ACCESS_KEY_ID=test
AWS_SECRET_ACCESS_KEY=test
AWS_DEFAULT_REGION=eu-west-1

# Crear buckets S3 en LocalStack
aws --endpoint-url=http://localhost:4566 s3 mb s3://lume-galicia-public-media-dev
aws --endpoint-url=http://localhost:4566 s3 mb s3://lume-galicia-private-media-dev

# Crear colas SQS en LocalStack
aws --endpoint-url=http://localhost:4566 sqs create-queue --queue-name lume-scoring-high.fifo
```

### 11.2 Opción B: Usar credenciales reales de AWS (sandbox)

Si tienes acceso a una cuenta AWS de desarrollo/sandbox:

```bash
# Configurar AWS CLI con perfil de desarrollo
aws configure --profile lume-dev

# Las credenciales se almacenan en ~/.aws/credentials
# Configurar en apps/api/.env:
AWS_ACCESS_KEY_ID=your_dev_key
AWS_SECRET_ACCESS_KEY=your_dev_secret
AWS_DEFAULT_REGION=eu-west-1
```

**Precaución**: Nunca uses credenciales de producción en desarrollo. Asegúrate de que el perfil de desarrollo apunta a una cuenta AWS sandbox separada.

---

## 12. Solución de Problemas Comunes

### 12.1 "Connection refused" al conectar a PostgreSQL

```bash
# Verificar que el contenedor de BD está corriendo
docker compose ps database

# Si no está corriendo, levantar solo la BD
docker compose up -d database

# Verificar que el puerto 5432 no está ocupado por otra instancia de PostgreSQL local
sudo lsof -i :5432
```

### 12.2 Error "Extension postgis not available"

```bash
# Acceder al contenedor de BD
docker compose exec database bash

# Verificar extensiones disponibles
psql -U lume -d lume_galicia -c "SELECT * FROM pg_available_extensions WHERE name = 'postgis';"

# Instalar manualmente si no está
psql -U lume -d lume_galicia -c "CREATE EXTENSION IF NOT EXISTS postgis;"
```

### 12.3 Error de permisos en claves JWT

```bash
# Ajustar permisos
chmod 600 apps/api/config/jwt/private.pem
chmod 644 apps/api/config/jwt/public.pem
```

### 12.4 Frontend no puede conectar con la API (CORS)

Verificar que en `apps/api/.env` la variable `CORS_ALLOW_ORIGIN` está configurada:

```env
CORS_ALLOW_ORIGIN=http://localhost:3000
```

### 12.5 Docker sin suficiente memoria

```bash
# Limpiar recursos Docker no usados
docker system prune -a --volumes

# Verificar uso de recursos
docker stats
```

Si el problema persiste, reducir servicios en `docker-compose.yml` o aumentar memoria asignada a Docker en Docker Desktop.

---

## 13. Siguientes Pasos

Una vez que el entorno local está funcionando:

1. Leer la [documentación de arquitectura](./arquitectura.md) para entender el sistema completo
2. Revisar los [ADRs](./adr/) para entender decisiones técnicas clave
3. Leer la [guía de contribución](./contributing.md) para conocer el flujo de trabajo
4. Explorar el código de la API: `apps/api/src/`
5. Explorar el código del frontend: `apps/web/src/`

---

## 14. Referencias

- [Symfony 7 Documentation](https://symfony.com/doc/7.x/index.html)
- [Next.js 15 Documentation](https://nextjs.org/docs)
- [Doctrine ORM Documentation](https://www.doctrine-project.org/projects/doctrine-orm/en/current/)
- [PostGIS Documentation](https://postgis.net/docs/)
- [Docker Compose Documentation](https://docs.docker.com/compose/)
