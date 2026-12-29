# Alcance y criterios de aceptación — Folium

> **Estado: borrador para validar.** Este documento organiza los requisitos actuales; no confirma que las funciones estén implementadas ni sustituye una decisión del responsable del producto.

## 1. Objetivo del producto

Folium busca apoyar la operación de una red de bibliotecas mediante un catálogo WEMI compartido, circulación de ejemplares y consulta de disponibilidad por sede. El sistema contempla una API Laravel y una SPA Vue.

La documentación existente describe el producto objetivo. Para saber qué está realmente entregado, hay que contrastar cada requisito con código, pruebas automatizadas y una demostración verificable.

## 2. Alcance candidato para la primera entrega

Se propone tomar los requisitos de prioridad **Alta** existentes como línea base candidata, sujeto a confirmación del responsable del producto:

| Capacidad | Requisitos relacionados | Resultado verificable |
| --- | --- | --- |
| Catálogo WEMI y ejemplares | RF1.1–RF1.4 | Crear y consultar obras, expresiones, manifestaciones y ejemplares; validar relaciones, sede obligatoria y código de barras único. |
| Préstamos, devoluciones y reservas | RF2.1, RF2.2, RF2.4, RF2.5 | Registrar operaciones permitidas, rechazar operaciones no elegibles, respetar el orden de llegada en reservas y repatriar devoluciones intersede. |
| Identidad y permisos | RF3.1–RF3.4 | Autenticar usuarios, permitir autorregistro público solo con rol `reader` (DNI y sucursal obligatorios) y aplicar permisos y restricciones de sede en cada operación protegida. |
| OPAC y disponibilidad | RF4.1, RF5.1 | Buscar obras y presentar disponibilidad correcta, desglosada por sede. |
| Transferencias entre sedes | RF5.2, RF5.3, RF5.6 | Solicitar y recibir transferencias; registrar el resultado de incidencias y notificar el efecto sobre reservas. |
| Formularios y catálogo de sedes | RF5.5, RF7.1–RF7.4 | Gestionar sedes según permisos y mostrar estados de validación y disponibilidad de forma comprensible. |
| Notificación de reservas | RF6.2 | Notificar la disponibilidad asignada por el canal configurado. |

### Fuera de la línea base candidata

Los requisitos de prioridad **Media** se proponen para una iteración posterior, salvo que el responsable del producto los eleve: filtros facetados y reindexación asíncrona (RF4.2–RF4.3), auditoría de transferencias (RF5.4), recomendaciones (RF6.1) y correo de respaldo (RF6.3).

No se deben dar por comprometidas funciones no descritas en los requisitos aprobados. Integraciones externas, aplicación móvil nativa, pagos/multas y migración de datos heredados no tienen alcance definido en la documentación actual.

## 3. Decisiones pendientes antes de cerrar alcance

Resolver y registrar estas decisiones en los requisitos y las historias afectadas:

