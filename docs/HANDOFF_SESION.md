# Handoff de Sesión — `clinica-core`

## 2026-12-24 — Soporte S1 (Cero PHI) + Gobernanza de Ramas + API v1/Webhooks en Fluvia

### Alcance ejecutado
1. **Gobernanza y Releases (`v0.1.0` / `v0.2.0`):**
   - Skills versionados en `.ai/skills/`: `code-evaluator`, `docs-sync`, `release-governance` y el nuevo `branch-flow-governance` (flujo `develop` → rama por cambio → PR con `gh pr checks --watch` → staging → `main` con confirmación explícita), enlazados en Antigravity vía `.agents/skills.json`.
   - Etiquetas Git estampadas: `v0.1.0` (`0bff2d9`) y `v0.2.0` (`44aef82`).
   - `.github/workflows/tests.yml` actualizado para cubrir `develop` y PRs hacia `develop`/`main`.
2. **Soporte S1 (Cero PHI) en `clinica-core` (sin commit aún, listo para flujo de rama desde `develop`):**
   - Migración `2026_12_25_000005_create_support_s1_tables` (`support_tickets`, `support_ticket_messages`, `support_ticket_attachments`) verificada en MySQL 8.4 (`migrate` + `rollback` + `migrate` + `clinica:pilot-readiness 10/10 OK`).
   - `AssignRequestCorrelationId` (`X-Request-Id`), páginas de error Stark Sand (`403`, `419`, `500`), `PhiRedactionService`, `SupportSlaService`, `SupportAttachmentService` (confirmación anti-PHI, strip EXIF, disco privado `local`, URLs firmadas temporales y purga diaria `clinica:support-purge-attachments`), `SupportTechnicalDiagnosticsService` (Cero PHI, sin impersonación HCE) y `SupportTicketUpdatedNotification` (sin cuerpo).
   - Páginas Livewire 4 MFC Stark Sand `/soporte` y `/landlord/soporte`, `unslop 0 findings in 94 files`, Vite build OK, PHPStan nivel 7 `0 errors`, Pint `PASS`.
3. **Contrato API v1 + Webhooks HMAC implementado en `~/proyectos/fluvia`:**
   - Migración `2026_12_25_000001_add_external_sync_fields_to_sales_invoices_table` (`external_reference`, `idempotency_key` único por tenant) verificada en MariaDB 12.3 (`migrate` + `rollback` + `migrate`).
   - Endpoints `POST /api/v1/terceros/upsert`, `POST /api/v1/documentos-venta/sincronizar` (idempotente con factura + ítem + cuota CxC) y `GET /api/v1/documentos-venta/{salesInvoice}/estado` protegidos con `auth:sanctum`, permisos y `TenantModule`.
   - Despachador `ExternalInvoiceWebhookDispatcher` + job `DispatchExternalInvoiceWebhookJob` con firma `HMAC-SHA256(timestamp + "." + rawBody)` en `X-Fluvia-Timestamp`, `X-Fluvia-Signature` y `X-Fluvia-Webhook-Signature`, conectado a `FinanceService::registerSalesInvoiceCollection`, `IssueCreditNoteAction` y `ConfirmSalesReturnAction`.
   - Suite `tests/Feature/Api/ExternalClinicaSaasApiV1Test.php` + `TenantModuleRoutesTest.php` en verde.

### Pendientes abiertos para el siguiente paso
1. Confirmar inicialización de rama `develop` desde `main` y empaquetar Soporte S1 + `branch-flow-governance` vía PR hacia `develop` (según el nuevo flujo ADR-011).
2. Confirmar rama/PR en `~/proyectos/fluvia` para los 3 endpoints API v1 y el despachador de webhooks HMAC.
3. Continuar con Soporte S2 (incidentes globales `platform_incidents` + tickets proactivos) cuando se indique.
