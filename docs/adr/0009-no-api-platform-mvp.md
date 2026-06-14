# ADR 0009: Uso de controladores Symfony manuales en lugar de API Platform para el MVP

**Estado:** Aceptado

**Fecha:** 2025-01-15

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, Tech Leads, Backend Team

---

## Contexto

Lume Galicia expone una API REST que sirve datos al frontend Next.js y potencialmente a aplicaciones móviles en el futuro. Durante la fase de diseño del MVP, se evaluó si utilizar **API Platform** (framework de API para Symfony que genera automáticamente endpoints REST a partir de entidades Doctrine) o implementar controladores Symfony manuales.

API Platform ofrece generación automática de endpoints CRUD, documentación OpenAPI, paginación, filtros, serialización y soporte para GraphQL y JSON-LD. Sin embargo, introduce una capa de abstracción significativa y un modelo de desarrollo que puede no alinearse con las necesidades específicas del MVP de Lume Galicia.

## Decisión

**Implementaremos controladores Symfony manuales para todos los endpoints de la API durante el MVP. No adoptaremos API Platform en esta fase.**

Los controladores se implementarán siguiendo las convenciones de Symfony 7:
- Controladores finos que delegan la lógica de negocio en servicios
- Serialización mediante el componente Serializer de Symfony con grupos de serialización
- Validación mediante el componente Validator de Symfony
- Documentación OpenAPI manual (o generada a partir de atributos) en `docs/api/`

Esta decisión no descarta la adopción de API Platform en el futuro. Si la API crece más allá de 20 endpoints, se reevaluará la conveniencia de migrar a API Platform para reducir el código repetitivo y obtener documentación automática.

## Consecuencias

### Positivas

- **Menor complejidad inicial**: Los controladores manuales son más fáciles de entender y depurar para desarrolladores que conocen Symfony pero no API Platform. No hay que aprender un framework adicional.
- **Sin vendor lock-in**: No hay dependencia de un framework de API específico. Si en el futuro se decide cambiar de enfoque, la migración es más sencilla partiendo de controladores Symfony estándar.
- **Control total sobre los endpoints**: Cada endpoint se diseña exactamente según las necesidades del caso de uso, sin las restricciones que impone el modelo CRUD automático de API Platform.
- **Menos dependencias**: Se evita añadir `api-platform/api-platform` y sus dependencias transitivas al proyecto, reduciendo la superficie de mantenimiento y posibles conflictos de versiones.
- **Curva de aprendizaje reducida para el equipo**: Los desarrolladores solo necesitan conocer Symfony estándar, no un framework adicional.
- **Mejor adecuación a endpoints no CRUD**: Muchos endpoints de Lume Galicia (cálculo de riesgo, búsqueda geoespacial, agregaciones) no siguen un patrón CRUD simple y requerirían personalización significativa incluso con API Platform.

### Negativas

- **Más código boilerplate**: Cada endpoint requiere escribir manualmente el controlador, la validación, la serialización y el manejo de errores, mientras que API Platform genera gran parte de esto automáticamente.
- **Documentación OpenAPI manual**: La documentación de la API debe mantenerse manualmente en `docs/api/`, lo que puede desincronizarse del código si no hay disciplina.
- **Paginación manual**: Cada endpoint que devuelve colecciones debe implementar paginación manualmente, mientras que API Platform la proporciona automáticamente.
- **Filtros manuales**: Los filtros de búsqueda (por fecha, por estado, por municipio) deben implementarse manualmente en cada endpoint.
- **Posible refactorización futura**: Si la API crece significativamente (>20 endpoints), migrar a API Platform requeriría reescribir los controladores existentes.

### Mitigaciones

- Se establecerá una convención estricta para la estructura de controladores (inyección de dependencias, manejo de errores, formato de respuesta) para mantener consistencia.
- Se documentarán todos los endpoints en `docs/api/openapi.yaml` como parte de la definición de done de cada feature.
- Se creará un trait o servicio base para paginación que pueda reutilizarse en todos los controladores que devuelven colecciones.
- Se monitorizará el número de endpoints. Si se superan los 20, se abrirá un ADR para reevaluar la adopción de API Platform.

---

## Alternativas consideradas

### API Platform desde el inicio

Adoptar API Platform como framework de API desde la fase de MVP.

**Descartado por**: La complejidad adicional no se justifica para un MVP con menos de 15 endpoints previstos. API Platform tiene una curva de aprendizaje significativa y su modelo de desarrollo (basado en operaciones CRUD sobre entidades) no encaja bien con todos los casos de uso de Lume Galicia (cálculos geoespaciales, agregaciones, endpoints de health check). El coste de configuración y personalización de API Platform para estos casos no CRUD puede superar el beneficio de los endpoints CRUD automáticos.

### FOSRestBundle

Usar FOSRestBundle para simplificar la creación de controladores REST en Symfony.

**Descartado por**: FOSRestBundle ha perdido relevancia en Symfony 7 y gran parte de su funcionalidad (serialización, validación, manejo de respuestas) está ahora integrada en el núcleo de Symfony. Añadir FOSRestBundle introduciría una dependencia con un futuro incierto sin beneficios significativos sobre los controladores Symfony nativos.

### GraphQL (API Platform o webonyx/graphql-php)

Exponer una API GraphQL en lugar de REST.

**Descartado para el MVP por**: GraphQL añade complejidad tanto en el backend como en el frontend. Para un MVP con un conjunto limitado de casos de uso, REST es más simple de implementar, depurar y cachear. GraphQL podría reconsiderarse si la aplicación móvil futura necesita consultas flexibles con campos seleccionables.

---

## Referencias

- API Platform. ["Getting Started with API Platform"](https://api-platform.com/docs/distribution/)
- Symfony. ["Creating a REST API"](https://symfony.com/doc/current/controller.html#returning-json-response)
- Symfony Serializer. ["The Serializer Component"](https://symfony.com/doc/current/components/serializer.html)
- Symfony Validator. ["Validation"](https://symfony.com/doc/current/validation.html)
