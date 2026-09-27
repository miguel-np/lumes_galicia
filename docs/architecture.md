# Arquitectura

## Decisión

Fartura utilizará inicialmente un monolito modular Symfony. La separación se hace por dominio y casos de uso, no por una colección global de Controllers, Services y Repositories.

## Flujo

```text
HTTP / CLI
   |
   v
UI
   |
   v
Application / Use Case
   |
   v
Domain
   |
   +---- Infrastructure ---- PostgreSQL
   |                       ---- Redis
   |                       ---- Object Storage
   |                       ---- Search
   |
   +---- Messenger -------- Workers
```

## Módulos

Recipe: recetas, versiones, pasos, ingredientes asociados y estado editorial.

Ingredient: catálogo normalizado, unidades, conversiones y atributos.

Taxonomy: categorías, etiquetas, cocina, dificultad, ocasión, temporada y dietas.

User: identidad, autenticación, roles, permisos, preferencias y privacidad.

Editorial: borradores, revisión, publicación, programación y auditoría.

Media: carga, validación, procesamiento, thumbnails y almacenamiento.

Search: contrato de búsqueda independiente del motor.

Review: valoraciones, comentarios, reportes y moderación.

Collection: favoritos y colecciones personales.

ShoppingList: conversión de ingredientes de recetas a listas de compra.

Seo: metadatos, canonical, sitemap, structured data y redirecciones.

## Base de datos

PostgreSQL es la fuente de verdad. Usar claves foráneas, constraints, índices explícitos, migraciones versionadas, transacciones y paginación.

## Caché

Redis para caché, locks, rate limiting cuando corresponda y datos efímeros. La base de datos sigue siendo la fuente de verdad.

## Asíncrono

Symfony Messenger para procesamiento de imágenes, indexación, emails, sitemaps y tareas costosas.

## Media

```text
Browser -> Symfony -> Object Storage -> CDN
                         |
                      Workers
                         |
                 WebP / AVIF / thumbnails
```

## Escalado

Optimizar consultas, cachear, ejecutar trabajos asíncronos, separar media, escalar horizontalmente y añadir réplicas solo cuando las métricas lo justifiquen. No introducir microservicios por anticipación.
