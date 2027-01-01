# Estado de reputación de la cuenta (#91, #147)

La reputación automática y atribución de avisos a cuentas están desactivadas
mientras no exista una relación fiable con el informante. El contrato
autenticado actual conserva los campos históricos de estadísticas por
compatibilidad y añade reputationActive=false; no se usan como puntuación
actual ni se modifican los datos existentes. El perfil muestra el estado
inactivo y oculta los contadores y porcentaje que podrían resultar engañosos.
El cliente no debe interpretar ausencia de la marca como activación.

No hay penalizaciones, cambios de rol, nuevas vinculaciones ni migraciones de
datos reales. Cualquier activación futura requiere una decisión de identidad,
privacidad, atribución y pruebas separada. La revisión local de 72 h no cambia
esta política.
