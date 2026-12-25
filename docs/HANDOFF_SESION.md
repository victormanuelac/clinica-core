# Handoff de Sesión — `clinica-core`

## 2026-12-24 — Centro de Soporte S2, S3 y S5 (Cero PHI; S4 Asistente IA `🔭 diferido`)

### Alcance cerrado en `develop` (vía rama `feature/soporte-s2-s3-centro-ayuda`)
1. **Cierre 100 % S1 (Solicitudes sensibles):**
   - `support_sensitive_verifications`, `RequestSensitiveSupportVerificationAction`, `VerifySensitiveSupportAction`, `SensitiveSupportVerificationNotification` y `GET /soporte/verificar-solicitud/{token}` (solo `AdminIps`, expira en 30 min, sin PHI).
2. **Soporte S2 (Incidentes globales, proactividad y NPS):**
   - `platform_incidents` + `platform_incident_tenants` + `/landlord/incidentes` (incidentes y mantenimientos programados filtrables por módulo).
   - Banner global Stark Sand `livewire:platform-incident-banner` con botón *«Me afecta también»* (idempotente) + página pública `GET /estado` y `GET /api/status` estrictamente sin PHI ni nombres de clínicas + canal alterno `CLINICA_SUPPORT_EMAIL`.
   - Monitoreo proactivo automático `clinica:support-proactive-check` (`GenerateProactiveSupportTicketsAction`, deduplicado, fallos Fluvia ERP 24h y rechazos MUV 72h sin PHI), detector de duplicados (`SupportDuplicateDetectionService`, ventana 2h) y encuesta trimestral NPS para `AdminIps` (`support_nps_responses`).
3. **Soporte S3 (Autoservicio clínico y Onboarding IPS):**
   - `help_articles` + `HelpArticlesSeeder` (8 guías y micro-capacitaciones clínicas reales) + gestión Landlord `/landlord/ayuda` + promoción desde respuesta de ticket (`PromoteTicketReplyToHelpArticleAction`) con revisión Cero PHI obligatoria antes de publicar.
   - Drawer contextual `livewire:contextual-help-drawer` (*«Ayuda de esta pantalla»*) filtrado por ruta, rol Spatie y plan SaaS + pestaña Guías y **Checklist de Puesta en Marcha IPS (6 pasos)** (`ClinicOnboardingChecklistService`) en `/soporte`.
4. **Soporte S5 (Canales Telegram / WhatsApp decididos por `AdminIps` + Sugerencias moderadas):**
   - `tenant_support_channels`: cada `AdminIps` elige libremente si activa Telegram y/o WhatsApp Business, guarda credenciales cifradas (`#[Hidden]`), prueba el canal y recibe avisos operativos estrictamente **sin cuerpo ni PHI** vía `SendSupportChannelAlertJob` (cola `integrations`, nunca autoriza acciones sensibles por chat).
   - `support_suggestions` + `support_suggestion_votes`: tablero comunitario anónimo (con `PhiRedactionService`), moderación en `/landlord/sugerencias` y voto atómico (`lockForUpdate`).
5. **Soporte S4 (`🔭 diferido para fase posterior`):**
   - Asistente IA RAG sobre `help_articles` (con `PhiRedactionService`, ZDR, cuota por plan SaaS y cero acceso a BD clínica) queda explícitamente documentado como pendiente para después de acumular tickets reales.

### Métricas reales verificadas
- **Migraciones:** 43 (S2/S3 y S5 verificadas con `migrate` + `rollback` + `migrate` + `HelpArticlesSeeder` + `clinica:pilot-readiness 10/10 OK` en MySQL 8.4 LTS).
- **Modelos:** 46 (`27` con `BelongsToTenant` + `19` globales/Landlord/Soporte).
- **Comandos Artisan:** 10 · **Policies:** 15 · **Páginas MFC:** 31 (`17` clínicas + `14` Landlord).
- **Compuerta CI local (`bash bin/ci-local.sh`):** Pint `PASS`, PHPStan nivel 7 `0 errors (407 archivos)`, Pest `100% passed`, `unslop 0 findings (100 archivos)`, Vite build OK, Docker audit `30 OK / 0 FAIL`.

### Pendientes abiertos
1. Promover `develop → main` en `clinica-core` (y/o `fluvia`, ya desplegado en staging `#229`) con CI completo en GitHub previa confirmación explícita del usuario.
2. Ejecutar prueba E2E en vivo Landlord ↔ `fluvia-test` configurando `CLINICA_SAAS_WEBHOOK_*`.
3. Construir **Soporte S4 (Asistente IA RAG)** una vez se acumulen preguntas y tickets reales en operación piloto.
