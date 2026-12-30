# Controles de Seguridad ISO/IEC 27001:2022 — Folium SIGB

Este documento mapea los controles técnicos y operativos implementados en el repositorio **Folium SIGB** contra el Anexo A de **ISO/IEC 27001:2022**.

## Matriz de Controles Implementados

| Control ISO 27001 | Descripción del Control | Implementación en Folium SIGB | Evidencia / Ubicación |
| --- | --- | --- | --- |
| **A.8.12** Data leakage prevention | Prevenir fuga de secretos, credenciales y tokens en herramientas de terceros o repositorios Git. | Colección **Bruno** offline-first y versionada en Git sin sincronización obligatoria en la nube ni credenciales/tokens codificados en archivos `.bru` (uso de `vars:secret` y `--env-var` en tiempo de ejecución). | `bruno/`, `bruno/environments/*.bru`, `bruno/README.md` |
| **A.8.25** Secure development life cycle | Integrar verificaciones automatizadas de calidad, estilo y contrato API en cada integración de código. | Pipeline CI de **GitHub Actions** ejecutado en `push` y `pull_request` hacia `develop` y `main`: validación semántica y de paridad OpenAPI (`docs/api.yaml` === `backend/public/api.yaml`), `laravel/pint --test` y build productivo SPA. | `.github/workflows/ci.yml` |
| **A.8.29** Security testing in development and acceptance | Ejecutar pruebas automatizadas funcionales, RBAC y de seguridad antes de aceptar cambios. | Suite **Pest** (backend, incluyendo pruebas `401`/`403` RBAC y `ApiSecurityHeaders`), **Vitest** (frontend) ejecutadas en CI, aserciones de seguridad en la colección Bruno (`07-Search-Security`), análisis estático **SonarQube** (SAST / security hotspots y cobertura), pruebas dinámicas (**DAST**) planificadas con **OWASP ZAP** y pruebas **E2E** planificadas con **Playwright**. | `.github/workflows/ci.yml`, `sonar-project.properties`, `docker-compose.sonar.yml`, `bruno/07-Search-Security/`, `backend/tests/`, sección OWASP ZAP abajo |
| **A.8.9** Configuration management | Estandarizar y endurecer la configuración del runtime productivo evitando servidores de desarrollo. | Migración del runtime backend de `php artisan serve` (single-threaded) a **FrankenPHP** (`dunglas/frankenphp:1-php8.3-alpine`, PHP 8.3 + `opcache`), con `package:discover` en build, permisos mínimos en `storage/` y `bootstrap/cache/`, `trustProxies(at: '*')` y `HEALTHCHECK` en `GET /up`. | `backend/Dockerfile`, `backend/bootstrap/app.php` |
| **A.8.20** Networks security | Proteger respuestas HTTP con cabeceras defensivas y controlar el acceso entre orígenes. | Middleware global `ApiSecurityHeaders` (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, `Cache-Control: no-store, private` en `/api/v1/auth/*`) y límites de tasa (`throttle:login`, `throttle:register` a 5 req/min). | `backend/app/Http/Middleware/ApiSecurityHeaders.php`, `backend/app/Providers/AppServiceProvider.php`, `backend/routes/api.php` |
| **A.8.6** Capacity management | Monitorear rendimiento y capacidad con pruebas reproducibles antes de cambios mayores. | Suite de carga reproducible con `k6` (`NFR-01`) validando `RNF1.1`, `RNF1.2`, `RNF1.3` y tasa `0%` de errores `5xx`. | `benchmarks/nfr-01-load-test.js`, `docs/performance-benchmark.md` |

## Pruebas de Seguridad Dinámica Planificadas (DAST — OWASP ZAP)

Para complementar las pruebas automatizadas de unidad, integración y RBAC, se utilizará **OWASP ZAP (Zed Attack Proxy)** para ejecutar pruebas dinámicas de seguridad (**DAST**) contra los entornos de pruebas y producción de **Folium SIGB**, incluyendo:

- **Escaneo base (Baseline Scan)** sobre la API REST (`/api/v1`) y el frontend OPAC para detectar cabeceras faltantes, configuraciones inseguras y exposiciones accidentales.
- **Escaneo activo (Active Scan)** enfocado en vulnerabilidades del **OWASP Top 10** (inyección SQL, XSS, fallos de autenticación/autorización y control de acceso roto).
- **Validación del contrato OpenAPI** importando `docs/api.yaml` en OWASP ZAP para cubrir todos los endpoints autenticados y públicos.

## Referencias

- [Requisitos No Funcionales](non-functional-requirements.md)
- [Casos de Prueba](test-cases.md)
- [Protocolo de Benchmark de Rendimiento](performance-benchmark.md)
