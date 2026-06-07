# ADR 0001: Registrar decisiones de arquitectura

**Estado:** Aceptado

**Fecha:** 2024-11-15

**Autores:** Equipo de Arquitectura Lume Galicia

**Stakeholders:** CTO, Tech Leads, Engineering Team

---

## Contexto

El proyecto Lume Galicia es una plataforma de monitorización de incendios forestales con una arquitectura compleja que involucra múltiples servicios, decisiones geoespaciales, pipelines de IA, requisitos RGPD, y transporte asíncrono de mensajes. Sin un registro formal de decisiones arquitectónicas, el equipo corre el riesgo de:

- Repetir debates ya resueltos sobre decisiones técnicas fundamentales
- Perder el contexto histórico de por qué se eligieron ciertas tecnologías o patrones
- Dificultar la incorporación de nuevos miembros del equipo que no conocen las motivaciones detrás de la arquitectura actual
- Tomar decisiones contradictorias que degraden la integridad arquitectónica con el tiempo
- No poder justificar decisiones ante auditorías técnicas o de cumplimiento normativo

El proyecto tiene una vida útil prevista de al menos 5 años y se espera que crezca en complejidad, funcionalidades y tamaño del equipo. Necesitamos un mecanismo para preservar el conocimiento arquitectónico.

## Decisión

Adoptaremos el formato de **Architecture Decision Records (ADR)** descrito por Michael Nygard en su artículo "Documenting Architecture Decisions" (2011).

Cada ADR tendrá la siguiente estructura:

1. **Título**: Un nombre descriptivo en formato `ADR NNNN: Título breve`
2. **Estado**: Uno de: `Propuesto`, `Aceptado`, `Obsoleto`, `Reemplazado por ADR-NNNN`
3. **Contexto**: Descripción de la situación actual, las fuerzas en juego y el problema que requiere decisión. Incluye factores técnicos, de negocio, regulatorios y de equipo.
4. **Decisión**: La decisión tomada, explicada en detalle suficiente para que un lector futuro entienda qué se decidió y por qué. Se utiliza voz activa: "Usaremos X para Y", "Implementaremos Z mediante W".
5. **Consecuencias**: El impacto de la decisión, tanto positivo como negativo. Incluye cambios necesarios en el sistema, nuevo trabajo requerido, riesgos introducidos, y beneficios obtenidos.
6. **Alternativas consideradas**: (cuando aplica) Un análisis de opciones alternativas descartadas, con las razones de su rechazo.

Los ADRs se almacenarán en el directorio `docs/adr/` dentro del repositorio principal del proyecto, con nombres de archivo que siguen el patrón `NNNN-titulo-en-kebab-case.md`.

Cada ADR que establezca un estándar o decisión arquitectónica de amplio alcance será aprobado mediante revisión por pares (mínimo 2 aprobadores del equipo core) antes de pasar a estado `Aceptado`.

Para los números de ADR usaremos un contador secuencial global, no por categoría. Un ADR puede ser marcado como `Reemplazado por ADR-NNNN` cuando una decisión posterior lo sustituya, pero nunca se eliminará del repositorio. Los ADRs obsoletos mantienen valor histórico.

## Consecuencias

### Positivas

- **Trazabilidad completa**: Cualquier miembro del equipo, presente o futuro, puede entender por qué el sistema está construido como está
- **Onboarding acelerado**: Los nuevos desarrolladores pueden leer los ADRs para comprender rápidamente las decisiones clave sin depender de la memoria institucional
- **Calidad de decisiones**: El formato obliga a documentar contexto y alternativas, lo que mejora el rigor del proceso de decisión
- **Cumplimiento normativo**: La trazabilidad de decisiones técnicas es un activo en auditorías de seguridad y RGPD
- **Prevención de deuda técnica**: Documentar las consecuencias negativas conocidas permite planificar su mitigación

### Negativas

- **Sobrecarga de documentación**: Requiere disciplina del equipo para mantener los ADRs actualizados y redactar nuevos cuando corresponda
- **Riesgo de ADRs desactualizados**: Si no se mantienen, pueden ser peores que no tener documentación (información obsoleta que induce a error)
- **Costo de tiempo**: Cada ADR requiere ~30-60 minutos de redacción y revisión, tiempo que no se dedica a implementación

### Mitigaciones

- El proceso de PR incluirá un checklist que pregunte si la decisión requiere un ADR nuevo o actualización de uno existente
- En las retrospectivas trimestrales se revisará el estado del registro de ADRs
- Los ADRs se versionan junto con el código, por lo que siempre están sincronizados con el estado del repositorio en cada commit

---

## Referencias

- Nygard, M. (2011). ["Documenting Architecture Decisions"](https://cognitect.com/blog/2011/11/15/documenting-architecture-decisions)
- ADR GitHub Organization. ["Architecture Decision Records"](https://adr.github.io/)
- Kruchten, P. (2004). "An Ontology of Architectural Design Decisions in Software Intensive Systems"
