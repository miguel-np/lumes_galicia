# Calidad local y CI (sin despliegue)

La rama principal se valida con PHP 8.6, Composer 2.11.4, Symfony 7.4 LTS,
Node 26 LTS (>=26.15.1, <27), npm 11.21.3, Next.js 16, PostgreSQL 19/PostGIS 3.7.1
y Redis 8. La instalación Node se realiza desde la raíz del monorepo.
El control de estilo permanece obligatorio bajo PHP 8.5, que soporta la versión de PHP CS Fixer fijada; las pruebas y el análisis de ejecución usan 8.6. Los
Dockerfiles históricos de producción de `infra/docker` no están certificados con
estos runtimes. No utilizarlos para preparar un servidor.

## Preparar una copia de pruebas

- Usa una copia desechable del repositorio y una base **exclusivamente de
  pruebas**, vacía y sin datos reales. Las pruebas funcionales truncan tablas.
- La configuración y comandos canónicos son los de
  [CI](../../.github/workflows/ci.yml) y
  [Security Scan](../../.github/workflows/security-scan.yml). Los servicios
  tienen imágenes fijadas por digest. No reutilices una base local de desarrollo,
  un volumen existente, ni una URL/credencial de producción.
- Prepara PostGIS y Redis aislados en loopback. `DATABASE_URL` y
  `DATABASE_TEST_URL` apuntan a la misma base de nombre base (sin `_test`);
  Symfony añade `_test` en `APP_ENV=test`. Crea la base física correspondiente
  en el servicio desechable. `REDIS_URL`, `REDIS_CACHE_URL`,
  `REDIS_RATE_LIMITER_URL` y `REDIS_MESSENGER_URL` apuntan solo al Redis de prueba.
- Genera una frase de paso y un par JWT descartables, fuera de cualquier
  directorio de claves existente; no sobrescribas `.env`, claves ni datos.
  Configura `MAILER_DSN=null://null`, `S3_ENDPOINT=http://127.0.0.1:9`, un bucket
  y credenciales ficticios, y deja los proveedores externos y Sentry vacíos.
  Messenger usa `doctrine://default`. En frontend usa
  `NEXT_PUBLIC_API_URL=http://127.0.0.1:8000` (sin `/api`),
  `NEXTAUTH_URL=http://127.0.0.1:3000` y un secreto local aleatorio.
  Los valores restantes se recogen en el entorno de CI y `.env.example`. En la copia nueva, si falta el archivo `apps/api/.env`,
  puedes copiar la plantilla sin sobrescribir un archivo existente y exportar
  explícitamente las variables de prueba antes de ejecutar comandos.

En esa copia aislada, con la configuración de prueba ya preparada:

```bash
# PHP 8.6 y extensiones pdo_pgsql, pgsql, redis, gd, exif, intl, opcache, zip, curl
(cd apps/api && composer validate --strict && composer install --prefer-dist --no-interaction && composer check-platform-reqs)
npm ci

# Migración solo de la base desechable y claves de prueba
(cd apps/api && APP_ENV=test php bin/console doctrine:migrations:migrate --no-interaction)
(cd apps/api && APP_ENV=test php bin/console lexik:jwt:generate-keypair --skip-if-exists)

# Pruebas API y web: cualquier fallo devuelve un estado no cero
make test
# Ejecutar con PHP 8.5 (PHP CS Fixer 3.95.33 no soporta 8.6 todavía):
(cd apps/api && php8.5 vendor/bin/php-cs-fixer fix --dry-run --diff --allow-risky=yes --config=.php-cs-fixer.dist.php)
(cd apps/api && php vendor/bin/phpstan analyse --memory-limit=768M --no-progress)
npm run lint -w apps/web
npm run typecheck -w apps/web
npm run build -w apps/web
```

La suite Playwright necesita ambos servidores locales, los fixtures sintéticos
que emplea CI y Chromium; el caso de expiración usa un JWT de duración breve.
Consulta las órdenes exactas del job `browser-tests` antes de ejecutarla.
`make test` no sustituye E2E, cobertura ni los controles de seguridad.
`make test-coverage` necesita un controlador de cobertura compatible.

## Carga de fixtures o reinicio explícito

`make db-setup` carga fixtures de ejemplo y puede purgar tablas; `make db-reset`
elimina y vuelve a crear la base. Ambos requieren `APP_ENV=test`, las dos URLs
iguales y explícitas de PostgreSQL de loopback, nombre base terminado en
`_disposable`, puerto explícito y `LUMES_CONFIRM_DISPOSABLE_DB=YES`. Symfony
añade `_test` al nombre base. No se admiten parámetros de conexión ambiguos,
como `host` o `dbname` en la query. La comprobación no se conecta a la base:
es una barrera contra errores accidentales, no una prueba de que el destino
carezca de datos reales. Nunca usar un túnel a un servidor ni reutilizar una
base existente. Si no hace falta purgar o cargar fixtures, utiliza la migración
expresa de la sección anterior. Las pruebas de esta barrera simulan los
comandos; no eliminan ninguna base ni cargan datos en un entorno real.

