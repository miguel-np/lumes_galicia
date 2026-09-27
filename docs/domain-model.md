# Modelo de dominio

## Recipe

Agregado principal con id, slug, estado, autor, versión publicada, tiempos, rendimiento, dificultad, contenido localizado, imágenes y metadatos SEO.

## RecipeVersion

Permite editar sin destruir contenido publicado. Estados: draft, review, scheduled, published y archived.

## RecipeIngredient

```text
ingredient
quantity
unit
preparation
position
optional
```

No guardar "2 tomates maduros" como único dato estructurado.

## RecipeStep

Cada paso tiene orden, instrucciones y tiempos opcionales. Puede incluir temperatura e imagen para permitir un futuro modo cocina.

## Ingredient

Catálogo canónico relacionado con alérgenos, nutrientes, dietas, sinónimos y unidades compatibles.

## Localización

Separar la entidad canónica de su traducción mediante RecipeTranslation. Idiomas iniciales: es y gl. Inglés preparado para una fase posterior.

## Slugs

Cada cambio de slug publicado debe conservar una redirección persistente.

## Identificadores

Los identificadores públicos no deben ser secuenciales. Se recomienda UUID/ULID.

## Integridad

La base de datos debe impedir cantidades negativas, relaciones inexistentes, slugs duplicados donde no estén permitidos y posiciones incompatibles dentro del agregado.
