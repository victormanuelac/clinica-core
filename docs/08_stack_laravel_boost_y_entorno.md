# 08. Stack Tecnológico, Arquitectura Laravel y Configuración de Laravel Boost

## 1. Stack Confirmado

| Capa | Tecnología | Rol en el Proyecto |
| :--- | :--- | :--- |
| **Backend** | PHP 8.3+ (`composer.json`) · PHP 8.5 en Docker y CI / Laravel 13 | Núcleo clínico multi-tenant, API BFF hacia integraciones y motor de reglas. |
| **Base de Datos** | MySQL 8.4 LTS (InnoDB, `utf8mb4_unicode_ci`) | Almacenamiento transaccional de HCE, agenda, catálogos y trazabilidad RIPS/MUV. |
| **Frontend** | Livewire + Blade + `livewire/blaze` + Alpine.js + Tailwind CSS 4 (Sistema **Stark Sand**) | Interfaz clínica reactiva en modo claro único de alto contraste (`docs/09_sistema_diseno_stark_sand.md`), curva de aprendizaje corta y mínima latencia. |
| **Autorización (RBAC)** | `spatie/laravel-permission` (`teams => true`) | Roles y permisos aislados por `tenant_id` (soporta especialistas visitantes en múltiples clínicas). |
| **Colas y Caché** | Redis 7 + Laravel Horizon | Procesamiento asíncrono de MUV (Res. 948/2026), Google Calendar, IHCE/RDA y sincronización con Fluvia. |
| **Calidad y Testing** | Pest 5 + Larastan (nivel 7) + Laravel Pint + `unslop` | Pruebas Feature, Unit y Architecture Tests (`tests/Feature/ArchTest.php`). |
| **Asistencia IA (Solo Dev)** | `laravel/boost` + `spatie/boost-spatie-guidelines` | Servidor MCP local, búsqueda documental exacta por versión y guías versionadas en `.ai/guidelines/`. |
| **Observabilidad** | Structured Logging (JSON sin PHI/PII vía `json_secure`) · OpenTelemetry / Zabbix / Grafana (`🔭` plan futuro) | Bitácora técnica sin PHI activa hoy; exportación OpenTelemetry hacia Zabbix + Grafana diferida a despliegue productivo de escala. |

## 2. Arquitectura del Código (Patrón de 5 Pasos)

Todo módulo funcional debe seguir estrictamente esta estructura:

1. **Data Design (`database/migrations`, `app/Models`):**
   - Migraciones reversibles (`up` y `down`) con llaves foráneas e índices compuestos iniciando por `tenant_id`.
   - Modelos con `TenantScope` global, casts estrictos y `encrypted` para campos sensibles.
2. **Business Logic (`app/Actions/<Dominio>`):**
   - Clases invocables con responsabilidad única (`CloseClinicalEncounterAction`, `ScheduleSpecialistVisitAction`, `SubmitRipsToMuvAction`).
   - Toda operación financiera, de consecutivo o de cierre de HCE corre dentro de `DB::transaction()`.
3. **Entry Point (`app/Http/Controllers`, `resources/views/pages/`):**
   - Controladores y componentes Livewire 4 MFC delgados (*thin*): validan entrada con reglas estrictas, autorizan vía `Policy` y delegan a una `Action` `readonly`.
4. **Integraciones (`app/Services/Integrations`):**
   - Adaptadores detrás de contratos (`FluviaClientInterface`, `MuvClientInterface`, `GoogleCalendarClientInterface`) para permitir pruebas con *fakes* en Pest sin golpear APIs externas.
5. **Verification (`tests/Feature`, `tests/Unit`, `tests/Feature/ArchTest.php`):**
   - Ninguna historia de usuario del MVP (`docs/07_planificacion_mvp_y_backlog.md`) se considera terminada sin tests en verde, `pint --test` y `larastan` limpios.

## 3. Estructura Real de Directorios (`app/` y `resources/views/pages/`)

