# Handoff de Sesión — `clinica-core`

## 2026-12-25 — Paso 4 de la evaluación: catálogos oficiales y Fluvia

### Alcance (rama `feature/step4-official-catalogs-fluvia`, sin fusionar)
1. Catálogos completos con `clinica:sync-official-catalogs` (`app/Services/Catalogs`, `SyncOfficialCatalogAction`). Carga real del 2026-12-25: CIE-10 12.634, CIE-11 17.735, CUPS 10.016 y CUM 39.872.
2. Cliente Fluvia ajustado al contrato real (`docs/06`, sección 6). Los endpoints están en el repositorio de Fluvia, rama `feature/api-v1-clinica-operacion`.

Regresión en `tests/Feature/Catalogs/OfficialCatalogSyncTest.php` y `tests/Feature/Integrations/FluviaSyncAndWebhookTest.php`. Ciclo real probado entre ambas aplicaciones con MySQL 8.4 y MariaDB 12.3: recaudo, factura, honorarios, consumo, pago de la EPS y avisos.

### Pendientes
1. Desplegar primero Fluvia y luego la clínica; después ejecutar la carga de catálogos en cada servidor.
2. Ninguna pantalla registra consumos de inventario.
3. Los códigos IUM no se cargan.
4. Paso 5: ciclo completo en habilitación con DIAN y MUV.

## 2026-12-25 — Paso 3 de la evaluación: honorarios, contrato y respaldos

### Alcance (rama `fix/step3-fees-contract-backups`, fusionada en `develop` con el PR #14)
1. Honorarios por fecha de visita (`VisitFeeCalculator`, `SettleVisitingScheduleFeesAction`, tabla `specialist_visit_settlements`), sin valores inventados.
2. El contrato de una atención abierta se puede quitar o cambiar, con sus tarifas (`AutosaveClinicalEvolutionAction`, `/hce`).
3. Respaldo de base y archivos clínicos, restauración validada, prueba semanal y programación por cron (`docker/scripts/`, guía en `docs/10`).

Regresión en `tests/Feature/Specialists/VisitSettlementTest.php` y `tests/Feature/Clinical/EncounterPayerChangeTest.php`. Ciclo de respaldo, pérdida y restauración probado con Docker y MySQL 8.4.

### Pendientes
1. En cada servidor: crear `backup.env` y ejecutar `install-backup-cron.sh`.
2. Las jornadas recurrentes liquidadas antes de este cambio quedaron cerradas. Solo ofrecen fechas posteriores a esa liquidación; revisar si alguna visita anterior quedó sin pagar.
3. Réplica externa de los respaldos y aviso automático si fallan.

## 2026-12-25 — Base del porcentaje de especialistas, configurable por clínica

Rama `feature/visit-fee-medication-setting`, creada desde `develop`, sin fusionar. El administrador elige en `/settings/clinic` si el porcentaje incluye los medicamentos dispensados (desactivado por defecto). Cada liquidación guarda la regla aplicada. La página solo aparece en planes con especialistas visitantes. Regresión en `tests/Feature/Specialists/VisitSettlementTest.php`.

## 2026-12-25 — Paso 2 de la evaluación: JSON RIPS y reglas con las tablas oficiales

### Alcance (rama `fix/step2-rips-json-official-tables`, fusionada en `develop` con el PR #13)
1. JSON RIPS según el Documento Técnico 1 v002 (`Rips2026JsonSerializer`, `RipsReference`, `config/rips_tables.php`).
2. Pre-validación con códigos y severidades oficiales (`RipsPreValidator`, `config/rips_rules.php`).
3. Valores: `RipsChargeCalculator` alinea factura y RIPS; la factura incluye medicamentos dispensados.
4. Formularios de atención, pacientes, médicos y `/rips` con las tablas oficiales.
5. Migración `2026_12_25_200001`, probada en MySQL 8.4 con `migrate`, `rollback` y `migrate`.

Regresión en `tests/Feature/Rips/OfficialRipsTablesTest.php`. Detalle y límites en `docs/04`.