## Docker Compose para desarrollo local

Usa exclusivamente una copia local y datos de desarrollo. No es una receta de
producción ni un despliegue. Desde la raíz, crea un archivo privado `.env.local`
con `LUMES_DEV_DB_PASSWORD`, `LUMES_DEV_APP_SECRET` y
`LUMES_DEV_JWT_PASSPHRASE`. Genera los secretos de aplicación y JWT con valores
diferentes (`openssl rand -hex 32`). Conserva los secretos vigentes de cualquier
volumen moderno existente; no borres volúmenes o claves para resolver un error.

```bash
make up
# Alternativa explícita, con worker local opcional
# docker compose --env-file .env.local -f infra/docker/docker-compose.yml --profile worker up --build --wait
curl --fail http://localhost:8000/api/health
make logs
make down
```

La web utiliza `http://localhost:3000`; API, PostgreSQL, Redis y ML se publican
solo en loopback. La imagen de desarrollo instala las dependencias de Composer
fijadas, genera claves JWT locales si no existen y aplica migraciones; no carga
fixtures ni reinicia datos automáticamente. Los originales de imágenes se guardan
fuera del directorio público, en `var/local-media/private`, sin proveedores
externos, y el entorno de desarrollo no genera URLs públicas remotas. El perfil
`worker` consume las tres colas por sondeo local (Doctrine), no por
notificaciones PostgreSQL compartidas: una cola anterior podría consumir una
notificación destinada a otra y retrasar la entrega hasta un minuto. La
regresión comprueba recepción posterior al reposo en las colas estándar y de
revisión. No cambia la configuración de producción. El perfil `ml` es
independiente y no configura inferencia externa ni requiere un modelo. No se monta ni transmite una imagen real en CI.

El entorno local utiliza ahora la misma construcción fijada de PostgreSQL 19/PostGIS 3.7.1
y Redis 8 que CI. El contenedor Debian original reportó vulnerabilidades altas
y críticas; los paquetes Wolfi firmados proporcionan PostgreSQL 19.0 y el
[parche PostGIS 3.7.1](https://postgis.net/2026/12/PostGIS-Patch-Releases/)
con el entrypoint oficial compatible y ejecución sin privilegios. Redis conserva
el digest oficial e instala los paquetes BusyBox corregidos de Alpine v3.23.
Las cinco imágenes se someten a escaneo, SBOM y pruebas reales; no se publica
ninguna imagen. El proyecto `lume-pg19-local`, volúmenes
`postgres19_wolfi_data` y `redis8_pg19_patched_data` y la red moderna son independientes de la
configuración anterior (PostgreSQL 16/17 y Redis 7/8). Si ejecutabas el entorno antiguo,
detén sus contenedores con su configuración anterior antes de arrancar la nueva,
sin eliminar ningún volumen; ambos usan los mismos puertos locales.

El nuevo proyecto comienza vacío: no importa automáticamente registros, claves
JWT, imágenes ni sesiones del anterior. No es una migración de datos ni una
actualización in situ. PostgreSQL 18+ utiliza `/var/lib/postgresql` como nuevo
punto de montaje; nunca conectes los volúmenes anteriores a esta imagen. Para
migrar datos existentes se requiere un respaldo y restauración probados
([PostgreSQL](https://www.postgresql.org/docs/19/upgrading.html),
[Redis](https://redis.io/docs/latest/operate/oss_and_stack/install/upgrade/standalone/))
y una revisión separada de consistencia. No uses `down --volumes` con tus datos
de desarrollo.

El workflow `Local Docker Compose` comprueba el entorno moderno: versiones reales
del almacén de datos, instalación, salud, rutas HTTP, cola y sesión con datos efímeros y secretos sintéticos. No publica imágenes
ni realiza despliegues. Si prefieres PHP y Node locales, prepara primero la
configuración de desarrollo, las claves locales, PostgreSQL y Redis; después
`npm run dev` inicia ambos servidores desde la raíz sin recrear bases ni cargar
fixtures. La configuración de CI sigue siendo la referencia para pruebas con datos
desechables.

## Diagnóstico local de fuentes y colas

Para consultar metadatos de la instantánea térmica y las colas persistidas sin
contactar proveedores ni procesar mensajes, consulta el [diagnóstico de
ingesta](local-ingestion-diagnostics.md). Es una medición puntual, no una prueba
de disponibilidad del sistema ni de fuentes oficiales de incendios.

## Qué está y qué no está validado

Los workflows comprueban instalación limpia, migraciones, lint y análisis
estricto, pruebas reales PostGIS/Redis, frontend, navegador y escaneo de
imágenes locales. Las imágenes de `.github/ci` y `packages/ml-models` son
artefactos de calidad, no imágenes de despliegue. Los smoke tests utilizan
contenedores y datos efímeros y no llaman a proveedores externos. El Compose de desarrollo tiene su propia comprobación local; la guía histórica
no debe usarse como referencia operativa. No se acredita un entorno de producción,
VPS, cuenta real, envío de correo, OAuth externo, datos de incendio en vivo ni
un procedimiento de backup/restauración real.
