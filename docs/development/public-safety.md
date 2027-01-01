# Publicación de avisos y límites de información

Lume Galicia muestra avisos de ciudadanos publicados por la plataforma. Una
decisión de moderación interna no es una confirmación oficial, una indicación de
que un incendio sigue activo, ni una garantía de que una zona sea segura. La
severidad es la estimación del aviso, no el peligro operativo actual.

Los canales oficiales son el 085 para avisos de incendio forestal y el 112
para emergencias. Enviar un aviso a Lume Galicia no transmite el aviso a esos
servicios. La aplicación no debe animar a acercarse al fuego para fotografiarlo
ni emitir instrucciones propias de evacuación. Los enlaces telefónicos son
explícitos; no se inicia ninguna llamada automáticamente.

Referencias de la Xunta de Galicia:
- [ALume y aviso por el 085](https://mediorural.xunta.gal/es/temas/defensa-monte/alume).
- [Plan de emergencias por incendios forestales](https://ficheiros-web.xunta.gal/emerxencias/plans/PEIFOGA_CAS.pdf).
- [IRDI oficial en gallego](https://mediorural.xunta.gal/gl/temas/defensa-monte/irdi).

## Contratos públicos

- `GET /api/reports/statistics`: cuenta avisos publicados (no incendios
  activos) publicados en las últimas 24 horas, con límites temporales UTC, total
  y cuatro categorías de severidad. Un error o respuesta inválida se muestra
  como dato no disponible, nunca como cero.
- `GET /api/municipalities/risks`: temporalmente devuelve HTTP 503,
  `Cache-Control: no-store`, `status: "unavailable"`, `items: []` y
  `official_source` con el enlace al IRDI de la Xunta. El límite global de
  solicitudes sigue aplicándose (HTTP 429 cuando se supera). Se conserva la
  información local almacenada, pero **no se devuelve con apariencia de datos
  IRDI oficiales**. No se solicitan ni muestran rectángulos sintéticos en el
  mapa. La UI presenta un enlace al dato oficial.

La capa municipal solo debe reactivarse cuando exista una fuente autorizada
y verificable, límites municipales reales (los 313 municipios), fecha de
validez, identificación de la fuente y comportamiento explícito ante ausencia,
caducidad o indisponibilidad. El IRDI representa riesgo potencial, no
incendios activos. No se ha implementado una ingestión automática.

## Alcance de las mitigaciones

#104: estadísticas de avisos publicados. #17: mitigación temporal de la falsa
representación del IRDI; la ingestión oficial sigue pendiente. #56:
avisos de incertidumbre y canales oficiales en las vistas públicas de mapa,
inicio, detalle y envío, y sin animación de gravedad. El onboarding, las
notificaciones push y los indicadores de corroboración requieren evidencia y
trabajo adicional; no se consideran completados. La interfaz actual está en
gallego; no se afirma una validación de traducciones inexistentes.

Pruebas: contrato de HTTP 503 con estimaciones persistidas y base sin datos;
Playwright con avisos locales sintéticos, anchos de 320/375/1440, detalle y
fallo de red. Las pruebas no realizan llamadas al 085, 112 ni a los servicios
de la Xunta.

## Notificación por correo

Las plantillas de creación de cuenta y actualización de aviso mantienen los
mismos límites de seguridad que la UI: el servicio no sustituye al 085 ni al
112, un aviso no contacta con emergencias y no debe motivar a obtener fotos en
condiciones peligrosas. El correo distingue la moderación interna de una
confirmación oficial; un rechazo no significa seguridad y un estado no
reconocido no se presenta como rechazo. No se promete riesgo municipal en
vivo ni visibilidad pública sin acreditar su estado actual. Las pruebas
renderizan las plantillas Twig con datos ficticios; no envían correo.
