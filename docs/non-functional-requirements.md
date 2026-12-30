# Requisitos No Funcionales — Folium SIGB

Este documento especifica los requisitos no funcionales (RNF) de **Folium SIGB** organizados según las características de calidad de **ISO/IEC 25010**, conservando la trazabilidad con los identificadores existentes (`RNF1.1`–`RNF4.3`) y registrando su estado real frente al código y la evidencia disponible.

> **Convención de estados:**
> - **Implementado:** presente en código y respaldado por configuración o pruebas automatizadas.
> - **Parcial:** base técnica implementada, pero falta algún componente, optimización o evidencia cuantitativa.
> - **Planificado:** definido en la arquitectura o hoja de ruta, aún por implementar o ejecutar.
>
> **Relación con otros documentos:**
> - Controles de seguridad y mapeo Anexo A → [iso-27001-security-controls.md](iso-27001-security-controls.md)
> - Matriz de verificación (funcional y no funcional) → [test-cases.md](test-cases.md)
> - Evidencia reproducible de carga (`k6`) → [performance-benchmark.md](performance-benchmark.md)

---

## 1. Eficiencia de Desempeño *(ISO/IEC 25010 — Performance Efficiency)*

| ID | Categoría | Métrica / Objetivo | Descripción | Estado | Evidencia / Ubicación |
| --- | --- | --- | --- | --- | --- |
| RNF1.1 | Latencia de búsqueda | `< 300 ms` (p95) | Búsqueda abstraída tras `SearcherInterface` ejecutada en Meilisearch (`GET /api/v1/works?q=`). | **Parcial** | Producción Railway: `298.90 ms` p95 ✅; Local Docker: `969.44 ms` p95 ❌ ([performance-benchmark.md](performance-benchmark.md), `benchmarks/results/`). |
| RNF1.2 | Latencia de catálogo relacional | `< 1.5 s` (p95) | Consultas WEMI optimizadas vía Repositorios con Eager Loading (`GET /api/v1/works` y `/works/{id}`). | **Implementado** | Producción: `296.90 ms` / `295.73 ms` p95; Local: `1002.25 ms` / `889.92 ms` p95 ([performance-benchmark.md](performance-benchmark.md)). |
| RNF1.3 | Concurrencia de usuarios | `≥ 500` simultáneos | Runtime concurrente (FrankenPHP + Octane) y caché de objetos de dominio con invalidación granular. | **Parcial** | Runtime `octane:frankenphp` en [backend/Dockerfile](../backend/Dockerfile). Falta implementar caché de dominio (`Cache::`) y ejecutar pruebas `k6` por encima de `20 VUs`. |
| RNF1.4 | Throughput de notificaciones | `≥ 100` eventos/seg | Procesamiento no bloqueante usando `NotifierInterface` asíncrono sobre colas. | **Planificado** | Actualmente `DatabaseNotifier` persiste de forma síncrona; `WebSocketNotifier` y `EmailNotifier` son stubs sin colas (`ShouldQueue`) ni benchmark. |

---

## 2. Mantenibilidad y Portabilidad *(ISO/IEC 25010 — Maintainability & Portability)*

| ID | Categoría | Métrica / Objetivo | Descripción | Estado | Evidencia / Ubicación |
| --- | --- | --- | --- | --- | --- |
| RNF2.1 | Technology-Agnostic Core | 100% independencia de framework | Dominio puro PHP sin importaciones directas de Eloquent o Laravel. | **Parcial** | Contratos, DTOs, eventos, excepciones y servicios principales limpios. **Excepción conocida:** `backend/app/Domain/Services/BarcodeGenerator.php` importa `App\Models\Item` y `Illuminate\Support\Facades\DB`. |
| RNF2.2 | Inversión de Dependencias | 0 instanciaciones directas en servicios | Todo servicio inyecta sus dependencias mediante interfaces en constructor. | **Implementado** | Bindings centralizados en `backend/app/Providers/AppServiceProvider.php`. |
| RNF2.5 | Calidad de código y SAST (SonarQube) | Quality Gate aprobado (sin bugs/vulnerabilidades críticas) | Análisis estático de mantenibilidad (deuda técnica, duplicación, complejidad) y cobertura (`clover.xml` + `lcov.info`). | **Parcial** | Stack y configuración listos en `docker-compose.sonar.yml` y `sonar-project.properties`; falta registrar la ejecución del Quality Gate en CI o reporte adjunto (`QA-01`). |
| RNF2.6 | Integración continua y estilo | 100% checks verdes en `develop`/`main` | Pipeline automatizado con paridad OpenAPI (`docs/api.yaml === backend/public/api.yaml`), `laravel/pint --test`, Pest, Vitest y build Vite. | **Implementado** | `.github/workflows/ci.yml`. |
| RNF2.7 | Testabilidad automatizada (E2E) | Flujos críticos cubiertos en navegador real | Pruebas End-to-End con **Playwright** sobre los flujos principales (autenticación, OPAC, préstamos, devoluciones, reservas e ILL). | **Planificado** | Trazado en `E2E-01` dentro de [test-cases.md](test-cases.md); pendiente de configuración y suite inicial. |
| RNF2.8 | Portabilidad y runtime endurecido | Despliegue reproducible en contenedores | Runtime productivo `dunglas/frankenphp:1-php8.3-alpine` con PHP 8.3, `opcache` (JIT), `HEALTHCHECK` en `/up` y `docker-compose.yml` multi-servicio (MySQL + Meilisearch + Backend + Frontend). | **Implementado** | `backend/Dockerfile`, `docker-compose.yml`. |

---

## 3. Seguridad *(ISO/IEC 25010 — Security / ISO 27001)*

