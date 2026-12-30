# 📚 Documentación del Sistema — Folium

Bienvenido al centro de documentación de **Folium**, Sistema Integrado de Gestión Bibliotecaria Red Multi-Sede basado en Clean Architecture y el Modelo IFLA LRM / FRBR (WEMI).

---

## 🗺️ Índice de Especificaciones y Requisitos

| Documento | Descripción |
| --- | --- |
| 🏗️ [Arquitectura del Sistema](file:///d:/folium-app/docs/architecture.md) | Patrón Clean/Hexagonal, diagrama ER, contratos de dominio, patrones de diseño y diagramas de secuencia. |
| 📜 [Contrato OpenAPI 3.1 (Scalar)](file:///d:/folium-app/docs/api.yaml) | Especificación OpenAPI 3.1 de todos los endpoints REST v1, servida interactivamente con Scalar en `/api/docs`. |
| 📋 [Requisitos Funcionales](file:///d:/folium-app/docs/functional-requirements.md) | Catálogo WEMI, Circulación, Autenticación, Búsqueda, Red Multi-Sede y Recomendaciones. |
| ⚡ [Requisitos No Funcionales](file:///d:/folium-app/docs/non-functional-requirements.md) | Requisitos de calidad según **ISO/IEC 25010** con estado y evidencia (rendimiento, mantenibilidad, seguridad, fiabilidad, portabilidad y usabilidad). |
| 🔒 [Controles ISO/IEC 27001](file:///d:/folium-app/docs/iso-27001-security-controls.md) | Mapeo de controles de seguridad (SonarQube, OWASP ZAP, cabeceras HTTP, rate limiting, Bruno, FrankenPHP). |
| 📈 [Benchmark de Rendimiento](file:///d:/folium-app/docs/performance-benchmark.md) | Protocolo reproducible y métricas registradas con `k6` (`NFR-01`). |
| 📖 [Historias de Usuario](file:///d:/folium-app/docs/user-stories.md) | Historias redactadas en sintaxis Gherkin (Given-When-Then) organizadas en 6 épicas. |
| ✅ [Alcance y criterios de aceptación](scope-and-acceptance.md) | Alcance candidato, decisiones pendientes y criterios DoR/DoD. |
| 🧪 [Casos de prueba](test-cases.md) | Casos de aceptación propuestos y estrategia de ejecución trazables a requisitos e historias. |

---

## 🏛️ Resumen de la Arquitectura de Dominio

```
backend/app/
├── Domain/                      <-- Core agnóstico del framework
│   ├── Contracts/               <-- Interfaces puras (Searcher, Notifier, TransferStrategy, Repositories)
│   ├── Models/                  <-- Entidades de dominio y Value Objects
│   ├── Services/                <-- Lógica de negocio (Circulation, Transfer, Recommendation)
│   └── Strategies/              <-- Estrategias concretas de trasferencia
├── Infrastructure/              <-- Adaptadores de tecnologías externas
│   ├── Search/                  <-- MeilisearchSearcher, DatabaseSearcher
│   ├── Notifications/           <-- WebSocketNotifier, EmailNotifier
│   └── Persistence/             <-- Eloquent Repositories
└── Http/                        <-- Controladores REST (puertos de entrada HTTP)
```