```text
app/
├── Actions/
│   ├── Appointments/      # Agendamiento, reprogramación, estados y ajustes horarios
│   ├── Audit/             # Bitácora inmutable de auditoría clínica sin PHI
│   ├── Calendar/          # Conexión, pausa y desvinculación Google Calendar OAuth2
│   ├── Catalogs/          # Importación CSV/JSON de catálogos normativos globales (CIE-10/11, CUPS, CUM)
│   ├── Clinic/            # Consultorios, médicos y usuarios/roles por sede (con enforcement de cuotas SaaS)
│   ├── Clinical/          # Apertura, evolución SOAP, cierre SHA-256, addenda, consentimientos y PDFs
│   ├── Contracts/         # Contratos pagadores con CUCON
│   ├── Integrations/      # Conexión Fluvia ERP clínica, recaudos, consumos, reintentos y webhooks HMAC
│   ├── Landlord/          # CRUD tenants, planes SaaS, suscripciones, facturación Fluvia SaaS, webhooks y auditoría Landlord
│   ├── Patients/          # Registro y edición de pacientes cifrados (Ley 1581)
│   ├── Rips/              # FEV-Salud, JSON RIPS, cola MUV, Notas de Ajuste y paquete ZIP
│   ├── Specialists/       # Jornadas visitantes recurrentes y liquidación de honorarios CxP
│   ├── Support/           # Soporte S1+S2+S3+S5 (tickets, incidentes, proactivos, sensibles, NPS, guías, canales Telegram/WhatsApp y sugerencias)
│   └── Tenancy/           # Aprovisionamiento multi-tenant
├── Console/Commands/      # 10 comandos: clinica:create-tenant, create-superadmin, create-landlord-admin,
│                          # import-catalogs, check-rips-deadlines, pilot-readiness,
│                          # saas-billing-cycle, saas-reconcile-fluvia, support-purge-attachments, support-proactive-check
├── Contracts/             # Interfaces de integraciones externas (clínicas y Landlord/FluviaSaaS) y renderizador PDF
├── Data/                  # DTOs readonly tipados entre capas (cero PHI hacia externos)
├── Enums/                 # Estados clínicos/cita/MUV/roles/auditoría + enums SaaS (TenantStatus, LandlordRole, SaasInvoiceStatus, etc.)
├── Http/
│   ├── Controllers/       # Salidas PDF/QR, paquete ZIP RIPS, OAuth2 Google, adjuntos firmados Soporte S1, webhooks Fluvia ERP y Fluvia SaaS
│   └── Middleware/        # AssignRequestCorrelationId (X-Request-Id), ResolveTenantContext, EnforceClinicalSessionIdleTimeout,
│                          # SecurityHeaders, EnsureLandlordUser, EnsureLandlordTwoFactorConfirmed, EnsureTenantFeatureEnabled
├── Jobs/                  # Jobs idempotentes en colas Redis/Horizon (clínicos, Landlord SaaS y alertas Support S5)
├── Livewire/Concerns/     # Traits compartidos de módulos MFC (HasUnifiedProfessionalsModule)
├── Models/                # 44 modelos Eloquent reales (26 con BelongsToTenant + 18 globales/Landlord/Soporte; más Concerns/ y Scopes/)
├── Notifications/         # Alertas diarias semáforo 22 días hábiles sin PHI + Soporte sin cuerpo + verificación sensible AdminIps
├── Policies/              # 15 Policies (13 multi-tenant clínicas/soporte + 2 Landlord: TenantPolicy, SaasPlanPolicy)
├── Services/              # Servicios clínicos (Agenda, PDF, RIPS/MUV, Fluvia/Google) + Services/Landlord/, Services/Tenancy/, Services/Support/
└── Support/               # Logging JSON anti-PHI, calendario Emiliani, QR, parser cédula, signos vitales

resources/views/pages/     # 31 páginas Livewire 4 MFC (17 clínicas incluyendo /soporte;
                           # 14 Landlord en pages/landlord/ incluyendo /landlord/soporte, /incidentes, /ayuda, /sugerencias)
.ai/skills/                # 7 skills versionados (branch-flow-governance, code-evaluator, docs-sync,
                           # release-governance, stark-sand-ui, unslop, docker-security-audit) vía .agents/skills.json
tests/Feature/ArchTest.php # Pruebas de arquitectura Pest (strict_types, readonly Actions, Models, Enums)
```

## 4. Configuración Crítica Inicial (Sprint 0)

1. **Spatie Permission con Multi-tenancy (`config/permission.php`):**
   - Activar `'teams' => true` y `'team_foreign_key' => 'tenant_id'` **antes** de correr la primera migración de permisos.
   - Registrar un middleware que ejecute `setPermissionsTeamId($tenant->id)` en cada request autenticado.
2. **Uso seguro de `livewire/blaze`:**
   - Permitido el compilador por defecto en componentes Blade de UI.
   - **Prohibido** usar `fold: true` en componentes que lean `auth()`, sesión, CSRF, `tenant_id` o datos clínicos de pacientes.
3. **Aislamiento de Laravel Boost:**
   - `laravel/boost` y `spatie/boost-spatie-guidelines` deben permanecer exclusivamente en `require-dev`.
   - Despliegues de staging/producción ejecutan siempre `composer install --no-dev --optimize-autoloader`.
   - En entorno local con Boost activo **solo se permiten datos sintéticos** generados por Factories/Seeders; prohibido restaurar bases de datos con pacientes reales.

## 5. Comandos de Verificación Local y CI/CD

```bash
# Formateo de código
./vendor/bin/pint --test

# Análisis estático
./vendor/bin/phpstan analyse

# Suite completa de pruebas (Feature, Unit, Architecture)
php artisan test

# Higiene UI Stark Sand (0 hallazgos) y auditoría Docker/Seguridad (30/30 OK)
node .ai/skills/unslop/scripts/detect.js --platform web resources/views resources/css
bash bin/audit-docker-security.sh

# Actualizar guías e instrucciones tras cambios en composer.lock o .ai/guidelines/
php artisan boost:update
```