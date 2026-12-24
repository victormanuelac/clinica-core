# Changelog

Todos los cambios relevantes de `clinica-core` se documentan en este archivo siguiendo [Keep a Changelog 1.1.0](https://keepachangelog.com/es-ES/1.1.0/) y [Versionado Semántico 2.0.0](https://semver.org/lang/es/).

## [Unreleased]

## [0.2.0] - 2026-12-24

### Added
- **Panel Landlord SaaS (`/landlord`, Fases 1–6) con regla estricta Cero PHI:**
  - Gestión de planes SaaS (`/landlord/planes`), cuotas de recursos (`users`, `professionals`, `consulting_rooms`) y feature flags por plan con catálogo inicial en `SaasPlansSeeder` (`starter`, `clinic`, `pro`, `enterprise`).
  - CRUD completo y vista 360 de clínicas/tenants (`/landlord/tenants`, `crear`, `{tenant}`, `editar`), gestión de administradores de clínica, transiciones de estado (`active`, `trial`, `suspended`, `archived`), pantalla `423 Locked` (`resources/views/errors/tenant-suspended.blade.php`) y eliminación segura solo de tenants vacíos.
  - Facturación SaaS automatizada con **Fluvia ERP del Operador** (`/landlord/facturacion`) desacoplada de la conexión clínica (`landlord_billing_connections`, `saas_invoices`, `landlord_billing_sync_logs`), cliente HTTP/Null configurable (`FLUVIA_SAAS_DRIVER`), webhook firmado `POST /api/webhooks/fluvia-saas` (HMAC-SHA256 compatible con `X-Fluvia-Signature` y `X-Fluvia-Webhook-Signature`, anti-replay `<= 300 s`, idempotencia por `event_id`) y comandos programados `clinica:saas-billing-cycle` (`06:00 COT`) y `clinica:saas-reconcile-fluvia` (`02:30 COT`).
  - Enforcement de cuotas en creación de usuarios, profesionales y consultorios (`TenantQuotaService`), middleware `feature` (`EnsureTenantFeatureEnabled`) en rutas de RIPS/MUV, especialistas visitantes y Google Calendar, y aviso Stark Sand de período de gracia (`PastDue`) visible únicamente para `AdminIps`.
  - Módulos globales de catálogos normativos (`/landlord/catalogos` con importación CSV/JSON CIE-10/11, CUPS, CUM), salud operativa agregada sin PHI (`/landlord/salud`) y auditoría inmutable con exportación CSV sin PHI (`/landlord/auditoria`, triggers SQL `BEFORE UPDATE`/`BEFORE DELETE` en `landlord_audit_logs`).
  - Contrato técnico **Landlord ↔ Fluvia SaaS API v1 + Webhooks** documentado en `docs/06_integracion_clinicas_fluvia.md` (Sección 7) — integración HTTP real con `~/proyectos/fluvia` marcada como `(parcial: falta implementar los 3 endpoints /api/v1/* y el emisor de webhooks HMAC en el repositorio de Fluvia)`.
- **Gobernanza de Agentes de IA:** skills versionados en `.ai/skills/` (`code-evaluator`, `docs-sync`, `release-governance`), `.agents/skills.json` para descubrimiento en Antigravity, `CHANGELOG.md` y `docs/HANDOFF_SESION.md`.

### Security
- Aislamiento estricto de rutas Landlord al dominio central (`tenant:central`), middleware `EnsureLandlordUser`, `EnsureLandlordTwoFactorConfirmed` y `Cache-Control: no-store` en `/landlord*` y pantalla `423 Locked`.
- Reactivación automática por pago de factura SaaS restringida estrictamente a clínicas con `suspended_by_billing = true` (nunca sobreescribe suspensiones administrativas manuales).
- Cifrado en reposo y `#[Hidden]` para credenciales de `LandlordBillingConnection`.

## [0.1.0] - 2026-12-24

### Added
- Núcleo clínico multi-tenant (`0bff2d9`): pacientes cifrados (Ley 1581 + blind index), agenda visual con Google Calendar OAuth2 (sin PHI) y especialistas visitantes recurrentes, consultorios, HCE ambulatoria inmutable en 3 columnas (SOAP, hash SHA-256, addenda, consentimientos, PDFs con verificación QR), motor FEV-RIPS Res. 948/2026 + cola MUV/CUV + semáforo de 22 días hábiles, contratos CUCON/tarifarios, conexión BFF clínica con Fluvia ERP, auditoría inmutable con triggers SQL y hardening Docker (`dev`/`test`/`prod`).
