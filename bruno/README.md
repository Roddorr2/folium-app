# Colección Bruno API — Folium SIGB

Colección **offline-first** y versionada en Git (ISO 27001 A.8.12 — cero credenciales o tokens codificados en archivos `.bru`).

## Entornos

- `Local` (`http://localhost:8000/api/v1`)
- `Railway Production` (`https://folium-api-production.up.railway.app/api/v1`)

## Uso con Bruno CLI

Instalar/ejecutar con `npx @usebruno/cli run` suministrando la contraseña de prueba en tiempo de ejecución (nunca en Git):

```powershell
npx @usebruno/cli run --env Local --env-var authPassword=$env:FOLIUM_DEMO_PASSWORD
```

Para ejecutar solo una carpeta (ejemplo: búsqueda y seguridad):

```powershell
npx @usebruno/cli run 07-Search-Security --env Local
```

## Estructura

- `01-Auth` — Login para los 5 roles (`admin`, `cataloger`, `librarian`, `network_librarian`, `reader`) con guardado automático de `{{authToken}}`, registro, `/auth/me` y `/auth/logout`.
- `02-Catalog-WEMI` — OPAC listado/detalle, idiomas y CRUD jerárquico Work → Expression → Manifestation → Item (individual y lote).
- `03-Circulation` — Emisión y devolución de préstamos.
- `04-Reservations-Notifications` — Reservas y notificaciones in-app.
- `05-Transfers-ILL` — Listado, inicio, recepción y reporte de extravío ILL.
- `06-Admin-Branches-Users` — CRUD de sedes, roles y usuarios.
- `07-Search-Security` — Búsqueda tolerante a erratas (`X-Search-Engine`), cabeceras de seguridad, verificación `401` sin token y `403` RBAC.
