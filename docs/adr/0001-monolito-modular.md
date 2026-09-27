# ADR-0001: Monolito modular como arquitectura inicial

## Estado

Aceptado

## Contexto

Fartura necesita crecer en funcionalidades y tráfico sin asumir desde el inicio el coste operativo de múltiples servicios.

## Decisión

Se utilizará un monolito modular Symfony. Los módulos se separarán por límites de dominio y casos de uso. Las integraciones externas estarán detrás de interfaces y adaptadores.

## Consecuencias

### Positivas

- Menor complejidad operativa.
- Transacciones simples entre dominios relacionados.
- Despliegue sencillo.
- Evolución progresiva.
- Posibilidad de extraer componentes posteriormente.

### Negativas

- Requiere disciplina de dependencias entre módulos.
- Un despliegue contiene varios dominios.
- Será necesario medir antes de extraer servicios.

## Criterio para extraer un servicio

Solo se considerará cuando exista una necesidad demostrable de escalado independiente, aislamiento de fallos, ownership o ciclo de despliegue distinto.
