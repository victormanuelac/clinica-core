# Changelog

Todos los cambios relevantes de `clinica-core` se documentan en este archivo siguiendo [Keep a Changelog 1.1.0](https://keepachangelog.com/es-ES/1.1.0/) y [Versionado Semántico 2.0.0](https://semver.org/lang/es/).

## [Unreleased]

### Added
- `clinica:sync-official-catalogs` descarga CIE-10 y CUPS (SISPRO), CIE-11 (OMS) y CUM (INVIMA). Inactiva los códigos retirados, nunca borra, y no aplica nada si la descarga llega incompleta. Admite `--dry-run`.
- Nombre comercial del medicamento (`medication_codes.product_name`, migración `2026_12_25_220001`) visible en la fórmula y en `/catalogos`.
- Liquidación de honorarios por fecha de visita (`specialist_visit_settlements`, migración `2026_12_25_210001`), con vista previa del cálculo y valor manual opcional en `/medicos`.
- `docker/scripts/verify-backup.sh` restaura el último respaldo en un MySQL desechable y confirma que estén todos los archivos citados en la base. `docker/scripts/install-backup-cron.sh` programa el respaldo diario y esa prueba semanal.
- Tablas oficiales SISPRO en `config/rips_tables.php` y captura de los datos que exige el RIPS: tipo de usuario e incapacidad en la atención, país de residencia y origen en pacientes, documento y servicio habilitado (REPS) en médicos, servicio por CUPS, y cantidad, unidad de dispensación y valor unitario en la fórmula.
- Migración `2026_12_25_200001_align_rips_fields_with_official_tables`: agrega esos campos, corrige la zona (01 rural, 02 urbana) y convierte finalidades y causas mal rotuladas en atenciones abiertas.
- `clinica:import-catalogs` y `/landlord/catalogos` aceptan la columna opcional `service_code` en CUPS.
- `/settings/clinic`: el administrador de cada clínica decide si el porcentaje de los especialistas visitantes incluye los medicamentos dispensados. Viene desactivado y no cambia las visitas ya liquidadas (migración `2026_12_25_230001`).

### Changed
- `docker/scripts/backup-db.sh` respalda también los archivos clínicos, comprueba cada copia y solo entonces depura las vencidas. `restore-db.sh` acepta `--files` y valida todo antes de sobrescribir.
- JSON RIPS reescrito según el Documento Técnico 1 v002: nombres y orden de campos, una fila por unidad, cirugías en `procedimientos` y `cucon` fuera del JSON.
- `tipoNota`: la Nota de Ajuste usa `NA` y el RIPS sin factura usa `RS` con consecutivo propio (`RSF-00001`).
- Las reglas de pre-validación usan código, significado y severidad oficiales; las notificaciones ya no bloquean. Los controles propios se identifican como `LOC`.
- La factura incluye los medicamentos dispensados, además de los CUPS.
- `/rips`: el envío masivo valida solo transmisiones con factura; los RIPS sin factura se envían uno a uno. El selector de atenciones muestra únicamente las cerradas y admite un valor manual cuando los procedimientos no tienen tarifa.
- Nuevo estado `superseded` («Reemplazado por FEV») en `MuvStatus` para los borradores RIPS sin factura de una atención que luego se factura.

### Fixed
- Los catálogos de ejemplo traían CUPS mal rotulados y CUM inexistentes; ahora usan códigos oficiales y la migración corrige los CUPS ya sembrados.
- Fluvia: el estado de la cartera se toma como acumulado y ya no suma dos veces cada abono.
- Fluvia: los honorarios se envían con el documento real del médico, no con su ReTHUS. Sin documento no se envían y queda el motivo en la bitácora.
- Fluvia: consultar la caja sin turno abierto ya no se trata como un error de conexión.
- Liquidar una visita ya no cierra la jornada recurrente ni deja sin pagar las demás fechas.
- Eliminados la base de $85.000 y el 60 % por defecto en honorarios: si falta un dato, se pide. El porcentaje se calcula sobre servicios, sin medicamentos ni facturas rechazadas.
- Se puede quitar el contrato de una atención para pasarla a particular; los valores que venían de su tarifa se retiran y los escritos a mano se conservan.
- Eliminado el valor por defecto de $85.000 al emitir FEV: sin tarifa ni valor manual mayor que cero, la factura no se emite. Tampoco se factura una atención abierta.
- Una atención ya no puede reportarse al MUV dos veces (con factura y sin factura).
- Solo el profesional responsable puede editar y firmar una atención; los demás usuarios con acceso la ven en solo lectura.
- Los pacientes particulares sin contrato pueden facturar y pre-validar RIPS; lo que pagan se registra como abono, no como copago.
- El valor manual de la factura se reparte entre los CUPS sin tarifa, de modo que RIPS y factura suman lo mismo.
- El municipio del paciente ya no se completa con Cali (76001) cuando falta.
- Los resultados del MUV conservan su clase: rechazo o notificación.
- Los abonos parciales de facturas SaaS se registran como acumulado de Fluvia, sin sumarse de nuevo a lo ya pagado.

## [0.3.1] - 2026-12-24

### Added
- Migración aditiva `2026_12_25_100001_add_clinical_immutability_triggers_and_rips_fields` con triggers SQL `BEFORE UPDATE`/`BEFORE DELETE` en `clinical_diagnoses` y `clinical_procedures` de atenciones cerradas, documento de identificación en `professionals` y `expires_at` (con TTL opcional `CLINICA_DOCUMENT_TOKEN_TTL_DAYS`) en `clinical_document_tokens`.
- Controles en UI HCE (`/hce/{encounter}`): selector de rol y tipo de confirmación por diagnóstico, edición de cantidad y valor unitario en procedimientos CUPS, buscador de catálogo CUM/IUM/DCI en fórmulas médicas, pre-generación automática del borrador JSON RIPS al cerrar HCE gateada por `rips_muv` (`HU-09`) y PDF `Resumen HCE` completo (signos vitales/IMC, CUPS, fórmulas, órdenes y consentimientos firmados).
- Reglas FEV-RIPS 2026 `RVC019` (procedimientos CUPS) y `RVC025` (consistencia sexo biológico/edad vs. diagnóstico), serialización de `otrosServicios` (grupo `04`), código CUM/IUM en medicamentos, documento real del profesional y enrutado completo en `HttpMuvClient` modo Docker SISPRO (`CargarNotaAjuste`, `CargarNC`, `CargarND`).
- Soporte CLI `medication` en `clinica:import-catalogs`, modo `existing_email` multi-clínica blindado (bloquea cuentas Landlord, exige perfil `VisitingSpecialist` activo y gatea por `visiting_specialists`), estado `borrador`/botón `Cancelar` de jornadas en `/medicos`, buscador reactivo de pacientes en `/agenda` y reconciliación de abonos parciales en `ReconcileFluviaSaasInvoicesAction`.

### Fixed
- Corregido bug SQL (`calendar_syncs.status` inexistente → `sync_enabled`) en `SupportTechnicalDiagnosticsService` y `ClinicOnboardingChecklistService`.
- Corregido `docker/scripts/deploy-prod.sh` para construir y levantar también el servicio `scheduler` en producción.
- Bloqueado bypass del feature flag `visiting_specialists` en `/medicos` (`tab=jornadas`, acciones y `existing_email`) y gateado Google Calendar en `/agenda`.
- Cerrada fuga multi-tenant en `/catalogos`: los catálogos normativos globales quedan en solo consulta para sedes clínicas (administración exclusiva en `/landlord/catalogos` y CLI).
- Corregido conteo por fecha en cupos de jornadas visitantes recurrentes, validaciones de recurrencia/horario/cupo y `freeBusy` de Google Calendar (fuera de `DB::transaction()`) en `RescheduleAppointmentAction`, y enforcement de cuotas SaaS al reactivar médicos o consultorios.
- Activado `MATCH ... AGAINST` `FULLTEXT` en MySQL para `DiagnosisCode::search` y `CupsProcedure::search`, `throttle` en `/api/webhooks/fluvia/{tenantSubdomain}` y `/verificar/{token}`, `Cache-Control: no-store` en `/soporte*` e `/integraciones/*`, firma HMAC estricta con timestamp en `ProcessFluviaSaasWebhookAction`, orígenes WebAuthn dinámicos por subdominio verificado en `ResolveTenantContext` y preservación de puerto en URLs de soporte (`Tenant::portalUrl()`).
- Sincronizados `docs/01`–`docs/10`, `CHANGELOG.md`, `docs/HANDOFF_SESION.md` y `.env.{dev,test,prod}.example` contra el código real.

## [0.3.0] - 2026-12-24

### Added
- **Centro de Soporte S1 (Cero PHI):**
  - Middleware `AssignRequestCorrelationId` (`X-Request-Id` opaco en `web` y `api`) y pantallas Stark Sand `403`, `419` y `500` con código de referencia y botón «Reportar este problema».
  - Persistencia (`support_tickets`, `support_ticket_messages`, `support_ticket_attachments`), numeración atómica `SUP-YYYY-00001` (`lockForUpdate`), cálculo de SLA con `ColombianBusinessCalendar` y diferenciación por plan SaaS (`pro`/`enterprise`).
  - Portal clínico `/soporte` (aislado por tenant; solicitante ve sus tickets, `AdminIps` y `Auditor` ven todos los de su clínica, exportación CSV para `AdminIps`, CSAT 1 clic con redacción automática de PHI/PII y aviso fijo anti-phishing).
  - Bandeja Landlord `/landlord/soporte` priorizada por SLA, notas internas ocultas al tenant, macros rápidas clínicas y **Diagnóstico Técnico sin PHI** (sin impersonación sobre HCE/pacientes).
  - Adjuntos en disco privado `local` con confirmación obligatoria «Cero PHI», strip EXIF, descarga por `temporarySignedRoute` auditada y comando programado `clinica:support-purge-attachments` (`03:30 COT`).
  - Notificación `SupportTicketUpdatedNotification` en cola estrictamente sin cuerpo ni adjuntos.
- **Centro de Soporte S2, S3 y S5 (Cero PHI; S4 Asistente IA `🔭 diferido`):**
  - **S1 cierre:** verificación de solicitudes sensibles vía enlace temporal al correo del `AdminIps` (`support_sensitive_verifications`, `GET /soporte/verificar-solicitud/{token}`).
  - **S2:** gestión de incidentes y mantenimientos globales (`/landlord/incidentes`, `platform_incidents`), banner clínico con botón «Me afecta también», página pública `/estado` y `GET /api/status` sin PHI, detección de clústeres duplicados (2 h), monitoreo proactivo automático (`clinica:support-proactive-check`) y encuesta trimestral NPS para `AdminIps`.
  - **S3:** centro de ayuda contextual (`help_articles`, `HelpArticlesSeeder`, `/landlord/ayuda`), drawer «Ayuda de esta pantalla» filtrado por ruta/rol/plan SaaS, botón «Promover respuesta a guía» con validación Cero PHI obligatoria y checklist de puesta en marcha IPS de 6 pasos.
  - **S5:** canales **Telegram y WhatsApp Business** configurables libremente por el `AdminIps` de cada sede (`tenant_support_channels` con credenciales cifradas, avisos sin cuerpo ni PHI vía `SendSupportChannelAlertJob` en cola `integrations`) y tablero comunitario de sugerencias moderado y anónimo (`/landlord/sugerencias`).
  - **S4 (`🔭 diferido`):** asistente IA RAG sobre `help_articles` documentado como pendiente para fase posterior tras acumular tickets reales.
- **Gobernanza de Ramas Git (ADR-011):** skill `.ai/skills/branch-flow-governance/SKILL.md` (rama por cambio desde `develop` → compuerta local completa `bin/ci-local.sh` + `code-evaluator` → PR a `develop` con 0 minutos de CI en GitHub → promoción `develop → main` con CI completo en GitHub `timeout-minutes: 8` y confirmación explícita) y `.github/workflows/tests.yml` ejecutándose exclusivamente en `main` (`push` y `pull_request`).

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
