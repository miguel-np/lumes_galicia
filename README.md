# Fartura

Plataforma profesional de recetas, gastronomía y cocina, construida con PHP y Symfony.

Fartura trata cada receta como contenido estructurado, versionable y reutilizable. La arquitectura está preparada para crecer desde una web editorial hasta una plataforma con cuentas, colecciones, listas de la compra, planificación y API.

> Estado: fundación arquitectónica. Este repositorio procede de un producto anterior (Lume Galicia). El código específico de incendios se retirará mediante las tareas de migración; no se mezclará con el dominio de Fartura.

## Objetivos

- Recetas estructuradas y versionadas.
- Web rápida, accesible y orientada a SEO.
- Backend Symfony modular.
- PostgreSQL como fuente de verdad.
- Redis para caché y coordinación.
- Symfony Messenger para trabajo asíncrono.
- Imágenes en object storage + CDN.
- Seguridad por diseño.
- CI obligatorio.
- Internacionalización preparada para español y gallego.

## Arquitectura objetivo

```text
                 CDN / caché
                     |
                Web Symfony
                     |
          +----------+----------+
          |                     |
     PostgreSQL                Redis
          |
     Messenger / workers
          |
   +------+------+------+
   |      |      |      |
  Media Search  Email  Jobs
```

El producto comienza como monolito modular. Los límites de dominio permiten separar componentes posteriormente si el volumen lo justifica.

## Dominios

- Recetas y versiones.
- Ingredientes y unidades.
- Taxonomía y etiquetas.
- Usuarios, roles y permisos.
- Editorial y publicación.
- Media.
- Búsqueda.
- Valoraciones y moderación.
- Colecciones y favoritos.
- Listas de la compra.
- SEO.
- Auditoría y observabilidad.

## Stack objetivo

| Capa | Tecnología |
|---|---|
| Backend | Symfony 7.4 LTS / PHP 8.3+ |
| Persistencia | PostgreSQL |
| ORM | Doctrine ORM |
| Caché | Redis |
| Asíncrono | Symfony Messenger |
| Web | Twig + Symfony UX |
| Imágenes | Object Storage + CDN |
| Tests | PHPUnit |
| Calidad | PHPStan + PHP-CS-Fixer |
| CI/CD | GitHub Actions |
| Contenedores | Docker |

## Principios

1. El dominio no depende de HTTP, Twig, Doctrine ni proveedores externos.
2. Los controladores son delgados.
3. Las operaciones importantes se expresan como casos de uso.
4. Los ingredientes son datos estructurados, no texto inseparable.
5. Las recetas publicadas son versionables.
6. Los slugs antiguos conservan redirecciones.
7. Los secretos nunca se almacenan en Git.
8. El contenido externo se valida, escapa y autoriza.
9. Las tareas pesadas se ejecutan de forma asíncrona.
10. Los cambios relevantes tienen pruebas y documentación.

## Documentación

- docs/vision.md
- docs/architecture.md
- docs/domain-model.md
- docs/security.md
- docs/development.md
- docs/roadmap.md

## Licencia

La licencia definitiva se establecerá antes de la primera versión pública.