1. **Política de circulación:** línea base confirmada para `RF2.1`/`RF2.2`/`RF2.5`/`US3-03` en `POST /api/v1/loans` y `POST /api/v1/loans/return`: duración por defecto de **14 días calendario**, límite de **5 préstamos activos**, multiplicador de suspensión por atraso **1:1** (configurables vía `backend/config/circulation.php`), identificación de lector por `borrower_identifier` (DNI único o correo electrónico), bloqueo por suspensión activa mediante `users.suspended_until`, devolución por `barcode` con sede receptora por defecto del bibliotecario (opcional para `admin`/`network_librarian`) y repatriación automática (`in_transit`) en devoluciones intersede. Pendiente por definir: límite de renovaciones (`RF2.3`) y tratamiento de festivos.
2. **Reservas:** línea base confirmada para `RF2.4`/`US3-02`/`CIR-03`/`RF6.2` (`GET/POST /api/v1/reservations`, `DELETE /api/v1/reservations/{id}`, `GET /api/v1/notifications`, `POST /api/v1/notifications/{id}/read`, `POST /api/v1/notifications/read-all`): cola de espera a nivel de **Obra (`work_id`)**, reservable únicamente cuando existen `0` ejemplares disponibles en la red, máximo **1 reserva activa por usuario/obra** y **5 reservas activas totales** (bloqueado para usuarios suspendidos), ventana de retención en mostrador de **48 horas** (`config/circulation.php`), asignación automática al solicitante elegible más antiguo al devolver un ejemplar en sede de origen (con salto automático de usuarios suspendidos), retiro exclusivo por el titular en `POST /api/v1/loans`, cascada de reasignación o liberación a `available` al cancelar una reserva `ready`, y notificaciones persistentes in-app (`user_notifications` + `DatabaseNotifier`).
3. **Transferencias:** línea base confirmada para `RF5.2`/`RF5.3`/`RF5.6` (`GET /api/v1/transfers`, `POST /api/v1/transfers`, `POST /api/v1/transfers/{id}/receive`, `POST /api/v1/transfers/{id}/mark-lost`): pueden iniciar solicitudes ILL `reader`, `librarian`, `network_librarian` y `admin`; la recepción en destino requiere `admin`, `network_librarian` o `librarian` de la sede destino con `shelf_location` opcional; la declaración de extravío en tránsito (`mark-lost`) está restringida a `admin` y `network_librarian` con motivo obligatorio (5–500 caracteres), transiciona atómicamente la transferencia a `failed` y el ejemplar a `lost`, registra `reported_by_user_id` y `resolved_at`, cancela reservas activas asociadas si existen, notifica a los usuarios afectados y despacha `ItemLostInTransitEvent`. Pendiente por definir: plazo logístico automático para alertar transferencias vencidas.
4. **Permisos y sedes:** línea base confirmada mediante Policies/Gates en `AppServiceProvider`: `admin` tiene acceso completo (incluyendo gestión de sedes y usuarios sin auto-eliminación/auto-degradación); `cataloger` opera exclusivamente catálogo WEMI (`Work`/`Expression`/`Manifestation`/`Item`); `network_librarian` opera circulación multi-sede, transferencias ILL, recepción y resolución de extravíos (`mark-lost`); `librarian` está estrictamente aislado a su `branch_id` para préstamos, devoluciones, transferencias y reservas; `reader` accede al OPAC público, sus propias reservas, notificaciones y solicitudes ILL.
5. **Autenticación y registro de lectores:** línea base confirmada en **Laravel Sanctum** (`auth:sanctum`) como único mecanismo de tokens Bearer revocables (`POST /api/v1/auth/login`, `POST /api/v1/auth/register`, `GET /api/v1/auth/me`, `POST /api/v1/auth/logout`). El autorregistro público (`RF3.4`) está protegido por `throttle:register`, exige `name`, `email` único, `dni` obligatorio y único, `branch_id` obligatorio y contraseña confirmada, y asigna invariablemente el rol `reader` en servidor. En la interfaz OPAC, las acciones de préstamo, reserva o traslado ILL sin sesión redirigen al modal de acceso en la pestaña de registro y reanudan la acción al completar la autenticación.
6. **Disponibilidad y búsqueda:** línea base confirmada para `RF4.1`/`RF5.1`/`RF7.4`/`RNF4.3`: solo los ejemplares con estado `available` suman a `availableCount` y aparecen en `branchAvailability`; los estados `loaned`, `reserved`, `in_transit` y `lost` no se muestran como disponibles, y las sedes con disponibilidad `0` se suprimen (`branchAvailability: []` cuando la disponibilidad consolidada en red es `0`). La búsqueda de `GET /api/v1/works?q=` pasa por `SearcherInterface` (`DatabaseSearcher` tolerante a erratas/acentos por defecto, o `MeilisearchSearcher` envuelto en `FallbackSearcher` con cabeceras observables `X-Search-Engine` y `X-Search-Fallback`).
7. **Rendimiento:** para RNF1.x y RNF4.2, definir dataset, entorno, carga, duración y fuente de medición antes de tratarlos como criterios de aceptación (`NFR-01` permanece fuera del cierre funcional V1).
8. **Eliminación de sedes y datos:** línea base confirmada como borrado físico protegido por integridad referencial: se rechaza con `422` eliminar sedes con ejemplares asignados (`RF5.5`) o eliminar expresiones/manifestaciones/ejemplares en circulación activa (`loaned`, `in_transit`, `reserved`).

## 4. Definition of Ready (DoR)

Una historia está lista para desarrollo cuando:

- Tiene un identificador, actor, necesidad y resultado de negocio.
- Está dentro del alcance acordado y enlaza RF/RNF y escenarios Gherkin relacionados.
- Sus términos, reglas y estados están definidos; no quedan decisiones que cambien el comportamiento esperado.
- Incluye criterios de aceptación observables, con al menos un flujo válido y los rechazos o límites relevantes.
- Se conocen permisos, validaciones, errores esperados y efectos secundarios (persistencia, eventos y notificaciones).
- Se identifican dependencias, datos de prueba, contratos API/UI y restricciones de privacidad aplicables.
- El equipo puede estimar y completar la historia sin dividir decisiones esenciales durante la implementación.

## 5. Definition of Done (DoD)

Una historia está terminada cuando:

- Cumple todos sus criterios de aceptación en el entorno acordado.
- Incluye pruebas automatizadas proporcionales al cambio: dominio/servicio, API o integración y UI cuando corresponda.
- Se cubren los casos negativos y de límites identificados en la historia; las pruebas pasan localmente y en CI.
- Se respetan permisos, aislamiento por sede, integridad de datos y atomicidad donde apliquen.
- Los contratos OpenAPI, requisitos, historias y guía de uso se actualizan si cambió el comportamiento.
- No quedan errores conocidos que bloqueen el flujo ni fallos silenciados; los errores esperados tienen respuesta observable.
- La revisión de código está aprobada y el cambio puede desplegarse siguiendo las instrucciones documentadas.
- Se adjunta evidencia verificable (resultado de pruebas o pasos de aceptación); no se marca como completo solo por existir código.

## 6. Casos de prueba

Los casos de aceptación y la estrategia de ejecución se mantienen en el documento independiente de [casos de prueba](test-cases.md). Son propuestas pendientes de vincular a pruebas automatizadas; su presencia en la documentación no implica que estén implementados.