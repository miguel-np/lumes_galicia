# Desarrollo

## Requisitos

- PHP 8.3+
- Composer 2
- Docker
- PostgreSQL
- Redis

## Backend

```bash
cd apps/api
composer install
php bin/console about
php bin/phpunit
vendor/bin/phpstan analyse
vendor/bin/php-cs-fixer fix --dry-run --diff
```

## Base de datos

Los cambios de esquema se expresan mediante migraciones y deben poder ejecutarse desde cero. Nunca editar producción manualmente.

## Entornos

- dev: desarrollo local;
- test: pruebas automatizadas;
- staging: validación previa;
- prod: artefactos construidos por CI/CD.

## Variables

Mantener .env.example actualizado. Los secretos se inyectan por entorno.

## Pull Requests

Una PR debe indicar problema, solución, impacto, migraciones, seguridad, tests y posibles efectos en SEO y accesibilidad.

## CI

Validar Composer, dependencias vulnerables, PHP-CS-Fixer, PHPStan, PHPUnit, migraciones y linters. El frontend existente debe seguir validándose hasta completar su retirada o sustitución.

## Rendimiento

Medir antes de optimizar. Vigilar N+1, consultas lentas, ratio de caché, latencia p95/p99, tamaño de imágenes y backlog de Messenger.
