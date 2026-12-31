# Benchmark de Rendimiento — `NFR-01` (`RNF1.1`, `RNF1.2`, `RNF1.3`)

Este documento define el protocolo reproducible de pruebas de carga y latencia para validar los requisitos no funcionales de rendimiento de **Folium SIGB** definidos en [non-functional-requirements.md](non-functional-requirements.md) y trazados en [test-cases.md](test-cases.md).

## 1. Objetivos y Umbrales SLA

| Requisito | Endpoint / Escenario | Umbral | Criterio de Fallo |
| --- | --- | --- | --- |
| **RNF1.2** | `GET /api/v1/works` (Listado OPAC paginado) | `p95 < 1500 ms` | Supera 1500 ms en p95 |
| **RNF1.1** | `GET /api/v1/works?q=Soledd` (Búsqueda tolerante a erratas) | `p95 < 300 ms` | Supera 300 ms en p95 o falta cabecera `X-Search-Engine` |
| **RNF1.2** | `GET /api/v1/works/{id}` (Detalle WEMI completo) | `p95 < 1500 ms` | Supera 1500 ms en p95 |
| **RNF1.3** | Concurrencia y estabilidad | `0%` HTTP `5xx` | Cualquier respuesta `>= 500` o `< 1%` de fallos HTTP |

## 2. Dataset y Entorno de Prueba

- **Herramienta:** [k6](https://k6.io/) (`benchmarks/nfr-01-load-test.js`)
- **Dataset:** Base de datos inicializada con `php artisan migrate --seed` (obras, expresiones, manifestaciones, ejemplares multi-sede y usuarios de prueba).
- **Entorno objetivo:**
  - *Runtime de producción:* `dunglas/frankenphp:1-php8.3-alpine` (PHP 8.3 + `opcache`, concurrencia multi-hilo vía `frankenphp php-server`).
  - *Local Docker:* `docker compose up -d --build` → `http://localhost:8000/api/v1`
  - *Producción Railway:* `https://folium-api-production.up.railway.app/api/v1`
- **Parámetros por defecto:** `20` VUs concurrentes durante `30s` (`sleep(0.2)` entre iteraciones).

## 3. Comando Exacto para Reproducir

Contra entorno local (Docker / FrankenPHP):

```bash
k6 run -e BASE_URL=http://localhost:8000/api/v1 -e VUS=20 -e DURATION=30s --summary-export=benchmarks/results/nfr-01-local.json benchmarks/nfr-01-load-test.js
```

Contra entorno Railway (staging/producción):

```bash
k6 run -e BASE_URL=https://folium-api-production.up.railway.app/api/v1 -e VUS=20 -e DURATION=30s --summary-export=benchmarks/results/nfr-01-railway.json benchmarks/nfr-01-load-test.js
```

## 4. Tabla de Métricas Registradas

> Resultados reales obtenidos desde los archivos exportados por `k6` en `benchmarks/results/`.

| Entorno | Fecha | Archivo / VUs / Duración | `GET /works` p95 | `GET /works?q=Soledd` p95 | `GET /works/{id}` p95 | Error Rate `5xx` | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Local (Docker FrankenPHP) | 2026-12-30 | `nfr-01-local.json` (`20 VUs / 30s`, `916` reqs) | `1002.25 ms` (PASS) | `969.44 ms` (FAIL `> 300 ms`) | `889.92 ms` (PASS) | `0%` | ⚠️ Parcial (`RNF1.1` excedido en local) |
| Railway Production | 2026-12-30 | `nfr-01-prod.json` (`20 VUs / 30s`, `1909` reqs) | `296.90 ms` (PASS) | `298.90 ms` (PASS) | `295.73 ms` (PASS) | `0%` | ✅ Cumple umbrales `20 VUs` |

> **Observaciones:**
> - Ambas ejecuciones tuvieron `0%` de respuestas `5xx` y `0%` de `http_req_failed` (`checks` 100% exitosos).
> - **Diagnóstico local (`RNF1.1`):** Meilisearch está activo (`X-Search-Engine: meilisearch`, `X-Search-Fallback: false`) y responde en **`10.4 ms`** internamente; las peticiones secuenciales locales responden en `70–120 ms` (`/works?q=Soledd`), `71–74 ms` (`/works`) y `50 ms` (`/up`). La latencia de `~900–1000 ms` p95 bajo `20 VUs` afecta por igual a los tres endpoints y se atribuye a contención de CPU/port-forwarding en Docker Desktop (`4 vCPUs`), no al motor de búsqueda.
> - El umbral `RNF1.3` de `≥ 500` usuarios simultáneos aún no ha sido probado con `k6`; estas métricas corresponden al perfil base `NFR-01` de `20 VUs`.
