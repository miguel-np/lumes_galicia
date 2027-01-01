# Migración de Tailwind CSS 3.4 a 4.3

Tailwind 4 requiere navegadores modernos según su [guía de compatibilidad](https://tailwindcss.com/docs/compatibility): Chrome 111+, Safari 16.4+ y Firefox 128+. Dado que todavía no existe un entorno de producción, el proyecto adopta este mínimo moderno; no se certifica el funcionamiento en navegadores anteriores. Se mantienen los requisitos de accesibilidad y visualización responsive.

La migración utiliza el plugin PostCSS oficial de Tailwind 4, importación CSS y tokens de diseño explícitos, conservando los colores semánticos existentes y los estilos creados dinámicamente por Leaflet. La instalación sigue realizándose desde la raíz y con el archivo de bloqueo. Se elimina Autoprefixer directo porque el nuevo plugin gestiona la transformación de CSS.

Validación aislada con Node 26 y Chromium: instalación limpia, auditoría de npm sin avisos, lint y tipos, 76 pruebas unitarias, 33 pruebas E2E y una revisión visual adicional con anchos de 280, 320, 375, 768 y 1440 px, formularios, enfoque de teclado y cartografía indisponible. No se presupone compatibilidad de Safari/Firefox a partir de Chromium. Las pruebas no contactan fuentes de incidentes ni servicios de producción. El mínimo soportado no equivale a certificar todos los navegadores modernos; se ampliará la validación real de Safari y Firefox antes de publicación.