| ID | Categoría | Métrica / Objetivo | Descripción | Estado | Evidencia / Ubicación |
| --- | --- | --- | --- | --- | --- |
| RNF2.3 | Protección de datos y Auth | 0 vulnerabilidades de inyección / auth rota | Validación mediante Form Requests, autenticación Bearer con Laravel Sanctum (`auth:sanctum`) y autorización vía Policies/Gates. | **Implementado** | `backend/routes/api.php`, `backend/app/Policies/`, `backend/tests/Feature/SecurityHardeningTest.php`. |
| RNF2.4 | Aislamiento entre sedes | Aislamiento estricto por rol y `branch_id` | Operaciones de `librarian` restringidas a la sede asociada al usuario autenticado. | **Implementado** | `LoanPolicy`, `TransferPolicy`, `ReservationPolicy` y pruebas `AUTH-02`. |
| RNF3.4 | Cabeceras HTTP defensivas y rate limiting | 100% respuestas API protegidas | Middleware global `ApiSecurityHeaders` (`nosniff`, `DENY`, `no-referrer`, `Permissions-Policy`, `no-store` en `/auth/*`) y límites de tasa `throttle:login` / `throttle:register` (5 req/min). | **Implementado** | `backend/app/Http/Middleware/ApiSecurityHeaders.php`, `AppServiceProvider.php`, [iso-27001-security-controls.md](iso-27001-security-controls.md). |
| RNF3.5 | Pruebas dinámicas de seguridad (DAST) | 0 hallazgos altos/críticos en OWASP ZAP | Escaneo Baseline y Active sobre `/api/v1` y SPA importando `docs/api.yaml` contra OWASP Top 10. | **Planificado** | Documentado en [iso-27001-security-controls.md](iso-27001-security-controls.md) y trazado como `SEC-01` en [test-cases.md](test-cases.md). |
| RNF3.6 | Higiene de secretos en pruebas API | 0 credenciales codificadas en Git | Colección **Bruno** offline-first con `vars:secret` y `--env-var` en tiempo de ejecución. | **Implementado** | `bruno/`, `bruno/README.md`, ISO 27001 A.8.12. |

---

## 4. Compatibilidad y Fiabilidad *(ISO/IEC 25010 — Compatibility & Reliability)*

| ID | Categoría | Métrica / Objetivo | Descripción | Estado | Evidencia / Ubicación |
| --- | --- | --- | --- | --- | --- |
| RNF3.1 | Asincronía desacoplada | Event-driven notifications | Los eventos de dominio (`ItemLostInTransitEvent`, `ReservationAssignedEvent`) disparan Listeners sin bloquear las respuestas HTTP. | **Parcial** | Eventos despachados vía `eventDispatcher` inyectado; las notificaciones in-app se persisten síncronamente con `DatabaseNotifier` (pendiente migración a Listeners en cola). |
| RNF3.2 | Arquitectura API-First | JSON REST OpenAPI 3.1 + WebSockets | Contrato estandarizado reutilizable por la SPA Vue.js o una futura App Móvil. | **Parcial** | REST JSON v1 + OpenAPI 3.1 (`docs/api.yaml`) implementados y validados en CI. **WebSockets** pendientes (`WebSocketNotifier` es stub). |
| RNF3.3 | Tolerancia a fallos en transferencias | Transacciones atómicas | Toda transferencia finaliza o revierte atómicamente el estado del ejemplar evitando condiciones de carrera. | **Implementado** | `DB::transaction`, `lockForUpdate()` y transiciones condicionales en `EloquentTransferRepository.php`. |
| RNF4.2 | Disponibilidad de servicio | `≥ 99.5%` uptime mensual | Servicios desacoplados en Docker con `HEALTHCHECK` y `restart: unless-stopped`. | **Parcial** | Infraestructura y healthcheck `/up` listos; sin monitoreo externo ni registro histórico de SLA. |
| RNF4.3 | Degradación controlada | Fallback de adaptadores | Si `MeilisearchSearcher` no responde, `FallbackSearcher` conmuta a `DatabaseSearcher` exponiendo `X-Search-Engine` y `X-Search-Fallback`. | **Implementado** | `FallbackSearcher.php`, `SearchAndOpacAvailabilityTest.php` (`SRCH-01`). |

---

## 5. Usabilidad *(ISO/IEC 25010 — Interaction Capability / Usability)*

| ID | Categoría | Métrica / Objetivo | Descripción | Estado | Evidencia / Ubicación |
| --- | --- | --- | --- | --- | --- |
| RNF4.1 | UI responsiva y móvil | 100% usable desde `360px` | Frontend Vue 3 + Tailwind CSS adaptable a móvil y escritorio, con validación inline y atajo `Ctrl/Cmd+K`. | **Implementado** | Vistas y componentes en `frontend/src/`; validación visual/responsiva formalmente reforzable con Playwright (`E2E-01`). |

---

## 6. Resumen de Pendientes Prioritarios

1. **RNF2.1:** desacoplar `BarcodeGenerator.php` de `DB`/`Item` mediante una interfaz de repositorio.
2. **RNF1.1 (local):** diagnosticar por qué la búsqueda local en Docker alcanza `969.44 ms` p95 frente a `298.90 ms` en Railway.
3. **RNF2.5:** ejecutar y documentar el primer reporte de Quality Gate de **SonarQube** con `clover.xml` y `lcov.info`.
4. **RNF2.7:** configurar **Playwright** y automatizar los flujos críticos E2E (`E2E-01`).
5. **RNF3.5:** ejecutar escaneo Baseline/Active con **OWASP ZAP** (`SEC-01`) y registrar resultados.
6. **RNF1.3 / RNF1.4 / RNF3.1 / RNF3.2:** evaluar caché de dominio, prueba `k6` de mayor concurrencia, colas asíncronas (`ShouldQueue`) y WebSockets reales para fases posteriores.
