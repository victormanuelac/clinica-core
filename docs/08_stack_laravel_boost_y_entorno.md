# 08. Stack Tecnológico, Arquitectura Laravel y Configuración de Laravel Boost

## 1. Stack Confirmado

| Capa | Tecnología | Rol en el Proyecto |
| :--- | :--- | :--- |
| **Backend** | PHP 8.4+ / Laravel (versión estable actual del proyecto) | Núcleo clínico multi-tenant, API BFF hacia integraciones y motor de reglas. |
| **Base de Datos** | MySQL 8.4 LTS (InnoDB, `utf8mb4_unicode_ci`) | Almacenamiento transaccional de HCE, agenda, catálogos y trazabilidad RIPS/MUV. |
| **Frontend** | Livewire + Blade + `livewire/blaze` + Alpine.js + Tailwind CSS 4 (Sistema **Stark Sand**) | Interfaz clínica reactiva en modo claro único de alto contraste (`docs/09_sistema_diseno_stark_sand.md`), curva de aprendizaje corta y mínima latencia. |
| **Autorización (RBAC)** | `spatie/laravel-permission` (`teams => true`) | Roles y permisos aislados por `tenant_id` (soporta especialistas visitantes en múltiples clínicas). |
| **Colas y Caché** | Redis 7 + Laravel Horizon | Procesamiento asíncrono de MUV (Res. 948/2026), Google Calendar, IHCE/RDA y sincronización con Fluvia. |
| **Calidad y Testing** | Pest + Larastan (nivel máximo) + Laravel Pint | Pruebas Feature, Unit y Architecture Tests; cobertura mínima objetivo: 80%. |
| **Asistencia IA (Solo Dev)** | `laravel/boost` + `spatie/boost-spatie-guidelines` | Servidor MCP local, búsqueda documental exacta por versión y guías versionadas en `.ai/guidelines/`. |
| **Observabilidad** | Structured Logging (JSON sin PHI/PII) + OpenTelemetry → Zabbix + Grafana | Métricas de rendimiento, alertas de colas fallidas y latencia hacia DIAN/MUV/Fluvia. |

## 2. Arquitectura del Código (Patrón de 5 Pasos)

Todo módulo funcional debe seguir estrictamente esta estructura:

1. **Data Design (`database/migrations`, `app/Models`):**
   - Migraciones reversibles (`up` y `down`) con llaves foráneas e índices compuestos iniciando por `tenant_id`.
   - Modelos con `TenantScope` global, casts estrictos y `encrypted` para campos sensibles.
2. **Business Logic (`app/Actions/<Dominio>`):**
   - Clases invocables con responsabilidad única (`CloseClinicalEncounterAction`, `ScheduleSpecialistVisitAction`, `SubmitRipsToMuvAction`).
   - Toda operación financiera, de consecutivo o de cierre de HCE corre dentro de `DB::transaction()`.
3. **Entry Point (`app/Http/Controllers`, `app/Livewire`):**
   - Controladores y componentes Livewire delgados (*thin*): validan entrada (`FormRequest` o reglas estrictas), autorizan vía `Policy` y delegan a una `Action`.
4. **Integraciones (`app/Services/Integrations`):**
   - Adaptadores detrás de contratos (`FluviaClientInterface`, `MuvClientInterface`, `GoogleCalendarClientInterface`) para permitir pruebas con *fakes* en Pest sin golpear APIs externas.
5. **Verification (`tests/Feature`, `tests/Unit`, `tests/ArchTest.php`):**
   - Ninguna historia de usuario del MVP (`docs/07_planificacion_mvp_y_backlog.md`) se considera terminada sin tests en verde, `pint --test` y `larastan` limpios.

## 3. Estructura de Directorios Sugerida (`app/`)

```text
app/
├── Actions/
│   ├── Appointments/      # Agendamiento, especialistas visitantes, sync Gmail
│   ├── Clinical/          # Apertura, evolución, cierre inmutable y notas aclaratorias HCE
│   ├── BillingRips/       # Generación JSON RIPS, envío MUV, CUV, Notas de Ajuste
│   └── ErpSync/           # Orquestación asíncrona hacia Fluvia ERP
├── Contracts/             # Interfaces de integraciones externas
├── Data/                  # DTOs readonly tipados entre capas
├── Enums/                 # Estados de cita, tipo documento, estado MUV, roles
├── Http/
│   ├── Controllers/
│   ├── Middleware/        # Resolución de tenant, equipo Spatie, headers de seguridad
│   └── Requests/
├── Jobs/                  # Jobs idempotentes con reintentos exponenciales
├── Livewire/
│   ├── Agenda/
│   ├── ClinicalRecord/
│   ├── BillingRips/
│   └── Specialists/
├── Models/
├── Policies/
└── Services/
    └── Integrations/      # Fluvia, MUV Docker API, DIAN Salud, Google Calendar, IHCE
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

# Actualizar guías e instrucciones tras cambios en composer.lock o .ai/guidelines/
php artisan boost:update
```