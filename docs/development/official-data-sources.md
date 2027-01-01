# Producto informativo basado en datos oficiales verificables (#151, #176, #177)

Decisión de Miguel, 1 de enero de 2027: el núcleo de Lumes Galicia es
información actual e histórica de fuentes oficiales fiables, con análisis
propios transparentes y utilidad sin participación ciudadana. Los avisos
ciudadanos complementan, no sustituyen, la información de las autoridades.
Solo se presenta un incidente como confirmado cuando la autoridad documenta
su existencia. No se afirma verificación física por el proyecto. El satélite
observa anomalías térmicas; por sí solo no prueba incendio forestal.

## Catálogo de fuentes, evidencia y límites

| Fuente | Datos y cobertura | Verificación a 01/01/2027 |
|---|---|---|
| Xunta, [partes del Medio Rural](https://mediorural.xunta.gal/gl/recursos/novas/activo-un-incendio-forestal-no-concello-ourensan-de-manzaneda-parroquia-de-reigada) | Estado oficial, localidad, tiempo y superficie estimada cuando constan. La Xunta publica actualizaciones para determinados siniestros; no es un censo exhaustivo. | Documentación pública verificada; acceso local de muestra devolvió HTTP 503; no API estructurada exhaustiva acreditada. [Condiciones](https://mediorural.xunta.gal/es/aviso-legal), atribución y significado original. #176 |
| CCINIF/MITECO, [actuaciones diarias](https://www.miteco.gob.es/es/biodiversidad/temas/incendios-forestales/estadisticas-actuaciones.html) | [Provisional](https://www.miteco.gob.es/content/dam/miteco/es/biodiversidad/temas/incendios-forestales/ActuacionesMITECO-provisional.pdf) y [definitivo del día previo](https://www.miteco.gob.es/content/dam/miteco/es/biodiversidad/temas/incendios-forestales/ActuacionesMITECO-definitivo.pdf): solo siniestros donde actúan medios estatales. | Lectura real local: provisional 01/01/2027 09:30 y definitivo 31/12/2026 (actualizado 01/01 09:14), sin actuaciones estatales. No significan ausencia de incendios en Galicia ni acreditan cobertura exhaustiva. Extraer de forma determinista; revisión ante formato o filas ambiguos. #176 |
| IGE [3726](https://www.ige.gal/igebdt/taboa.jsp?COD=3726&idioma=es) y [238](https://www.ige.gal/igebdt/selector.jsp?API=true&COD=238&idioma=es) | Serie por distritos desde 2007; municipal 2001–2006. Número y superficie afectada, distintos niveles territoriales. | Contratos, [documentación API](https://www.ige.gal/web/mostrar_paxina.jsp?paxina=008004), lectura real local y persistencia/API aisladas verificadas para 2001–2025 (25 selecciones, 8574 filas). 2026 no acreditado; no producción ni programación. #177 |
| [EGIF/MITECO](https://www.miteco.gob.es/es/biodiversidad/temas/incendios-forestales/estadisticas-datos.html) | Partes consolidados de España desde 1968, exportación Excel/XML por cobertura; [avances](https://www.miteco.gob.es/es/biodiversidad/temas/incendios-forestales/estadisticas-avances.html) provisionales y revisables. | Fuente oficial y formatos declarados; verificar disponibilidad Galicia/periodo, no asumir detalle o serie completa; no mezclar avances con consolidados. #177 |
| NASA [FIRMS](https://firms.modaps.eosdis.nasa.gov/api/area) | Observaciones VIIRS, MODIS, tiempo, confianza y potencia radiativa; demora y cobertura dependientes del satélite. | Cliente NOAA-20 y persistencia de snapshots validados con fixtures; la capa del mapa y la ingesta real quedan pendientes. No garantizar minutos tras detección. #10 #12 |
| Copernicus [EFFIS](https://forest-fire.emergency.copernicus.eu/applications/data-and-services) | Capas de áreas quemadas, peligro meteorológico y productos satelitales; metodología/cobertura distinta del parte oficial. | WMS y [condiciones](https://forest-fire.emergency.copernicus.eu/about-effis/data-license) documentados; no incorporados. #18 #28 |
| Xunta [IRDI](https://mediorural.xunta.gal/gl/temas/defensa-monte/irdi) | Riesgo estimado oficial, no número de incendios. | Enlace oficial; no fuente estructurada reutilizable acreditada. Mantener capa no disponible. #17 |

IGE exige mostrar dentro de la aplicación el aviso de uso sin certificación
ni aprobación por el Instituto. Respetar sus [condiciones específicas de
API](https://www.ige.gal/web/mostrar_paxina.jsp?paxina=008004#), conservar los
valores/metadata/enlaces originales y no hacer peticiones repetidas desde
cada visitante. Su formato general JSON usa `variables` y `datos`, con
`DatoN` numérico y `DatoT` textual. Un dato vacío o suprimido no es cero.
Los análisis propios se muestran separados del dato de fuente y con fórmula,
periodo, unidad y origen; no se atribuyen al IGE ni modifican la presentación
oficial. Verificar condiciones vigentes antes de importar y publicar.

## Contrato de confianza para el diseño

- **Parte oficial de un incidente:** autoridad y URL, identificador cuando
  existe, fecha de publicación/actualización y de estado comunicado si se
  conocen, localidad/código con precisión geográfica (no inventar coordenada),
  estado explícito y superficie con su carácter provisional/final. Si no se
  puede vincular con certeza una nueva revisión al mismo incendio, no fusionar
  por proximidad o título; revisión humana. Preservar versiones y procedencia.
- **Observación térmica:** origen, sensor, adquisición, confianza y FRP, sin
  deducir incendio confirmado, estado operativo, causa o perímetro. Jamás
  contar observaciones como siniestros oficiales.
- **Estadística:** fuente/tabla, unidad, periodo, nivel territorial y versión.
  Mostrar los valores originales y distinguir dato provisional/consolidado,
  faltante o no aplicable. No sumar conjuntos superpuestos. Mantener los
  análisis propios deterministas y reproducibles.
- **Aviso ciudadano:** dato complementario moderado, publicación aproximada,
  separado de la confirmación oficial. Sin captura de contacto; no se presume
  anonimización de una foto. No hacer depender la información principal de
  que se reciba un aviso ni de una cuenta.

Los conectores deben almacenar instantáneas verificables, reconocer
indisponibilidad/caducidad, evitar SSRF y reintentos ilimitados, y no enviar
datos privados a proveedores. En la primera fase se prueban formatos con
fixtures locales; una lectura real de datos públicos oficiales debe quedar
claramente autorizada, acotada y separada de producción. No se activa
programación automática ni se publica contenido no acreditado. Si falta un
feed oficial completo, presentar cobertura parcial explícita, no prometer
vigilancia exhaustiva. La web debe facilitar 085/112 y no emitir órdenes
propias de emergencia.

La [lectura anual local del IGE](ige-official-year-reader.md) documenta las selecciones reales contrastadas y sus límites.
