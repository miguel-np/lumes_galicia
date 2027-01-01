# Cuarentena de fotografías y puntuaciones no verificadas (#52, #56, #54)

La versión anterior ejecutaba una solicitud AWS Rekognition desde la
anonimización de cada fotografía, incluso sin una decisión de privacidad
explícita ni una configuración de autenticación utilizable. Un servidor
remoto podía recibir los bytes privados aunque finalmente rechazara la
solicitud. El procesamiento local de pixelado tampoco acreditaba la eliminación
de caras, matrículas, texto u otro contenido identificable.

El flujo actual mantiene el original únicamente en almacenamiento privado
para la revisión autorizada. El servicio de anonimización no tiene cliente
HTTP ni genera un derivado público. Devuelve `safe: false`, derivado vacío,
detección de caras y contenido desconocidas (`null`). El controlador exige
un resultado explícitamente seguro, ausencia de contenido explícito
acreditada y un derivado no vacío antes de publicar alguna imagen. A falta
de estas pruebas el aviso puede ser revisado y, si procede, publicado **sin
fotografía**; no se elimina el original privado. No se convierte una imagen
pixelada o una imagen original en un derivado supuestamente anonimizado.

La puntuación anterior llamaba «modelo local» a una heurística de color de
píxeles. Una imagen uniforme podía producir 0,80 de confianza de contenido
«unrelated» y una imagen naranja o gris una alta confianza de fuego/humo.
Se retira esa inferencia. Las anotaciones de proveedores externos (que no
están habilitados por defecto) pueden ser evidencia auxiliar, pero no se
promedian como una probabilidad de incendio sin calibración. El score
combinado sigue siendo desconocido y la decisión `not_assessed` o
`manual_review`. El worker real consume el trabajo y conserva la revisión
pendiente; no publica ni rechaza automáticamente. Una reevaluación sin
score tampoco modifica un aviso histórico.

Esto es una mitigación **con bloqueo por defecto**, no una anonimización
certificada ni un modelo de detección de incendios validado. La publicación
de fotografías requiere tratamiento local comprobado sobre datos sintéticos
y etiquetados con criterios de privacidad (caras, matrículas, texto y
metadatos), política de revisión y derechos de imagen. Antes de habilitar
cualquier transferencia a un proveedor externo hay que aprobar la política
de tratamiento y autenticar la integración. No se han utilizado imágenes
ni servicios reales para estas pruebas. La calibración de una IA real requiere
pesos/modelo verificados y datos de evaluación; no se descargan ni utilizan
por defecto. Los scores y fotografías históricos no se han modificado.