### Antes de usarlo con datos reales
1. Completar documento y servicio habilitado de cada médico, y municipio de cada paciente: sin ellos la pre-validación rechaza.
2. Las atenciones ya cerradas conservan los códigos antiguos porque son inmutables.
3. La FEV se emite antes de pre-validar el RIPS: un rechazo local deja la factura emitida y se corrige con Nota de Ajuste o reproceso.

## 2026-12-25 — Paso 1 de la evaluación: facturación, RIPS, firma y abonos SaaS

### Alcance (rama `fix/step1-billing-rips-signature-saas`, fusionada en `develop` con el PR #12)
1. `IssueHealthInvoiceAction`: sin valor inventado de $85.000; exige atención cerrada y valor mayor que cero (tarifa o valor manual auditado).
2. RIPS: una atención se reporta con factura o sin factura, nunca por ambas vías. El borrador automático pasa a `superseded` al facturar y el envío masivo excluye los RIPS sin factura.
3. HCE: solo el profesional responsable edita y firma (`ClinicalEncounterPolicy`, `CloseClinicalEncounterAction`).
4. Abonos SaaS: `paid_amount` de Fluvia se trata como acumulado (`RecordSaasInvoicePaymentAction`).

Sin cambios de esquema. Regresión en `tests/Feature/Audit/BillingAndSignatureIntegrityTest.php`.

### Pendientes detectados
1. No existe función para reasignar una atención abierta a otro profesional.
2. Resuelto en el paso 3: base de $85.000 en `SettleVisitingScheduleFeesAction`.
3. Resuelto en el paso 4: `ProcessFluviaWebhookAction` trata `paid_amount` como acumulado.
4. Resueltos en el paso 2: FEV de particulares sin contrato y líneas RIPS en 0 con valor manual.

## 2026-12-24 — Remediación Integral de Auditoría (Bloques A, B y C)

### Alcance cerrado en `develop` (vía rama `fix/audit-remediation-blocks-a-b-c`)
1. **Bloque A (Bugs críticos, aislamiento multi-tenant, cuotas, agenda y hardening HTTP/Auth):**
   - Corregido bug SQL (`calendar_syncs.status` inexistente → `sync_enabled` + verificación de tokens) en `SupportTechnicalDiagnosticsService` y `ClinicOnboardingChecklistService`.
   - Corregido `docker/scripts/deploy-prod.sh` para construir y levantar el servicio `scheduler` junto con `app`, `horizon` y `nginx`.
   - Bloqueado bypass del feature flag `visiting_specialists` en `/medicos` (`tab=jornadas`, `setTab`, `scheduleVisitFor`, `saveSchedule`, `transitionStatus`, `settleFees`) y gateado `google_calendar`/`visiting_specialists` en `/agenda`.
   - Cerrada fuga multi-tenant en `/catalogos`: catálogos globales (`diagnosis_codes`, `cups_procedures`, `medication_codes`) estrictamente en solo consulta para sedes clínicas (administración exclusiva Landlord `/landlord/catalogos` y CLI `clinica:import-catalogs`, ahora con soporte `medication`).
   - Corregido conteo por fecha (`occupiedSlotsCountForDate` / `remainingSlotsForDate`) en jornadas visitantes recurrentes, validaciones faltantes en `RescheduleAppointmentAction` (recurrencia, horario, cupo diario y `freeBusy` Google Calendar), enforcement de cuotas SaaS al reactivar en `ToggleProfessionalStatusAction` y `ToggleConsultingRoomStatusAction`, modo `existing_email` multi-clínica y estado `borrador`/`Cancelar` de jornadas en `/medicos`, y buscador reactivo de pacientes con blind index en `/agenda`.
   - Hardening adicional: `throttle:120,1` en `/api/webhooks/fluvia/{tenantSubdomain}`, `throttle:60,1` en `/verificar/{token}`, `Cache-Control: no-store` en `/soporte*` e `/integraciones/*`, orígenes WebAuthn dinámicos por subdominio verificado en `ResolveTenantContext`, firma HMAC estricta con timestamp en `ProcessFluviaSaasWebhookAction`, reconciliación de abonos parciales en `ReconcileFluviaSaasInvoicesAction` y preservación de puerto en URLs de soporte (`Tenant::portalUrl()`).
