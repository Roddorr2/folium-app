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

> **Nota:** No se registran métricas simuladas. Ejecutar `k6 run` contra un servidor activo (local Docker FrankenPHP o Railway) y completar los valores reales desde la salida de `k6`.

| Entorno | Fecha | Runtime / Hardware | VUs / Duración | `GET /works` p95 | `GET /works?q=Soledd` p95 | `GET /works/{id}` p95 | Error Rate `5xx` | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Local (Docker FrankenPHP) | *Pendiente* | *Pendiente* | `20 / 30s` | *Pendiente* | *Pendiente* | *Pendiente* | *Pendiente* | ⏳ Pendiente de ejecución |
| Railway Production | *Pendiente* | *Pendiente* | `20 / 30s` | *Pendiente* | *Pendiente* | *Pendiente* | *Pendiente* | ⏳ Pendiente de ejecución |
