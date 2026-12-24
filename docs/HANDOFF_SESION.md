# Handoff de Sesión — `clinica-core`

## 2026-12-24 — Panel Landlord SaaS (Fases 1–6) + Gobernanza de Agentes

### Alcance cerrado
- **Panel Landlord SaaS (Fases 1 a 6)** construido, verificado y confirmado en commit `6a6aca0` sobre `main` (`110 files changed, 10,419 insertions, 27 deletions` respecto a `0bff2d9`):
  - **Fases 1–3:** Migraciones de planes SaaS, suscripciones y auditoría inmutable (`landlord_audit_logs` con triggers SQL), enums, modelos, `SaasPlansSeeder`, `ResolveTenantContext` (`tenant:central` + `423 Locked`), `EnsureLandlordUser`, `EnsureLandlordTwoFactorConfirmed`, `TenantPolicy`, `SaasPlanPolicy`, CLI `clinica:create-landlord-admin`, layout Landlord Stark Sand y páginas MFC (`/landlord`, `/landlord/planes`, `/landlord/tenants/*`).
  - **Fase 4:** Facturación SaaS automatizada con Fluvia (`saas_invoices`, `landlord_billing_connections`, `landlord_billing_sync_logs`), cliente HTTP/Null, webhook `POST /api/webhooks/fluvia-saas` (HMAC-SHA256 dual header + anti-replay `<= 300 s` + idempotencia `event_id`), ciclo diario `clinica:saas-billing-cycle`, conciliación `clinica:saas-reconcile-fluvia` y vista `/landlord/facturacion`. *(Parcial del lado externo: falta construir los 3 endpoints `/api/v1/*` y el emisor de webhooks en `~/proyectos/fluvia` según `docs/06_integracion_clinicas_fluvia.md` § 7).*
  - **Fase 5:** Enforcement de cuotas (`TenantQuotaService`) en usuarios/profesionales/consultorios, middleware `feature` (`EnsureTenantFeatureEnabled`) en RIPS, especialistas visitantes y Google Calendar, y banner `PastDue` solo para `AdminIps`.
  - **Fase 6:** Catálogos globales (`/landlord/catalogos`), salud operativa agregada Cero PHI (`/landlord/salud`), auditoría inmutable + CSV sin PHI (`/landlord/auditoria`) y documentación actualizada.
- **Gobernanza de Agentes:** creados `.ai/skills/{code-evaluator,docs-sync,release-governance}/SKILL.md` (versionados en Git y descubiertos vía `.agents/skills.json`), `CHANGELOG.md` y este `docs/HANDOFF_SESION.md`.

### Métricas reales verificadas
- **Migraciones:** 40 en `database/migrations/` (validadas en MySQL 8.4 LTS con `migrate:fresh --seed`, `migrate:rollback --step=4` y `clinica:pilot-readiness` `10/10 OK`).
- **Modelos:** 35 (`23` con `BelongsToTenant` + `12` globales/Landlord).
- **Policies:** 14 (`12` clínicas + `2` Landlord).
- **Comandos Artisan:** 8.
- **Páginas MFC Livewire 4:** 26 (`16` clínicas + `10` Landlord).
- **Pruebas Pest:** `161 passed (1,338 assertions)` en 50 archivos de prueba.
- **Análisis estático y formato:** Larastan/PHPStan nivel 7 `0 errors`, Laravel Pint `--test` `PASS`, `unslop` `0 findings`, auditoría Docker `30 OK / 0 FAIL`.

### Decisiones tomadas
1. Separación estricta entre Fluvia clínico de cada IPS (`erp_connections`) y Fluvia SaaS del Operador (`landlord_billing_connections`).
2. Regla **Cero PHI** en todo `/landlord/*` y futuro Soporte S1 (sin impersonación sobre HCE/pacientes).
3. `RecordSaasInvoicePaymentAction` solo reactiva automáticamente clínicas con `suspended_by_billing = true`; nunca anula suspensiones administrativas manuales.
4. Sincronización de skills sin duplicación vía `.agents/skills.json` → `.ai/skills`.

### Pendientes abiertos para la próxima sesión
1. Confirmar commit en `main` del Panel Landlord SaaS + Gobernanza de Agentes y estampar tag `v0.2.0` (con `v0.1.0` opcional en `0bff2d9`).
2. Implementar **Soporte S1 (Cero PHI)** sobre el Landlord y el portal de clínica.
3. Implementar en `~/proyectos/fluvia` los 3 endpoints `/api/v1/*` y el dispatcher de webhooks HMAC definidos en `docs/06_integracion_clinicas_fluvia.md` § 7.