2. **Bloque B (HCE, inmutabilidad en BD, PDFs y FEV-RIPS 2026):**
   - Nueva migración aditiva `2026_12_25_100001_add_clinical_immutability_triggers_and_rips_fields`: triggers SQL `BEFORE UPDATE`/`BEFORE DELETE` (MySQL 8.4 + SQLite) en `clinical_diagnoses` y `clinical_procedures` de atenciones cerradas, campos opcionales `document_type`/`document_number` en `professionals` y `expires_at` en `clinical_document_tokens` (`isValid()` valida caducidad).
   - Búsqueda `MATCH ... AGAINST` sobre índices `FULLTEXT` en MySQL para `DiagnosisCode::search` y `CupsProcedure::search` (con fallback `LIKE` en SQLite/códigos cortos).
   - UI HCE (`/hce/{encounter}`): selector de rol y tipo de confirmación por diagnóstico, edición de cantidad y valor unitario en CUPS, buscador de catálogo CUM/IUM/DCI en fórmulas médicas, pre-generación automática de borrador JSON RIPS al cerrar HCE (`CloseClinicalEncounterAction`, `HU-09`) y PDF `Resumen HCE` completo (signos vitales/IMC, CUPS, fórmulas, órdenes y consentimientos firmados).
   - FEV-RIPS 2026: reglas `RVC019` (CUPS procedimientos) y `RVC025` (consistencia sexo biológico/edad vs. diagnóstico), serialización de `otrosServicios` (grupo `04`), CUM/IUM/concentración/cantidad/días en `medicamentos`, documento real del profesional y enrutado completo en `HttpMuvClient` modo Docker SISPRO (`CargarNotaAjuste`, `CargarNC`, `CargarND`).
   - Ampliado `tests/Feature/ArchTest.php` incluyendo `App\Actions\{Catalogs,Landlord,Support}` en `toBeReadonly()`.
3. **Bloque C (Sincronización documental honesta y `.env.*.example`):**
   - Sincronizados `docs/README.md`, `docs/01`–`docs/04`, `docs/07`–`docs/10`, `CHANGELOG.md` (incluyendo corrección de la regla CI solo en `main` en `v0.3.0`) y `.env.{dev,test,prod}.example` (`CLINICA_SUPPORT_EMAIL`, `CLINICA_STATUS_PAGE_URL`, `SUPPORT_CHANNELS_DRIVER`).

### Métricas reales verificadas
- **Migraciones:** `44` (verificada `2026_12_25_100001` en MySQL 8.4 con `migrate` + `rollback` + `migrate` + `FULLTEXT` real + `clinica:pilot-readiness 10/10 OK`).
- **Modelos Eloquent reales:** `44` (`26` con `BelongsToTenant` + `18` globales/Landlord/Soporte; más `Concerns/` y `Scopes/`).
- **Comandos Artisan:** `10` · **Policies:** `15` · **Páginas MFC:** `31` (`17` clínicas/ajustes + `14` Landlord).
- **Compuerta CI local completa:** Pint `PASS`, PHPStan nivel 7 `0 errors`, Pest **`178 passed (1,524 assertions)`**, `unslop 0 findings (100 archivos)`, Vite build OK (`1.24s`), Docker audit `30 OK / 0 FAIL`.

### Pendientes abiertos (`🔭` declarados explícitamente en documentación)
1. Promover `develop → main` (`v0.3.1` / `v0.4.0`) tras confirmación explícita del usuario (con CI completo en GitHub).
2. Prueba E2E en vivo Landlord ↔ `fluvia-test` configurando `CLINICA_SAAS_WEBHOOK_*`.
3. Capacidades diferidas a fases posteriores (`🔭`): Soporte S4 (Asistente IA RAG), Facturación Cápita agrupada multi-usuario, emisión fiscal NC/ND DIAN, replicación 3-2-1 AWS S3 Object Lock (15 años Res. 839/2017), recordatorios WhatsApp a pacientes, IHCE/RDA HL7 FHIR R4 y OpenTelemetry → Zabbix/Grafana.
