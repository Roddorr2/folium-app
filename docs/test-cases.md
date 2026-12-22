# Casos de prueba — Folium

> **Estado: propuesta.** Estos casos definen cobertura de aceptación inicial; no implican que las pruebas automatizadas ya estén implementadas.

Los identificadores RF/US mantienen trazabilidad con los [requisitos funcionales](functional-requirements.md) y las [historias de usuario](user-stories.md). Registrar en el ticket o CI el estado de cada caso: pendiente, automatizado o manual.

## Casos de aceptación iniciales

| ID | Requisito | Tipo | Preparación y acción | Resultado esperado |
| --- | --- | --- | --- | --- |
| CAT-01 | RF1.1–RF1.2, US1-01 | API/integración | Crear una obra con varias expresiones, manifestaciones y ejemplares; buscarla en el OPAC. | Se presenta una obra agrupada, con sus ediciones relacionadas y sin duplicar la tarjeta por manifestación. *(Automatizado en `WemiCatalogControllerTest` y `WorkControllerTest`)* |
| CAT-02 | RF1.3–RF1.4, US2-02 | API/integración | Crear un ejemplar sin sede y luego dos ejemplares con el mismo código de barras. | Ambas entradas inválidas se rechazan; no queda persistido un ejemplar inválido ni se duplica el código. *(Automatizado en `WemiCatalogControllerTest` y `WorkWemiManagerModal.spec.ts`, incluyendo alta masiva secuencial de 10 unidades y bloqueo de borrado en circulación activa)* |
| AUTH-01 | RF3.1–RF3.3, US6-02 | API | Solicitar un endpoint protegido sin token y repetir con un rol sin permiso. | Se rechazan ambas solicitudes con el código de autorización esperado; no hay cambios de datos. *(Parcialmente automatizado en `LoanControllerTest`, `BranchControllerTest`, `AuthControllerTest`)* |
| AUTH-02 | RNF2.4 | API/integración | Operar como bibliotecario de una sede sobre un ejemplar perteneciente a otra. | El acceso se deniega o limita conforme a la matriz aprobada; no se filtran ni modifican datos de otra sede. *(Automatizado para préstamos en `LoanPolicyTest` y `LoanControllerTest`)* |
| CIR-01 | RF2.1–RF2.2, US3-01 | Dominio/API | Intentar prestar un ejemplar disponible y después uno ya prestado; repetir con un usuario suspendido. | El primer préstamo cambia el estado una sola vez; los casos no elegibles se rechazan sin mutaciones parciales. *(Automatizado en `CirculationServiceTest`, `LoanControllerTest` y `StaffPortalLoanForm.spec.ts`, incluyendo identificación por DNI/correo, límite de préstamos, concurrencia y contrato UI)* |
| CIR-02 | RF2.3 | Dominio/API | Renovar un préstamo con y sin reservas pendientes para la obra. | La renovación se permite solo en el caso permitido por la política aprobada. |
| CIR-03 | RF2.4, US3-02 | Dominio/integración | Poner varias reservas en cola y devolver un ejemplar. | Se asigna al solicitante elegible más antiguo exactamente una vez y se genera una notificación. *(Automatizado en `ReservationServiceTest`, `ReservationControllerTest` y `ReservationsManagementView.spec.ts`, incluyendo salto de usuarios suspendidos, notificación persistente in-app, retiro exclusivo del titular y cascada FIFO al cancelar)* |
| CIR-04 | RF2.5, US3-04 | Dominio/integración | Devolver en una sede distinta a la sede de origen del ejemplar. | El préstamo se cierra; el ejemplar no queda disponible en la sede receptora y se inicia su repatriación. *(Automatizado en `CirculationServiceTest`, `LoanReturnControllerTest` y `StaffPortalLoanForm.spec.ts`, incluyendo suspensión por atraso `US3-03` y rollback atómico)* |
| ILL-01 | RF5.2–RF5.3, US4-02–US4-03 | API/integración | Transferir un ejemplar y confirmar su recepción en destino. | El estado, sede y ubicación se actualizan de forma consistente; la recepción no puede aplicarse dos veces. *(Automatizado en `TransferServiceTest`, `TransferPolicyTest`, `TransferControllerTest` y `TransfersManagementView.spec.ts`, incluyendo recepción de repatriaciones `RF2.5`)* |
| ILL-02 | RF5.6, US4-04 | Dominio/integración | Declarar extraviado un ejemplar en tránsito con reserva asociada. | La transferencia queda fallida, el ejemplar queda perdido y la reserva se resuelve/notifica según la política acordada, sin estados contradictorios. *(Automatizado en `TransferServiceTest`, `TransferPolicyTest`, `TransferControllerTest` y `TransfersManagementView.spec.ts`, incluyendo RBAC `admin`/`network_librarian`, validación de motivo, idempotencia `409`, evento `ItemLostInTransitEvent` y rollback atómico)* |
| OPAC-01 | RF5.1, RF7.4, US4-01 | API/UI | Consultar una obra con inventario distribuido y otra sin ejemplares disponibles. | Los totales coinciden con los ejemplares elegibles; con disponibilidad cero se muestra el estado vacío definido, no conteos engañosos. |
| UI-01 | RF7.1–RF7.3, US6-01, US6-03 | UI | Enviar formularios vacíos o inválidos y recorrer catálogo en viewport móvil. | Se muestran errores inline sin validación emergente nativa; etiquetas y estados usan la terminología acordada y el layout es usable. *(Automatizado para formularios de circulación, sedes, usuarios, transferencias y catalogación en `StaffPortalLoanForm.spec.ts`, `BranchesManagementView.spec.ts`, `UsersManagementView.spec.ts` y `TransfersManagementView.spec.ts`)* |
| SRCH-01 | RF4.1, RNF4.3 | Integración | Buscar con errata y simular indisponibilidad del motor principal. | La búsqueda tolera erratas según el motor configurado; si se exige fallback, se usa el adaptador alternativo y el error queda observable. |
| NFR-01 | RNF1.x, RNF4.1–RNF4.2 | Rendimiento/aceptación | Ejecutar carga y medición con dataset, entorno y protocolo previamente acordados. | Se registran métricas reproducibles y se comparan con los umbrales aprobados; no se declara cumplimiento sin evidencia. |

## Estrategia y comandos de prueba

- **Backend:** pruebas de dominio/unidad y API/integración desde `backend`; ejecutar `composer test`.
- **Frontend:** pruebas de componentes y vistas desde `frontend`; ejecutar `npm test`.
- **Integración:** validar contratos API, persistencia, permisos y eventos con servicios de prueba configurados.
- **Aceptación manual:** seguir los pasos de los casos UI que no estén automatizados y registrar entorno, resultado y evidencia.
- **No regresión:** ejecutar ambas suites para cambios que crucen backend y frontend.
